<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Catalogs;

use Zarbinco\AccessCenter\Contracts\PermissionCatalog;
use Zarbinco\AccessCenter\Data\PermissionDefinition;

/**
 * The default: permissions as they are in the database. The name is the
 * label, and "posts.create" goes in the group "posts".
 *
 * Given the config catalog, the entries of config('access-center.permissions')
 * add details to the permissions they name, so an app describes only the
 * ones that need a label, a requirement or a warning. The database stays
 * the list of permissions: nothing is reported missing or synced.
 */
final class DatabaseCatalog implements PermissionCatalog
{
    public function __construct(private readonly ?ConfigCatalog $details = null) {}

    public function describe(array $names): array
    {
        if ($this->details !== null) {
            return $this->details->describe($names);
        }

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
