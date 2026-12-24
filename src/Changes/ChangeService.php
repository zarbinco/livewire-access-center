<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Changes;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Zarbinco\AccessCenter\AccessCenter;
use Zarbinco\AccessCenter\Data\ChangeResult;
use Zarbinco\AccessCenter\Events\AccessChanged;
use Zarbinco\AccessCenter\Events\SessionsEnded;
use Zarbinco\AccessCenter\Exceptions\FeatureDisabledException;
use Zarbinco\AccessCenter\Exceptions\GuardrailException;
use Zarbinco\AccessCenter\Exceptions\StaleSnapshotException;
use Zarbinco\AccessCenter\Snapshot\SnapshotReader;
use Zarbinco\AccessCenter\Support\Icons;
use Zarbinco\AccessCenter\Support\PermissionTables;

/**
 * Applies change sets to roles, permissions and people, and signs people
 * out everywhere. Every write goes through here.
 *
 * A change set is saved in one database transaction. Inside it, the roles
 * and permissions of the guard are locked, the snapshot fingerprint is
 * compared, the actor is read again, and each action checks its feature
 * and its gate before it runs. The guardrails always apply.
 *
 * @phpstan-type Details array<'label'|'description'|'color'|'icon', string|null>
 * @phpstan-type RoleCreate array{key: string, name: string, permissions: list<string>|null, details: Details}
 * @phpstan-type RoleUpdate array{id: int|string, name: string|null, permissions: list<string>|null, details: Details}
 * @phpstan-type PersonChange array{id: int|string, add: list<int|string>, remove: list<int|string>, grant: list<string>, revoke: list<string>}
 * @phpstan-type Input array{fingerprint: string|null, permissions: array{create: list<string>, update: list<array{id: int|string, name: string}>, delete: list<int|string>}, roles: array{create: list<RoleCreate>, update: list<RoleUpdate>, delete: list<int|string>}, people: list<PersonChange>}
 */
final class ChangeService
{
    /** Most operations of one kind in a change set. */
    public const int MAX_OPERATIONS = 200;

    /** Most permissions listed for one role. */
    public const int MAX_ROLE_PERMISSIONS = 2000;

    public const string COLOR_PATTERN = '/\A#[0-9a-fA-F]{6}\z/';

    private const array DETAILS = ['label', 'description', 'color', 'icon'];

    public function __construct(
        private readonly AccessCenter $accessCenter,
        private readonly PermissionTables $tables,
        private readonly SnapshotReader $reader,
        private readonly PermissionRegistrar $registrar,
        private readonly Gate $gate,
        private readonly AuthFactory $auth,
        private readonly Dispatcher $events,
        private readonly ValidationFactory $validation,
        private readonly ConnectionResolverInterface $database,
        private readonly Repository $config,
        private readonly Icons $icons,
    ) {}

    /**
     * Apply a change set as the given person, or as the signed-in user.
     *
     * @param  array<array-key, mixed>  $changes  See ChangeSet for the structure.
     *
     * @throws AuthorizationException when the actor may not do one of the changes
     * @throws FeatureDisabledException when a change needs a feature that is turned off
     * @throws ValidationException when the change set is malformed or names something unknown
     * @throws StaleSnapshotException when the fingerprint no longer matches
     * @throws GuardrailException when a change breaks a rule that always applies
     */
    public function apply(array $changes, ?Authenticatable $actor = null): ChangeResult
    {
        $actor = $this->actor($actor);
        $input = $this->validated($changes);
        $this->ensureFeatures($input);

        $run = new ChangeRun($this->accessCenter, $this->tables, $this->reader, $this->gate, $actor, $input);

        try {
            $this->tables->connection()->transaction($run->run(...));
        } finally {
            $this->registrar->forgetCachedPermissions();
        }

        $view = $this->accessCenter->ability('view');
        $result = new ChangeResult(
            changes: $run->changes(),
            createdRoles: $run->createdRoles(),
            fingerprint: $this->reader->fingerprint(),
            actorLostAccess: ! $this->gate->forUser($this->fresh($actor) ?? $actor)->allows($view),
        );

        if (! $result->isEmpty()) {
            $this->events->dispatch(new AccessChanged($actor, $this->accessCenter->guard(), $result->changes));
        }

        return $result;
    }

    /**
     * End every session of a person and replace their remember-me token, so
     * no device stays signed in. When people sign themselves out, the
     * session of the current request stays.
     *
     * @return int The number of sessions ended.
     *
     * @throws AuthorizationException
     * @throws FeatureDisabledException when sessions are not stored in the database
     * @throws ValidationException when the person cannot be found
     */
    public function signOutEverywhere(Model|int|string $person, ?Authenticatable $actor = null): int
    {
        $actor = $this->actor($actor);
        $this->accessCenter->features()->ensureEnabled('sessions.sign_out');

        $id = $person instanceof Model ? $person->getKey() : $person;
        $id = is_int($id) || is_string($id) ? $id : '';
        $directory = $this->accessCenter->peopleDirectory();
        $class = $directory->model();
        $instance = new $class;
        $model = ChangeRun::usableKeys($instance, [$id]) === [] ? null : $instance->newQuery()->whereKey($id)->first();

        if ($model === null || $directory->find([$id]) === []) {
            throw ValidationException::withMessages(['person' => self::message('errors.unknown_person')]);
        }

        $fresh = $this->fresh($actor) ?? throw new AuthorizationException(self::message('errors.not_signed_in'));
        $ability = $this->accessCenter->ability('sessions.sign_out');
        $this->gate->forUser($fresh)->authorize($ability, [$model]);

        $connection = $this->config->get('session.connection');
        $table = $this->config->get('session.table');
        $sessions = $this->database->connection(is_string($connection) ? $connection : null)
            ->table(is_string($table) ? $table : 'sessions')
            ->where('user_id', $model->getKey());

        $request = app(Request::class);

        if ($fresh instanceof Model && $fresh->is($model) && $request->hasSession()) {
            $sessions->where('id', '!=', $request->session()->getId());
        }

        $ended = $sessions->delete();

        if (method_exists($model, 'getRememberTokenName')) {
            $column = $model->getRememberTokenName();

            if (is_string($column) && $column !== '' && $model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), $column)) {
                $model->newQuery()->whereKey($model->getKey())->toBase()->update([$column => Str::random(60)]);
            }
        }

        $this->events->dispatch(new SessionsEnded($actor, $model, $ended));

        return $ended;
    }

    public function changes(): ChangeSet
    {
        return new ChangeSet($this);
    }

    private function actor(?Authenticatable $actor): Authenticatable
    {
        return $actor ?? $this->auth->guard()->user() ?? throw new AuthorizationException(self::message('errors.not_signed_in'));
    }

    /**
     * The actor as stored now, so a change to their own roles is seen.
     */
    private function fresh(Authenticatable $actor): ?Authenticatable
    {
        if (! $actor instanceof Model) {
            return $actor;
        }

        $fresh = $actor->newQuery()->whereKey($actor->getKey())->first();

        return $fresh instanceof Authenticatable ? $fresh : null;
    }

    /**
     * Turned-off features are refused before anything is read or locked.
     * Adding a person who has no access yet is checked inside the run,
     * because it depends on what they hold now.
     *
     * @param  Input  $input
     */
    private function ensureFeatures(array $input): void
    {
        $features = $this->accessCenter->features();

        foreach (['create', 'update', 'delete'] as $action) {
            if ($input['permissions'][$action] !== []) {
                $features->ensureEnabled('permissions.'.$action);
            }
        }

        foreach ($input['roles']['create'] as $role) {
            $features->ensureEnabled('roles.create');
            $this->ensureRoleFeatures($role['permissions'] !== null && $role['permissions'] !== [], $role['details'], true);
        }

        foreach ($input['roles']['update'] as $role) {
            if ($role['name'] !== null) {
                $features->ensureEnabled('roles.update');
            }

            $this->ensureRoleFeatures($role['permissions'] !== null, $role['details'], false);
        }

        if ($input['roles']['delete'] !== []) {
            $features->ensureEnabled('roles.delete');
        }

        foreach ($input['people'] as $person) {
            if ($person['grant'] !== [] || $person['revoke'] !== []) {
                $features->ensureEnabled('people.direct_permissions');
            }
        }
    }

    /**
     * @param  Details  $details
     */
    private function ensureRoleFeatures(bool $permissions, array $details, bool $creating): void
    {
        $features = $this->accessCenter->features();

        if ($permissions) {
            $features->ensureEnabled('roles.permissions');
        }

        if (! $creating && (array_key_exists('label', $details) || array_key_exists('description', $details))) {
            $features->ensureEnabled('roles.update');
        }

        if (array_key_exists('color', $details) || array_key_exists('icon', $details)) {
            $features->ensureEnabled('roles.appearance');
        }
    }

    /**
     * Check the structure of a change set and bring it into one shape.
     *
     * @param  array<array-key, mixed>  $changes
     * @return Input
     *
     * @throws ValidationException
     */
    private function validated(array $changes): array
    {
        foreach (array_keys($changes) as $section) {
            if (! in_array($section, ['fingerprint', 'permissions', 'roles', 'people'], true)) {
                throw ValidationException::withMessages([(string) $section => self::message('errors.unknown_section')]);
            }
        }

        $changes = self::trimNames($changes);
        $max = 'max:'.self::MAX_OPERATIONS;
        $id = $this->idRule();
        $color = ['sometimes', 'nullable', 'string', 'regex:'.self::COLOR_PATTERN];
        $icon = ['sometimes', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $value !== '' && ! in_array($value, $this->icons->roleChoices(), true)) {
                $fail(self::message('errors.unknown_icon'));
            }
        }];
        // Laravel's distinct rule compares across every list a wildcard
        // matches, so each nested list is checked on its own.
        $once = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_array($value)) {
                return;
            }

            $keys = array_map(static fn (mixed $item): string => is_scalar($item) ? (string) $item : get_debug_type($item), $value);

            if (count($keys) !== count(array_unique($keys))) {
                $fail(self::message('errors.listed_twice'));
            }
        };
        $role = fn (bool $creating): array => [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'label' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'color' => $color,
            'icon' => $icon,
            'permissions' => ['sometimes', 'list', 'max:'.self::MAX_ROLE_PERMISSIONS, $once],
            'permissions.*' => ['string', 'max:255'],
        ];

        $rules = [
            'fingerprint' => ['sometimes', 'nullable', 'string', 'size:64'],
            'permissions' => ['sometimes', 'array:create,update,delete'],
            'permissions.create' => ['sometimes', 'list', $max],
            'permissions.create.*' => ['array:name'],
            'permissions.create.*.name' => ['required', 'string', 'max:255'],
            'permissions.update' => ['sometimes', 'list', $max],
            'permissions.update.*' => ['array:id,name'],
            'permissions.update.*.id' => ['required', $id, 'distinct'],
            'permissions.update.*.name' => ['required', 'string', 'max:255'],
            'permissions.delete' => ['sometimes', 'list', $max],
            'permissions.delete.*' => [$id, 'distinct'],
            'roles' => ['sometimes', 'array:create,update,delete'],
            'roles.create' => ['sometimes', 'list', $max],
            'roles.create.*' => ['array:key,name,label,description,color,icon,permissions'],
            'roles.create.*.key' => ['sometimes', 'string', 'max:64', 'distinct'],
            'roles.update' => ['sometimes', 'list', $max],
            'roles.update.*' => ['array:id,name,label,description,color,icon,permissions'],
            'roles.update.*.id' => ['required', $id, 'distinct'],
            'roles.delete' => ['sometimes', 'list', $max],
            'roles.delete.*' => [$id, 'distinct'],
            'people' => ['sometimes', 'list', $max],
            'people.*' => ['array:id,add,remove,grant,revoke'],
            'people.*.id' => ['required', $id, 'distinct'],
            'people.*.add' => ['sometimes', 'list', $max, $once],
            'people.*.add.*' => [$id],
            'people.*.remove' => ['sometimes', 'list', $max, $once],
            'people.*.remove.*' => [$id],
            'people.*.grant' => ['sometimes', 'list', $max, $once],
            'people.*.grant.*' => ['string', 'max:255'],
            'people.*.revoke' => ['sometimes', 'list', $max, $once],
            'people.*.revoke.*' => ['string', 'max:255'],
        ];

        foreach ([true, false] as $creating) {
            foreach ($role($creating) as $field => $fieldRules) {
                $rules['roles.'.($creating ? 'create' : 'update').'.*.'.$field] = $fieldRules;
            }
        }

        $attributes = [];

        foreach (['roles.create.*.name', 'roles.update.*.name'] as $field) {
            $attributes[$field] = self::message('fields.role_name');
        }

        foreach (['permissions.create.*.name', 'permissions.update.*.name'] as $field) {
            $attributes[$field] = self::message('fields.permission_name');
        }

        foreach (['label', 'description', 'color', 'icon'] as $detail) {
            $attributes['roles.create.*.'.$detail] = self::message('fields.'.$detail);
            $attributes['roles.update.*.'.$detail] = self::message('fields.'.$detail);
        }

        $validator = $this->validation->make($changes, $rules, [], $attributes);
        $validator->after(static function ($validator) use ($changes): void {
            foreach ((array) ($changes['people'] ?? []) as $index => $person) {
                if (! is_array($person)) {
                    continue;
                }

                $add = array_map(strval(...), array_filter((array) ($person['add'] ?? []), is_scalar(...)));
                $remove = array_map(strval(...), array_filter((array) ($person['remove'] ?? []), is_scalar(...)));
                $grant = array_filter((array) ($person['grant'] ?? []), is_string(...));
                $revoke = array_filter((array) ($person['revoke'] ?? []), is_string(...));

                if (array_intersect($add, $remove) !== []) {
                    $validator->errors()->add('people.'.$index, self::message('errors.add_and_remove'));
                }

                if (array_intersect($grant, $revoke) !== []) {
                    $validator->errors()->add('people.'.$index, self::message('errors.grant_and_revoke'));
                }
            }
        });

        /** @var array{fingerprint?: string|null, permissions?: array{create?: list<array{name: string}>, update?: list<array{id: int|string, name: string}>, delete?: list<int|string>}, roles?: array{create?: list<array<string, mixed>>, update?: list<array<string, mixed>>, delete?: list<int|string>}, people?: list<array{id: int|string, add?: list<int|string>, remove?: list<int|string>, grant?: list<string>, revoke?: list<string>}>} $valid */
        $valid = $validator->validate();

        $creates = [];

        foreach ($valid['roles']['create'] ?? [] as $index => $create) {
            $key = $create['key'] ?? null;
            $creates[] = [
                'key' => is_string($key) && $key !== '' ? $key : 'new-'.($index + 1),
                'name' => self::string($create['name'] ?? null) ?? '',
                'permissions' => self::stringList($create['permissions'] ?? null),
                'details' => self::details($create),
            ];
        }

        $keys = array_column($creates, 'key');

        if (count($keys) !== count(array_unique($keys))) {
            throw ValidationException::withMessages(['roles.create' => self::message('errors.duplicate_key')]);
        }

        $updates = [];

        foreach ($valid['roles']['update'] ?? [] as $update) {
            $updateId = $update['id'] ?? null;
            $updates[] = [
                'id' => is_int($updateId) || is_string($updateId) ? $updateId : '',
                'name' => self::string($update['name'] ?? null),
                'permissions' => self::stringList($update['permissions'] ?? null),
                'details' => self::details($update),
            ];
        }

        return [
            'fingerprint' => $valid['fingerprint'] ?? null,
            'permissions' => [
                'create' => array_map(static fn (array $permission): string => $permission['name'], $valid['permissions']['create'] ?? []),
                'update' => $valid['permissions']['update'] ?? [],
                'delete' => $valid['permissions']['delete'] ?? [],
            ],
            'roles' => [
                'create' => $creates,
                'update' => $updates,
                'delete' => $valid['roles']['delete'] ?? [],
            ],
            'people' => array_map(static fn (array $person): array => [
                'id' => $person['id'],
                'add' => $person['add'] ?? [],
                'remove' => $person['remove'] ?? [],
                'grant' => $person['grant'] ?? [],
                'revoke' => $person['revoke'] ?? [],
            ], $valid['people'] ?? []),
        ];
    }

    /**
     * An id is an integer or a short string, such as a UUID.
     */
    private function idRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! (is_int($value) || (is_string($value) && $value !== '' && strlen($value) <= 64))) {
                $fail(self::message('errors.invalid_id'));
            }
        };
    }

    /**
     * @param  array<array-key, mixed>  $changes
     * @return array<array-key, mixed>
     */
    private static function trimNames(array $changes): array
    {
        $trim = static function (mixed &$list, string $field): void {
            if (! is_array($list)) {
                return;
            }

            foreach ($list as &$item) {
                if (is_array($item) && isset($item[$field]) && is_string($item[$field])) {
                    $item[$field] = trim($item[$field]);
                }
            }
        };

        foreach (['permissions', 'roles'] as $section) {
            if (isset($changes[$section]) && is_array($changes[$section])) {
                foreach (['create', 'update'] as $action) {
                    if (isset($changes[$section][$action])) {
                        $trim($changes[$section][$action], 'name');
                        $trim($changes[$section][$action], 'label');
                    }
                }
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $role
     * @return Details
     */
    private static function details(array $role): array
    {
        $details = [];

        foreach (self::DETAILS as $detail) {
            if (array_key_exists($detail, $role)) {
                $value = self::string($role[$detail]);
                $details[$detail] = $value === null ? null : ($detail === 'color' ? strtolower($value) : $value);
            }
        }

        return $details;
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return list<string>|null
     */
    private static function stringList(mixed $value): ?array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : null;
    }

    /**
     * @param  array<string, string>  $replace
     */
    public static function message(string $key, array $replace = []): string
    {
        $message = __('access-center::messages.'.$key, $replace);

        return is_string($message) ? $message : $key;
    }
}
