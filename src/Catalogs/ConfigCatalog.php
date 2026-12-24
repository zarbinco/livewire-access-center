<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Catalogs;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Translation\Translator;
use Zarbinco\AccessCenter\Contracts\PermissionCatalog;
use Zarbinco\AccessCenter\Data\PermissionDefinition;

/**
 * Permissions described in config('access-center.permissions'):
 *
 *     'posts.publish' => [
 *         'label' => 'Publish posts',        // or a translation key
 *         'group' => 'Posts',
 *         'description' => 'Make a post visible to everyone.',
 *         'requires' => ['posts.view', ['posts.update', 'posts.create']],
 *         'sensitive' => true,
 *     ],
 *     'posts.view' => 'See posts',           // a label alone
 */
final class ConfigCatalog implements PermissionCatalog
{
    public function __construct(
        private readonly Repository $config,
        private readonly Translator $translator,
    ) {}

    public function describe(array $names): array
    {
        $entries = $this->entries();
        $definitions = [];

        foreach ($names as $name) {
            $entry = $entries[$name] ?? null;
            $fallback = PermissionDefinition::fromName($name);

            if (is_string($entry)) {
                $entry = ['label' => $entry];
            }

            if (! is_array($entry)) {
                $definitions[$name] = $fallback;

                continue;
            }

            $definitions[$name] = new PermissionDefinition(
                name: $name,
                label: $this->text($entry['label'] ?? null) ?? $name,
                group: $this->text($entry['group'] ?? null) ?? $fallback->group,
                description: $this->text($entry['description'] ?? null),
                requires: is_array($entry['requires'] ?? null) ? $entry['requires'] : [],
                sensitive: ($entry['sensitive'] ?? false) === true,
            );
        }

        return $definitions;
    }

    public function defined(): array
    {
        return array_values(array_filter(array_keys($this->entries()), is_string(...)));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function entries(): array
    {
        $entries = $this->config->get('access-center.permissions', []);

        return is_array($entries) ? $entries : [];
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $translated = $this->translator->get($value);

        return is_string($translated) ? $translated : $value;
    }
}
