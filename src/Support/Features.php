<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Support;

use Illuminate\Contracts\Config\Repository;
use Zarbinco\AccessCenter\Exceptions\FeatureDisabledException;
use Zarbinco\AccessCenter\Exceptions\UnknownFeatureException;

/**
 * The one place that answers "is this feature turned on?".
 *
 * Values come from config('access-center.features'), and a key that the
 * app's published config lacks falls back to its default below. Runtime
 * switches made with enable() and disable() win over the config.
 */
final class Features
{
    /**
     * Every feature key with its default.
     *
     * @var array<string, bool>
     */
    public const array DEFAULTS = [
        'views.map' => true,
        'views.matrix' => true,
        'views.people' => true,
        'roles.create' => true,
        'roles.update' => true,
        'roles.delete' => true,
        'roles.permissions' => true,
        'roles.appearance' => true,
        'permissions.create' => false,
        'permissions.update' => false,
        'permissions.delete' => false,
        'people.assign' => true,
        'people.add' => true,
        'people.direct_permissions' => false,
        'sessions.online' => true,
        'sessions.sign_out' => true,
        'findings' => true,
        'command_palette' => true,
    ];

    /**
     * Features that only work with the database session driver.
     *
     * @var list<string>
     */
    private const array NEEDS_DATABASE_SESSIONS = ['sessions.online', 'sessions.sign_out'];

    /** @var array<string, bool> */
    private array $overrides = [];

    public function __construct(private readonly Repository $config) {}

    public function enabled(string $feature): bool
    {
        $this->assertKnown($feature);

        if (in_array($feature, self::NEEDS_DATABASE_SESSIONS, true) && $this->config->get('session.driver') !== 'database') {
            return false;
        }

        if (array_key_exists($feature, $this->overrides)) {
            return $this->overrides[$feature];
        }

        return (bool) $this->config->get('access-center.features.'.$feature, self::DEFAULTS[$feature]);
    }

    public function disabled(string $feature): bool
    {
        return ! $this->enabled($feature);
    }

    public function anyEnabled(string ...$features): bool
    {
        foreach ($features as $feature) {
            if ($this->enabled($feature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws FeatureDisabledException
     */
    public function ensureEnabled(string $feature): void
    {
        if ($this->disabled($feature)) {
            throw new FeatureDisabledException($feature);
        }
    }

    public function enable(string ...$features): self
    {
        return $this->switch($features, true);
    }

    public function disable(string ...$features): self
    {
        return $this->switch($features, false);
    }

    /**
     * Forget the runtime switches and go back to the config.
     */
    public function reset(): self
    {
        $this->overrides = [];

        return $this;
    }

    /**
     * @return array<string, bool>
     */
    public function all(): array
    {
        $features = [];

        foreach (array_keys(self::DEFAULTS) as $feature) {
            $features[$feature] = $this->enabled($feature);
        }

        return $features;
    }

    /**
     * @param  array<array-key, string>  $features
     */
    private function switch(array $features, bool $on): self
    {
        foreach ($features as $feature) {
            $this->assertKnown($feature);
            $this->overrides[$feature] = $on;
        }

        return $this;
    }

    private function assertKnown(string $feature): void
    {
        if (! array_key_exists($feature, self::DEFAULTS)) {
            throw new UnknownFeatureException($feature);
        }
    }
}
