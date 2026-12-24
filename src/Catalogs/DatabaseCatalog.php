<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Catalogs;

use Zarbinco\AccessCenter\Contracts\PermissionCatalog;
use Zarbinco\AccessCenter\Data\PermissionDefinition;

/**
 * The default: permissions as they are in the database. The name is the
 * label, and "posts.create" goes in the group "posts".
 */
final class DatabaseCatalog implements PermissionCatalog
{
    public function describe(array $names): array
    {
        $definitions = [];

        foreach ($names as $name) {
            $definitions[$name] = PermissionDefinition::fromName($name);
        }

        return $definitions;
    }

    public function defined(): array
    {
        return [];
    }
}
