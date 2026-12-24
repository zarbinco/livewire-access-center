<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Commands;

use Illuminate\Console\Command;
use Spatie\Permission\PermissionRegistrar;
use Zarbinco\AccessCenter\AccessCenter;
use Zarbinco\AccessCenter\Support\PermissionTables;

/**
 * Creates the permissions that the catalog defines in code but the
 * database lacks. It never deletes or renames anything.
 */
final class SyncCommand extends Command
{
    protected $signature = 'access-center:sync
        {--dry-run : List what would be created, without creating it}';

    protected $description = 'Create the permissions your catalog defines but the database lacks';

    public function handle(AccessCenter $accessCenter, PermissionTables $tables, PermissionRegistrar $registrar): int
    {
        $guard = $accessCenter->guard();
        $defined = $accessCenter->permissionCatalog()->defined();

        if ($defined === []) {
            $this->components->info('The permission catalog defines no permissions in code, so there is nothing to sync.');

            return self::SUCCESS;
        }

        $model = $tables->permission();
        $existing = $tables->permissionNames();
        $missing = array_values(array_diff($defined, $existing));
        $extra = array_values(array_diff($existing, $defined));

        if ($missing === []) {
            $this->components->info("Every permission the catalog defines exists in the [{$guard}] guard.");
        } elseif ($this->option('dry-run')) {
            $this->components->info(count($missing)." permissions would be created in the [{$guard}] guard:");
            $this->components->bulletList($missing);
        } else {
            $model->getConnection()->transaction(static function () use ($missing, $model, $guard): void {
                foreach ($missing as $name) {
                    $model->newInstance()->setAttribute('name', $name)->setAttribute('guard_name', $guard)->save();
                }
            });

            $registrar->forgetCachedPermissions();
            $this->components->info(count($missing)." permissions were created in the [{$guard}] guard:");
            $this->components->bulletList($missing);
        }

        if ($extra !== []) {
            $this->components->warn(count($extra).' permissions exist in the database but not in the catalog. They were left alone:');
            $this->components->bulletList($extra);
        }

        return self::SUCCESS;
    }
}
