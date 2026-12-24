<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Data;

/**
 * Everything the page shows, read in one pass: roles with their permissions
 * and members, the permissions of the guard, and the people who hold a role
 * or a direct permission. The fingerprint identifies this exact state, so a
 * change prepared against an older snapshot can be refused.
 *
 * @phpstan-type RoleRow array{id: int|string, name: string, label: string, description: string|null, color: string|null, icon: string|null, kind: 'super'|'protected'|'custom', permissions: list<string>, members: list<int|string>}
 * @phpstan-type PermissionRow array{id: int|string, name: string, label: string, group: string|null, description: string|null, requires: list<list<string>>, sensitive: bool}
 * @phpstan-type PersonRow array{id: int|string, name: string, contact: string|null, avatar: string|null, url: string|null, roles: list<int|string>, permissions: list<string>, online: bool}
 */
final readonly class Snapshot
{
    /**
     * @param  list<RoleRow>  $roles
     * @param  list<PermissionRow>  $permissions
     * @param  list<PersonRow>  $people
     */
    public function __construct(
        public string $guard,
        public array $roles,
        public array $permissions,
        public array $people,
        public bool $sessionsSupported,
        public string $fingerprint,
    ) {}

    /**
     * @return RoleRow|null
     */
    public function role(int|string $id): ?array
    {
        foreach ($this->roles as $role) {
            if ((string) $role['id'] === (string) $id) {
                return $role;
            }
        }

        return null;
    }

    /**
     * @return RoleRow|null
     */
    public function roleNamed(string $name): ?array
    {
        foreach ($this->roles as $role) {
            if ($role['name'] === $name) {
                return $role;
            }
        }

        return null;
    }

    /**
     * @return PersonRow|null
     */
    public function person(int|string $id): ?array
    {
        foreach ($this->people as $person) {
            if ((string) $person['id'] === (string) $id) {
                return $person;
            }
        }

        return null;
    }

    /**
     * @return array{guard: string, roles: list<RoleRow>, permissions: list<PermissionRow>, people: list<PersonRow>, sessions_supported: bool, fingerprint: string}
     */
    public function toArray(): array
    {
        return [
            'guard' => $this->guard,
            'roles' => $this->roles,
            'permissions' => $this->permissions,
            'people' => $this->people,
            'sessions_supported' => $this->sessionsSupported,
            'fingerprint' => $this->fingerprint,
        ];
    }
}
