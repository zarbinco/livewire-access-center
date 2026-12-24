<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Helps the install command when spatie/laravel-permission's tables do not
 * exist yet and its migration has not been published.
 *
 * @internal
 */
final class PermissionTablesCheck
{
    public static function offerToPublish(Command $command): void
    {
        if (self::tablesExist() || self::migrationPublished()) {
            return;
        }

        $command->comment('The tables of spatie/laravel-permission do not exist yet.');

        if ($command->confirm('Publish the migration of spatie/laravel-permission now?', true)) {
            $command->callSilently('vendor:publish', ['--tag' => 'permission-migrations']);
            $command->callSilently('vendor:publish', ['--tag' => 'permission-config']);
        }
    }

    public static function tablesExist(): bool
    {
        $table = config('permission.table_names.roles');

        return Schema::hasTable(is_string($table) ? $table : 'roles');
    }

    public static function migrationPublished(): bool
    {
        return glob(database_path('migrations/*_create_permission_tables.php')) !== [];
    }
}
