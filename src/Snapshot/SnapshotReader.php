<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Snapshot;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use Zarbinco\AccessCenter\AccessCenter;
use Zarbinco\AccessCenter\Data\Person;
use Zarbinco\AccessCenter\Data\RoleDetails;
use Zarbinco\AccessCenter\Data\Snapshot;

/**
 * Reads the roles, permissions and people of the managed guard.
 */
final class SnapshotReader
{
    /** Minutes since the last request for a person to count as online. */
    public const int ONLINE_MINUTES = 5;

    public function __construct(
        private readonly AccessCenter $accessCenter,
        private readonly PermissionRegistrar $registrar,
        private readonly ConnectionResolverInterface $database,
        private readonly Repository $config,
    ) {}

    public function read(): Snapshot
    {
        $state = $this->state();
        $roleIds = array_values(array_map(static fn (Model $role): int|string => self::key($role), $state['roles']->all()));
        $details = $this->accessCenter->roleDetailsStore()->get($roleIds);
        $catalog = $this->accessCenter->permissionCatalog();
        $permissionNames = array_values(array_map(static fn (Model $permission): string => self::name($permission), $state['permissions']->all()));
        $definitions = $catalog->describe($permissionNames);

        $peopleIds = array_values(array_unique([...array_column($state['memberships'], 0), ...array_column($state['grants'], 0)]));
        $people = $this->accessCenter->peopleDirectory()->find($peopleIds);
        $online = $this->online(array_keys($people));

        $roleKeys = array_combine(array_map(strval(...), $roleIds), $roleIds);
        $membersByRole = [];
        $rolesByPerson = [];
        foreach ($state['memberships'] as [$person, $role]) {
            if (isset($people[$person], $roleKeys[$role])) {
                $membersByRole[$role][] = $people[$person]->id;
                $rolesByPerson[$person][] = $roleKeys[$role];
            }
        }

        $grantsByPerson = [];
        foreach ($state['grants'] as [$person, $permission]) {
            $grantsByPerson[$person][] = $permission;
        }

        $roles = array_map(function (Model $role) use ($details, $membersByRole): array {
            $key = self::key($role);
            $name = self::name($role);
            $roleDetails = $details[$key] ?? new RoleDetails;

            return [
                'id' => $key,
                'name' => $name,
                'label' => $roleDetails->label ?? $name,
                'description' => $roleDetails->description,
                'color' => $roleDetails->color,
                'icon' => $roleDetails->icon,
                'kind' => $this->kind($name),
                'permissions' => self::permissionNames($role),
                'members' => $membersByRole[(string) $key] ?? [],
            ];
        }, $state['roles']->all());

        usort($roles, static fn (array $a, array $b): int => [self::rank($a['kind']), mb_strtolower($a['label']), (string) $a['id']]
            <=> [self::rank($b['kind']), mb_strtolower($b['label']), (string) $b['id']]);

        $permissions = array_map(static fn (Model $permission): array => [
            'id' => self::key($permission),
            ...$definitions[self::name($permission)]->toArray(),
        ], $state['permissions']->all());

        $order = array_flip($catalog->defined());
        usort($permissions, static fn (array $a, array $b): int => [$order[$a['name']] ?? PHP_INT_MAX, $a['name']] <=> [$order[$b['name']] ?? PHP_INT_MAX, $b['name']]);

        $rows = [];
        foreach ($people as $key => $person) {
            $rows[] = [
                ...$person->toArray(),
                'roles' => $rolesByPerson[(string) $key] ?? [],
                'permissions' => $grantsByPerson[(string) $key] ?? [],
                'online' => in_array((string) $key, $online, true),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [mb_strtolower($a['name']), (string) $a['id']] <=> [mb_strtolower($b['name']), (string) $b['id']]);

        return new Snapshot(
            guard: $this->accessCenter->guard(),
            roles: $roles,
            permissions: $permissions,
            people: $rows,
            sessionsSupported: $this->accessCenter->features()->enabled('sessions.online'),
            fingerprint: $this->fingerprintOf($state, $details),
        );
    }

    /**
     * The fingerprint of the current state, without building the snapshot.
     */
    public function fingerprint(): string
    {
        $state = $this->state();
        $roleIds = array_values(array_map(static fn (Model $role): int|string => self::key($role), $state['roles']->all()));

        return $this->fingerprintOf($state, $this->accessCenter->roleDetailsStore()->get($roleIds));
    }

    /**
     * @return array{roles: Collection<int, Model>, permissions: Collection<int, Model>, memberships: list<array{0: string, 1: string}>, grants: list<array{0: string, 1: string}>}
     */
    private function state(): array
    {
        $guard = $this->accessCenter->guard();
        $role = $this->model($this->registrar->getRoleClass());
        $permission = $this->model($this->registrar->getPermissionClass());

        return [
            'roles' => $role->newQuery()->whereIn('guard_name', [$guard])->with('permissions')->orderBy($role->getKeyName())->get(),
            'permissions' => $permission->newQuery()->whereIn('guard_name', [$guard])->orderBy($permission->getKeyName())->get(),
            'memberships' => $this->pairs('model_has_roles', $this->registrar->pivotRole, $role),
            'grants' => $this->pairs('model_has_permissions', $this->registrar->pivotPermission, $permission, byName: true),
        ];
    }

    /**
     * Rows of a spatie pivot table for the people model and the managed guard,
     * as [person id, role id] or [person id, permission name].
     *
     * @return list<array{0: string, 1: string}>
     */
    private function pairs(string $tableKey, string $pivotKey, Model $related, bool $byName = false): array
    {
        $table = $this->config->get('permission.table_names.'.$tableKey);
        $modelKey = $this->config->get('permission.column_names.model_morph_key');
        $modelKey = is_string($modelKey) && $modelKey !== '' ? $modelKey : 'model_id';
        $people = $this->accessCenter->peopleDirectory()->model();

        $rows = $this->database->connection($related->getConnectionName())
            ->table(is_string($table) ? $table : $tableKey, 'pivot')
            ->join($related->getTable().' as related', 'related.'.$related->getKeyName(), '=', 'pivot.'.$pivotKey)
            ->where('related.guard_name', $this->accessCenter->guard())
            ->where('pivot.model_type', (new $people)->getMorphClass())
            ->orderBy('pivot.'.$modelKey)
            ->orderBy('related.'.($byName ? 'name' : $related->getKeyName()))
            ->get(['pivot.'.$modelKey.' as person', 'related.'.($byName ? 'name' : $related->getKeyName()).' as related']);

        $pairs = [];
        foreach ($rows as $row) {
            /** @var object{person: int|string, related: int|string} $row */
            $pairs[] = [(string) $row->person, (string) $row->related];
        }

        return $pairs;
    }

    /**
     * Person ids with a recent request, from the database session table.
     *
     * @param  list<int|string>  $people
     * @return list<string>
     */
    private function online(array $people): array
    {
        if ($people === [] || ! $this->accessCenter->features()->enabled('sessions.online')) {
            return [];
        }

        $connection = $this->config->get('session.connection');
        $table = $this->config->get('session.table');

        return array_values($this->database->connection(is_string($connection) ? $connection : null)
            ->table(is_string($table) ? $table : 'sessions')
            ->whereIn('user_id', $people)
            ->where('last_activity', '>=', now()->subMinutes(self::ONLINE_MINUTES)->getTimestamp())
            ->distinct()
            ->pluck('user_id')
            ->map(static fn (mixed $id): string => is_scalar($id) ? (string) $id : '')
            ->all());
    }

    /**
     * @param  array{roles: Collection<int, Model>, permissions: Collection<int, Model>, memberships: list<array{0: string, 1: string}>, grants: list<array{0: string, 1: string}>}  $state
     * @param  array<int|string, RoleDetails>  $details
     */
    private function fingerprintOf(array $state, array $details): string
    {
        return hash('sha256', json_encode([
            'guard' => $this->accessCenter->guard(),
            'roles' => $state['roles']->map(static fn (Model $role): array => [
                (string) self::key($role),
                self::name($role),
                self::permissionNames($role),
                ($details[self::key($role)] ?? new RoleDetails)->toArray(),
            ])->all(),
            'permissions' => $state['permissions']->map(static fn (Model $permission): array => [(string) self::key($permission), self::name($permission)])->all(),
            'memberships' => $state['memberships'],
            'grants' => $state['grants'],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return 'super'|'protected'|'custom'
     */
    private function kind(string $role): string
    {
        return match (true) {
            $this->accessCenter->isSuperRole($role) => 'super',
            $this->accessCenter->isProtectedRole($role) => 'protected',
            default => 'custom',
        };
    }

    private static function rank(string $kind): int
    {
        return match ($kind) {
            'super' => 0,
            'protected' => 1,
            default => 2,
        };
    }

    /**
     * @return list<string>
     */
    private static function permissionNames(Model $role): array
    {
        $permissions = $role->getRelationValue('permissions');
        $names = [];

        if ($permissions instanceof Collection) {
            foreach ($permissions as $permission) {
                $names[] = self::name($permission);
            }
        }

        sort($names);

        return $names;
    }

    private static function key(Model $model): int|string
    {
        $key = $model->getKey();

        return is_int($key) || is_string($key) ? $key : (string) $key;
    }

    private static function name(Model $model): string
    {
        return (string) $model->getAttribute('name');
    }

    private function model(string $class): Model
    {
        $model = app($class);

        if (! $model instanceof Model) {
            throw new LogicException("[{$class}] is not an Eloquent model.");
        }

        return $model;
    }
}
