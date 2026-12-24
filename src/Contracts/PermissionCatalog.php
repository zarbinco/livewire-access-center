<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Contracts;

use Zarbinco\AccessCenter\Data\PermissionDefinition;

/**
 * Where labels, groups, descriptions and requirements of permissions come from.
 */
interface PermissionCatalog
{
    /**
     * Details for each of these permission names, keyed by name.
     *
     * @param  list<string>  $names
     * @return array<string, PermissionDefinition>
     */
    public function describe(array $names): array;

    /**
     * Permissions the app defines in code. php artisan access-center:sync
     * creates the ones missing from the database. Empty when the database
     * is the only source of permissions.
     *
     * @return list<string>
     */
    public function defined(): array;
}
