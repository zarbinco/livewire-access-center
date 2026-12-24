<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Changes;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Zarbinco\AccessCenter\AccessCenter;
use Zarbinco\AccessCenter\Data\AppliedChange;
use Zarbinco\AccessCenter\Data\Person;
use Zarbinco\AccessCenter\Data\RoleDetails;
use Zarbinco\AccessCenter\Exceptions\GuardrailException;
use Zarbinco\AccessCenter\Exceptions\InvalidConfigurationException;
use Zarbinco\AccessCenter\Exceptions\StaleSnapshotException;
use Zarbinco\AccessCenter\Snapshot\SnapshotReader;
use Zarbinco\AccessCenter\Support\PermissionTables;

/**
 * One change set, applied inside the transaction that ChangeService opens.
 * Everything is checked first, then the writes run in this order:
 * permission deletions, renames and creations; role deletions, renames and
 * creations; role permissions; people; role details. Names are freed
 * before they are taken, so two names can even be swapped in one set.
 *
 * @internal
 *
 * @phpstan-import-type Input from ChangeService
 * @phpstan-import-type RoleCreate from ChangeService
 * @phpstan-import-type RoleUpdate from ChangeService
 * @phpstan-import-type Details from ChangeService
 *
 * @phpstan-type PersonPlan array{model: Model, person: Person, add: list<int|string>, remove: list<Model>, grant: list<string>, revoke: list<string>, roles: list<string>, grants: list<string>}
 */
final class ChangeRun
{
    private Authenticatable $actor;

    /** @var array<string, Model> Roles of the guard by id, locked. */
    private array $roles = [];

    /** @var array<string, Model> Permissions of the guard by id, locked. */
    private array $permissions = [];

    /** @var array<string, Model> Permissions by name, as they are after the change set. */
    private array $permissionsByName = [];

    /** @var array<string, Model> Roles created in this run, by key. */
    private array $created = [];

    /** @var list<PersonPlan> */
    private array $people = [];

    /** @var list<AppliedChange> */
    private array $changes = [];

    /**
     * @param  Input  $input
     */
    public function __construct(
        private readonly AccessCenter $accessCenter,
        private readonly PermissionTables $tables,
        private readonly SnapshotReader $reader,
        private readonly Gate $gate,
        Authenticatable $actor,
        private readonly array $input,
    ) {
        $this->actor = $actor;
    }

    public function run(): void
    {
        $this->lock();

        if ($this->input['fingerprint'] !== null && ! hash_equals($this->reader->fingerprint(), $this->input['fingerprint'])) {
            throw new StaleSnapshotException;
        }

        $this->actor = $this->freshActor();
        $this->check();
        $superHolders = $this->tables->superRoleHolders();

        $this->applyPermissions();
        $this->applyRoles();
        $this->applyPeople();
        $this->applyDetails();

        if ($superHolders > 0 && $this->tables->superRoleHolders() === 0) {
            throw new GuardrailException('last_super');
        }
    }

    /**
     * @return list<AppliedChange>
     */
    public function changes(): array
    {
        return $this->changes;
    }

    /**
     * @return array<string, int|string>
     */
    public function createdRoles(): array
    {
        return array_map(self::key(...), $this->created);
    }

    private function lock(): void
    {
        $guard = [$this->accessCenter->guard()];
        $role = $this->tables->role();
        $permission = $this->tables->permission();

        foreach ($role->newQuery()->whereIn('guard_name', $guard)->orderBy($role->getKeyName())->lockForUpdate()->get() as $row) {
            $this->roles[(string) self::key($row)] = $row;
        }

        foreach ($permission->newQuery()->whereIn('guard_name', $guard)->orderBy($permission->getKeyName())->lockForUpdate()->get() as $row) {
            $this->permissions[(string) self::key($row)] = $row;
            $this->permissionsByName[self::name($row)] = $row;
        }
    }

    private function freshActor(): Authenticatable
    {
        if (! $this->actor instanceof Model) {
            return $this->actor;
        }

        $fresh = $this->actor->newQuery()->whereKey($this->actor->getKey())->first();

        if (! $fresh instanceof Authenticatable) {
            throw new AuthorizationException(ChangeService::message('errors.not_signed_in'));
        }

        return $fresh;
    }

    /**
     * Check every reference and every guardrail that does not depend on the
     * writes, and report all unknown names at once.
     */
    private function check(): void
    {
        $errors = [];
        $input = $this->input;

        // Permissions after the change set.
        $deletedPermissions = [];

        foreach ($input['permissions']['delete'] as $index => $id) {
            isset($this->permissions[(string) $id])
                ? $deletedPermissions[(string) $id] = true
                : $errors['permissions.delete.'.$index] = ChangeService::message('errors.unknown_permission_id');
        }

        $renamedPermissions = [];

        foreach ($input['permissions']['update'] as $index => $update) {
            if (! isset($this->permissions[(string) $update['id']]) || isset($deletedPermissions[(string) $update['id']])) {
                $errors['permissions.update.'.$index.'.id'] = ChangeService::message('errors.unknown_permission_id');
            } else {
                $renamedPermissions[(string) $update['id']] = $update['name'];
            }
        }

        $permissionNames = $input['permissions']['create'];

        foreach ($this->permissions as $key => $permission) {
            if (! isset($deletedPermissions[$key])) {
                $permissionNames[] = $renamedPermissions[$key] ?? self::name($permission);
            }
        }

        foreach (self::duplicates($permissionNames) as $name) {
            $errors['permissions'] = ChangeService::message('errors.duplicate_permission', ['name' => $name]);
        }

        $permissionNames = array_flip($permissionNames);

        // Roles after the change set.
        $deletedRoles = [];

        foreach ($input['roles']['delete'] as $index => $id) {
            $role = $this->roles[(string) $id] ?? null;

            if ($role === null) {
                $errors['roles.delete.'.$index] = ChangeService::message('errors.unknown_role');
            } elseif ($this->accessCenter->isProtectedRole(self::name($role))) {
                throw new GuardrailException('protected_role', self::name($role));
            } else {
                $deletedRoles[(string) $id] = true;
            }
        }

        $renamedRoles = [];

        foreach ($input['roles']['update'] as $index => $update) {
            $role = $this->roles[(string) $update['id']] ?? null;

            if ($role === null || isset($deletedRoles[(string) $update['id']])) {
                $errors['roles.update.'.$index.'.id'] = ChangeService::message('errors.unknown_role');

                continue;
            }

            $name = self::name($role);

            if ($update['name'] !== null && $update['name'] !== $name) {
                if ($this->accessCenter->isProtectedRole($name)) {
                    throw new GuardrailException('protected_role', $name);
                }

                if ($this->accessCenter->isProtectedRole($update['name'])) {
                    throw new GuardrailException('reserved_name', $update['name']);
                }

                $renamedRoles[(string) $update['id']] = $update['name'];
            }

            if ($update['permissions'] !== null && $this->accessCenter->isSuperRole($name)) {
                throw new GuardrailException('super_permissions', $name);
            }

            foreach ($update['permissions'] ?? [] as $permission) {
                if (! isset($permissionNames[$permission])) {
                    $errors['roles.update.'.$index.'.permissions'] = ChangeService::message('errors.unknown_permission', ['name' => $permission]);
                }
            }
        }

        $roleNames = [];

        foreach ($input['roles']['create'] as $index => $create) {
            if ($this->accessCenter->isProtectedRole($create['name'])) {
                throw new GuardrailException('reserved_name', $create['name']);
            }

            if (isset($this->roles[$create['key']])) {
                $errors['roles.create.'.$index.'.key'] = ChangeService::message('errors.duplicate_key');
            }

            foreach ($create['permissions'] ?? [] as $permission) {
                if (! isset($permissionNames[$permission])) {
                    $errors['roles.create.'.$index.'.permissions'] = ChangeService::message('errors.unknown_permission', ['name' => $permission]);
                }
            }

            $roleNames[] = $create['name'];
        }

        foreach ($this->roles as $key => $role) {
            if (! isset($deletedRoles[$key])) {
                $roleNames[] = $renamedRoles[$key] ?? self::name($role);
            }
        }

        foreach (self::duplicates($roleNames) as $name) {
            $errors['roles'] = ChangeService::message('errors.duplicate_role', ['name' => $name]);
        }

        $errors = [...$errors, ...$this->checkPeople($deletedRoles, $permissionNames)];

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, true>  $deletedRoles
     * @param  array<string, int>  $permissionNames
     * @return array<string, string>
     */
    private function checkPeople(array $deletedRoles, array $permissionNames): array
    {
        if ($this->input['people'] === []) {
            return [];
        }

        $errors = [];
        $directory = $this->accessCenter->peopleDirectory();
        $class = $directory->model();
        $instance = new $class;
        $ids = self::usableKeys($instance, array_column($this->input['people'], 'id'));
        $found = $directory->find($ids);
        $models = [];

        foreach ($ids === [] ? [] : $instance->newQuery()->whereKey($ids)->orderBy($instance->getKeyName())->lockForUpdate()->get() as $model) {
            $models[(string) self::key($model)] = $model;
        }

        $roles = [];

        foreach ($this->tables->memberships(people: $ids) as [$person, $role]) {
            $roles[$person][] = $role;
        }

        $grants = [];

        foreach ($this->tables->grants(people: $ids) as [$person, $permission]) {
            $grants[$person][] = $permission;
        }

        $createdKeys = array_flip(array_column($this->input['roles']['create'], 'key'));
        $holdsSuper = $this->accessCenter->holdsSuperRole($this->actor);

        foreach ($this->input['people'] as $index => $change) {
            $key = (string) $change['id'];
            $model = $models[$key] ?? null;
            $person = $found[$change['id']] ?? $found[$key] ?? null;

            if ($model === null || $person === null) {
                $errors['people.'.$index.'.id'] = ChangeService::message('errors.unknown_person');

                continue;
            }

            if (! method_exists($model, 'assignRole')) {
                throw new InvalidConfigurationException('The people model ['.$model::class.'] must use the HasRoles trait of spatie/laravel-permission.');
            }

            $current = $roles[$key] ?? [];
            $add = [];

            foreach ($change['add'] as $role) {
                if (isset($createdKeys[(string) $role])) {
                    $add[] = (string) $role;
                } elseif (isset($this->roles[(string) $role]) && ! isset($deletedRoles[(string) $role])) {
                    if (! in_array((string) $role, $current, true)) {
                        $this->guardSuperRole($this->roles[(string) $role], $holdsSuper);
                        $add[] = $role;
                    }
                } else {
                    $errors['people.'.$index.'.add'] = ChangeService::message('errors.unknown_role');
                }
            }

            $remove = [];

            foreach ($change['remove'] as $role) {
                if (! isset($this->roles[(string) $role])) {
                    $errors['people.'.$index.'.remove'] = ChangeService::message('errors.unknown_role');
                } elseif (in_array((string) $role, $current, true) && ! isset($deletedRoles[(string) $role])) {
                    $this->guardSuperRole($this->roles[(string) $role], $holdsSuper);
                    $remove[] = $this->roles[(string) $role];
                }
            }

            foreach ($change['grant'] as $permission) {
                if (! isset($permissionNames[$permission])) {
                    $errors['people.'.$index.'.grant'] = ChangeService::message('errors.unknown_permission', ['name' => $permission]);
                }
            }

            $this->people[] = [
                'model' => $model,
                'person' => $person,
                'add' => $add,
                'remove' => $remove,
                'grant' => array_values(array_diff($change['grant'], $grants[$key] ?? [])),
                'revoke' => array_values(array_intersect($change['revoke'], $grants[$key] ?? [])),
                'roles' => $current,
                'grants' => $grants[$key] ?? [],
            ];
        }

        return $errors;
    }

    private function guardSuperRole(Model $role, bool $actorHoldsSuper): void
    {
        if (! $actorHoldsSuper && $this->accessCenter->isSuperRole(self::name($role))) {
            throw new GuardrailException('super_assignment', self::name($role));
        }
    }

    private function applyPermissions(): void
    {
        $input = $this->input['permissions'];

        foreach ($input['delete'] as $id) {
            $permission = $this->permissions[(string) $id];
            $this->allow('permissions.delete', [$permission]);
            unset($this->permissionsByName[self::name($permission)]);
            $permission->delete();
            $this->record('permission.deleted', $permission);
        }

        $renames = [];

        foreach ($input['update'] as $update) {
            $permission = $this->permissions[(string) $update['id']];

            if (self::name($permission) !== $update['name']) {
                $this->allow('permissions.update', [$permission]);
                $renames[] = [$permission, self::name($permission), $update['name']];
                unset($this->permissionsByName[self::name($permission)]);
                $this->rename($permission);
            }
        }

        foreach ($renames as [$permission, $from, $to]) {
            $permission->setAttribute('name', $to)->save();
            $this->permissionsByName[$to] = $permission;
            $this->record('permission.renamed', $permission, ['from' => $from, 'to' => $to]);
        }

        foreach ($input['create'] as $name) {
            $this->allow('permissions.create');
            $permission = $this->tables->permission()->newInstance();
            $permission->setAttribute('name', $name)->setAttribute('guard_name', $this->accessCenter->guard())->save();
            $this->permissionsByName[$name] = $permission;
            $this->record('permission.created', $permission);
        }
    }

    private function applyRoles(): void
    {
        $input = $this->input['roles'];
        $memberships = $input['delete'] === [] ? [] : $this->tables->memberships(roles: $input['delete']);

        foreach ($input['delete'] as $id) {
            $role = $this->roles[(string) $id];
            $this->allow('roles.delete', [$role]);
            $members = array_values(array_map(static fn (array $pair): string => $pair[0], array_filter($memberships, static fn (array $pair): bool => $pair[1] === (string) $id)));
            $permissions = self::permissionNames($role);
            $role->delete();
            unset($this->roles[(string) $id]);
            $this->record('role.deleted', $role, ['permissions' => $permissions, 'members' => $members]);
        }

        $renames = [];

        foreach ($input['update'] as $update) {
            $role = $this->roles[(string) $update['id']];

            if ($update['name'] !== null && $update['name'] !== self::name($role)) {
                $this->allow('roles.update', [$role]);
                $renames[] = [$role, self::name($role), $update['name']];
                $this->rename($role);
            }
        }

        foreach ($renames as [$role, $from, $to]) {
            $role->setAttribute('name', $to)->save();
            $this->record('role.renamed', $role, ['from' => $from, 'to' => $to]);
        }

        foreach ($input['create'] as $create) {
            $this->allow('roles.create');
            $role = $this->tables->role()->newInstance();
            $role->setAttribute('name', $create['name'])->setAttribute('guard_name', $this->accessCenter->guard())->save();
            $this->created[$create['key']] = $role;
            $this->roles[(string) self::key($role)] = $role;
            $permissions = $create['permissions'] ?? [];

            if ($permissions !== []) {
                $this->allow('roles.permissions', [$role]);
                $this->callOn($role, 'givePermissionTo', array_map(fn (string $name): Model => $this->permissionsByName[$name], $permissions));
            }

            sort($permissions);
            $this->record('role.created', $role, ['permissions' => $permissions, ...array_filter($create['details'], static fn (?string $value): bool => $value !== null)]);
        }

        foreach ($input['update'] as $update) {
            if ($update['permissions'] !== null) {
                $this->syncRolePermissions($this->roles[(string) $update['id']], $update['permissions']);
            }
        }
    }

    /**
     * @param  list<string>  $names
     */
    private function syncRolePermissions(Model $role, array $names): void
    {
        $current = self::permissionNames($role);
        $added = array_values(array_diff($names, $current));
        $removed = array_values(array_diff($current, $names));

        if ($added === [] && $removed === []) {
            return;
        }

        $this->allow('roles.permissions', [$role]);

        if ($added !== []) {
            $this->callOn($role, 'givePermissionTo', array_map(fn (string $name): Model => $this->permissionsByName[$name], $added));
        }

        foreach ($removed as $name) {
            $this->callOn($role, 'revokePermissionTo', [$this->permissionsByName[$name]]);
        }

        sort($added);
        sort($removed);
        $this->record('role.permissions_changed', $role, ['added' => $added, 'removed' => $removed]);
    }

    private function applyPeople(): void
    {
        foreach ($this->people as $plan) {
            $model = $plan['model'];
            $add = array_map(fn (int|string $role): Model => $this->created[(string) $role] ?? $this->roles[(string) $role], $plan['add']);
            $hadAccess = $plan['roles'] !== [] || $plan['grants'] !== [];

            if (! $hadAccess && ($add !== [] || $plan['grant'] !== [])) {
                $this->allow('people.add', [$model]);
            }

            foreach ($add as $role) {
                if ($hadAccess) {
                    $this->allow('people.assign', [$model, $role]);
                }

                $this->callOn($model, 'assignRole', [$role]);
            }

            foreach ($plan['remove'] as $role) {
                $this->allow('people.assign', [$model, $role]);
                $this->callOn($model, 'removeRole', [$role]);
            }

            if ($add !== [] || $plan['remove'] !== []) {
                $this->recordPerson('person.roles_changed', $plan['person'], [
                    'added' => array_map(self::name(...), $add),
                    'removed' => array_map(self::name(...), $plan['remove']),
                ]);
            }

            foreach ($plan['grant'] as $name) {
                $this->allow('people.direct_permissions', [$model, $this->permissionsByName[$name]]);
                $this->callOn($model, 'givePermissionTo', [$this->permissionsByName[$name]]);
            }

            foreach ($plan['revoke'] as $name) {
                $permission = $this->permissionsByName[$name] ?? null;

                if ($permission !== null) {
                    $this->allow('people.direct_permissions', [$model, $permission]);
                    $this->callOn($model, 'revokePermissionTo', [$permission]);
                }
            }

            if ($plan['grant'] !== [] || $plan['revoke'] !== []) {
                $this->recordPerson('person.permissions_changed', $plan['person'], [
                    'granted' => $plan['grant'],
                    'revoked' => $plan['revoke'],
                ]);
            }
        }
    }

    /**
     * Save labels, descriptions, colours and icons last, so a store outside
     * the database is only written when everything else worked.
     */
    private function applyDetails(): void
    {
        /** @var array<string, array{Model, Details, bool}> $wanted */
        $wanted = [];

        foreach ($this->input['roles']['create'] as $create) {
            if ($create['details'] !== []) {
                $wanted[(string) self::key($this->created[$create['key']])] = [$this->created[$create['key']], $create['details'], true];
            }
        }

        foreach ($this->input['roles']['update'] as $update) {
            if ($update['details'] !== []) {
                $wanted[(string) $update['id']] = [$this->roles[(string) $update['id']], $update['details'], false];
            }
        }

        if ($wanted === []) {
            return;
        }

        $store = $this->accessCenter->roleDetailsStore();
        $stored = $store->get(array_values(array_map(static fn (array $entry): int|string => self::key($entry[0]), $wanted)));
        $put = [];

        foreach ($wanted as $key => [$role, $details, $creating]) {
            $before = $stored[self::key($role)] ?? new RoleDetails;
            $after = $before->with($details);
            $diff = [];

            foreach ($after->toArray() as $field => $value) {
                if ($value !== $before->toArray()[$field]) {
                    $diff[$field] = [$before->toArray()[$field], $value];
                }
            }

            if ($diff === []) {
                continue;
            }

            if (! $creating) {
                if (array_intersect_key($diff, ['label' => true, 'description' => true]) !== []) {
                    $this->allow('roles.update', [$role]);
                }

                if (array_intersect_key($diff, ['color' => true, 'icon' => true]) !== []) {
                    $this->allow('roles.appearance', [$role]);
                }

                $this->record('role.updated', $role, $diff);
            } elseif (array_intersect_key($diff, ['color' => true, 'icon' => true]) !== []) {
                $this->allow('roles.appearance', [$role]);
            }

            $put[self::key($role)] = $after;
        }

        if ($put !== []) {
            $store->put($put);
        }
    }

    /**
     * Check the feature and the gate of an action for the actor.
     *
     * @param  list<mixed>  $arguments
     */
    private function allow(string $action, array $arguments = []): void
    {
        $this->accessCenter->features()->ensureEnabled($action);

        // Name the ability first: for a list it defines a gate, which a
        // gate made for one user before that would not know.
        $ability = $this->accessCenter->ability($action);
        $this->gate->forUser($this->actor)->authorize($ability, $arguments);
    }

    /**
     * Move a role or permission to a temporary name, so its name is free
     * for another one in the same change set.
     */
    private function rename(Model $model): void
    {
        $model->setAttribute('name', 'access-center-renaming-'.self::key($model).'-'.bin2hex(random_bytes(6)))->save();
    }

    /**
     * Call a method of spatie's HasRoles and HasPermissions traits.
     *
     * @param  list<Model>  $arguments
     */
    private function callOn(Model $model, string $method, array $arguments): void
    {
        $callable = [$model, $method];

        if (! is_callable($callable)) {
            throw new InvalidConfigurationException('['.$model::class.'] has no '.$method.'() method of spatie/laravel-permission.');
        }

        $callable(...$arguments);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function record(string $action, Model $subject, array $details = []): void
    {
        $this->changes[] = new AppliedChange(
            $action,
            str_starts_with($action, 'role.') ? 'role' : 'permission',
            self::key($subject),
            self::name($subject),
            $details,
        );
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function recordPerson(string $action, Person $person, array $details): void
    {
        $this->changes[] = new AppliedChange($action, 'person', $person->id, $person->name, $details);
    }

    /**
     * @return list<string>
     */
    private static function permissionNames(Model $role): array
    {
        $role->unsetRelation('permissions');
        $permissions = $role->getRelationValue('permissions');
        $names = [];

        if ($permissions instanceof Collection) {
            foreach ($permissions as $permission) {
                if ($permission instanceof Model) {
                    $names[] = self::name($permission);
                }
            }
        }

        sort($names);

        return $names;
    }

    /**
     * Leave out ids that cannot match an integer key, so a stray string is
     * reported as unknown instead of failing in databases with strict types.
     *
     * @param  list<int|string>  $ids
     * @return list<int|string>
     */
    public static function usableKeys(Model $model, array $ids): array
    {
        if (! in_array($model->getKeyType(), ['int', 'integer'], true)) {
            return $ids;
        }

        $usable = [];

        foreach ($ids as $id) {
            if (is_int($id) || ctype_digit($id)) {
                $usable[] = (int) $id;
            }
        }

        return $usable;
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private static function duplicates(array $names): array
    {
        return array_values(array_unique(array_diff_assoc($names, array_unique($names))));
    }

    private static function key(Model $model): int|string
    {
        $key = $model->getKey();

        return is_int($key) || is_string($key) ? $key : (string) (is_scalar($key) ? $key : '');
    }

    private static function name(Model $model): string
    {
        $name = $model->getAttribute('name');

        return is_string($name) ? $name : '';
    }
}
