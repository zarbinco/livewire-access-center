<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter;

use Illuminate\Contracts\Config\Repository;
use Zarbinco\AccessCenter\Support\Features;

/**
 * Entry point of the package, also reachable through the AccessCenter facade.
 */
final class AccessCenter
{
    public function __construct(
        private readonly Repository $config,
        private readonly Features $features,
    ) {}

    public function features(): Features
    {
        return $this->features;
    }

    /**
     * The guard whose roles and permissions the page manages.
     */
    public function guard(): string
    {
        $guard = $this->config->get('access-center.guard') ?? $this->config->get('auth.defaults.guard');

        return is_string($guard) && $guard !== '' ? $guard : 'web';
    }

    /**
     * The gate that decides whether someone may do an action.
     *
     * 'view' opens the page. Any other action uses its own gate when the
     * config names one, and the 'manage' gate otherwise.
     */
    public function ability(string $action = 'manage'): string
    {
        /** @var array<string, string> $abilities */
        $abilities = (array) $this->config->get('access-center.abilities', []);

        return $abilities[$action]
            ?? ($action === 'view' ? 'access-center.view' : ($abilities['manage'] ?? 'access-center.manage'));
    }

    /**
     * Names of the roles that always keep every permission.
     *
     * @return list<string>
     */
    public function superRoles(): array
    {
        return $this->stringList('access-center.roles.super');
    }

    /**
     * Names of the roles that cannot be renamed or deleted, super roles included.
     *
     * @return list<string>
     */
    public function protectedRoles(): array
    {
        return array_values(array_unique([...$this->superRoles(), ...$this->stringList('access-center.roles.protected')]));
    }

    public function isSuperRole(string $role): bool
    {
        return in_array($role, $this->superRoles(), true);
    }

    public function isProtectedRole(string $role): bool
    {
        return in_array($role, $this->protectedRoles(), true);
    }

    /**
     * The page path, or null when the app registers no page route.
     */
    public function path(): ?string
    {
        $path = $this->config->get('access-center.path');

        return is_string($path) && trim($path, '/') !== '' ? trim($path, '/') : null;
    }

    public function isRtl(?string $locale = null): bool
    {
        $locale ??= (string) $this->config->get('app.locale', 'en');
        $language = strtolower(explode('_', str_replace('-', '_', $locale))[0]);

        return in_array($language, $this->stringList('access-center.rtl_locales'), true);
    }

    /**
     * @return list<string>
     */
    private function stringList(string $key): array
    {
        $values = $this->config->get($key, []);

        return array_values(array_filter(
            is_array($values) ? $values : [$values],
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        ));
    }
}
