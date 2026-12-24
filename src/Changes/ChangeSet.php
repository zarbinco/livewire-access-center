<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Changes;

use BackedEnum;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Zarbinco\AccessCenter\AccessCenter;
use Zarbinco\AccessCenter\Data\ChangeResult;
use Zarbinco\AccessCenter\Support\PermissionTables;

/**
 * Builds a change set for AccessCenter::apply() in PHP, for scripts and
 * tests. The page sends the same structure as an array:
 *
 *     [
 *         'fingerprint' => '…',   // optional: refuse the change if anything changed since this snapshot
 *         'permissions' => ['create' => [['name' => …]], 'update' => [['id' => …, 'name' => …]], 'delete' => [id, …]],
 *         'roles' => [
 *             'create' => [['key' => 'new-1', 'name' => …, 'label' => …, 'description' => …, 'color' => …, 'icon' => …, 'permissions' => [names]]],
 *             'update' => [['id' => …, 'name' => …, 'label' => …, 'description' => …, 'color' => …, 'icon' => …, 'permissions' => [names]]],
 *             'delete' => [id, …],
 *         ],
 *         'people' => [['id' => …, 'add' => [role id or key], 'remove' => [role id], 'grant' => [names], 'revoke' => [names]]],
 *     ]
 *
 * Every part is optional, and an update changes only the keys it holds.
 * Permission names refer to the names after the change set is applied.
 *
 * Here, roles and permissions can also be given by name: the builder looks
 * up their ids in the managed guard.
 */
final class ChangeSet
{
    /** @var array<string, mixed> */
    private array $changes = [];

    /** @var array<string, string> Keys of the roles created here, by name. */
    private array $createdRoles = [];

    public function __construct(private readonly ?ChangeService $service = null) {}

    /**
     * Refuse the change set when the roles, permissions or people changed
     * after the snapshot with this fingerprint was read.
     */
    public function basedOn(string $fingerprint): self
    {
        $this->changes['fingerprint'] = $fingerprint;

        return $this;
    }

    /**
     * @param  list<string|BackedEnum>  $permissions
     */
    public function createRole(
        string $name,
        array $permissions = [],
        ?string $label = null,
        ?string $description = null,
        ?string $color = null,
        ?string $icon = null,
    ): self {
        $key = 'new-'.(count($this->createdRoles) + 1);
        $this->createdRoles[$name] = $key;

        $this->changes['roles']['create'][] = array_filter([
            'key' => $key,
            'name' => $name,
            'label' => $label,
            'description' => $description,
            'color' => $color,
            'icon' => $icon,
            'permissions' => $permissions === [] ? null : self::names($permissions),
        ], static fn (mixed $value): bool => $value !== null);

        return $this;
    }

    /**
     * Change only what is given. Pass an empty string to clear a label,
     * description, colour or icon.
     *
     * @param  list<string|BackedEnum>|null  $permissions  The role's complete new list of permissions.
     */
    public function updateRole(
        Model|int|string $role,
        ?string $name = null,
        ?array $permissions = null,
        ?string $label = null,
        ?string $description = null,
        ?string $color = null,
        ?string $icon = null,
    ): self {
        $this->changes['roles']['update'][] = array_filter([
            'id' => $this->role($role),
            'name' => $name,
            'label' => $label,
            'description' => $description,
            'color' => $color,
            'icon' => $icon,
            'permissions' => $permissions === null ? null : self::names($permissions),
        ], static fn (mixed $value): bool => $value !== null);

        return $this;
    }

    public function deleteRole(Model|int|string $role): self
    {
        $this->changes['roles']['delete'][] = $this->role($role);

        return $this;
    }

    public function createPermission(string|BackedEnum $name): self
    {
        $this->changes['permissions']['create'][] = ['name' => self::name($name)];

        return $this;
    }

    public function renamePermission(Model|int|string|BackedEnum $permission, string|BackedEnum $name): self
    {
        $this->changes['permissions']['update'][] = ['id' => $this->permission($permission), 'name' => self::name($name)];

        return $this;
    }

    public function deletePermission(Model|int|string|BackedEnum $permission): self
    {
        $this->changes['permissions']['delete'][] = $this->permission($permission);

        return $this;
    }

    /**
     * Give roles to a person. A role is a model, an id, a role name, or the
     * name of a role created earlier in this change set.
     */
    public function assignRole(Model|int|string $person, Model|int|string ...$roles): self
    {
        foreach ($roles as $role) {
            $this->person($person, 'add', is_string($role) && isset($this->createdRoles[$role]) ? $this->createdRoles[$role] : $this->role($role));
        }

        return $this;
    }

    public function removeRole(Model|int|string $person, Model|int|string ...$roles): self
    {
        foreach ($roles as $role) {
            $this->person($person, 'remove', $this->role($role));
        }

        return $this;
    }

    public function givePermission(Model|int|string $person, string|BackedEnum ...$permissions): self
    {
        foreach ($permissions as $permission) {
            $this->person($person, 'grant', self::name($permission));
        }

        return $this;
    }

    public function revokePermission(Model|int|string $person, string|BackedEnum ...$permissions): self
    {
        foreach ($permissions as $permission) {
            $this->person($person, 'revoke', self::name($permission));
        }

        return $this;
    }

    /**
     * Apply the change set as the given person, or as the signed-in user.
     */
    public function apply(?Authenticatable $actor = null): ChangeResult
    {
        return ($this->service ?? app(ChangeService::class))->apply($this->toArray(), $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $changes = $this->changes;

        if (isset($changes['people']) && is_array($changes['people'])) {
            $changes['people'] = array_values($changes['people']);
        }

        return $changes;
    }

    private function person(Model|int|string $person, string $list, int|string $value): void
    {
        $id = self::key($person);
        $this->changes['people'][(string) $id] ??= ['id' => $id, 'add' => [], 'remove' => [], 'grant' => [], 'revoke' => []];
        $this->changes['people'][(string) $id][$list][] = $value;
    }

    /**
     * The id of a role given as a model, an id, or a name in the managed guard.
     */
    private function role(Model|int|string $role): int|string
    {
        return is_string($role) ? $this->idByName(app(PermissionTables::class)->role(), $role) : self::key($role);
    }

    /**
     * The id of a permission given as a model, an id, or a name in the managed guard.
     */
    private function permission(Model|int|string|BackedEnum $permission): int|string
    {
        if ($permission instanceof BackedEnum) {
            $permission = (string) $permission->value;
        }

        return is_string($permission) ? $this->idByName(app(PermissionTables::class)->permission(), $permission) : self::key($permission);
    }

    private function idByName(Model $model, string $name): int|string
    {
        $id = $model->newQuery()
            ->whereIn('guard_name', [app(AccessCenter::class)->guard()])
            ->whereIn('name', [$name])
            ->value($model->getKeyName());

        return is_int($id) || is_string($id) ? $id : $name;
    }

    private static function key(Model|int|string $model): int|string
    {
        if (! $model instanceof Model) {
            return $model;
        }

        $key = $model->getKey();

        return is_int($key) || is_string($key) ? $key : (string) $key;
    }

    /**
     * @param  list<string|BackedEnum>  $names
     * @return list<string>
     */
    private static function names(array $names): array
    {
        return array_map(self::name(...), $names);
    }

    private static function name(string|BackedEnum $name): string
    {
        return $name instanceof BackedEnum ? (string) $name->value : $name;
    }
}
