<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Support\Facades\Route;
use Throwable;
use Zarbinco\AccessCenter\AccessCenter;
use Zarbinco\AccessCenter\Roles\DatabaseRoleDetailsStore;
use Zarbinco\AccessCenter\Roles\LabelColumnRoleDetailsStore;
use Zarbinco\AccessCenter\Support\DefaultGates;
use Zarbinco\AccessCenter\Support\PermissionTables;
use Zarbinco\AccessCenter\Support\Ui;

/**
 * Checks the setup and says what to fix: the spatie tables, the guard and
 * the people model, the role details table, super and protected roles,
 * gates, sessions, the permission catalog, the page and its layout.
 */
final class DoctorCommand extends Command
{
    protected $signature = 'access-center:doctor';

    protected $description = 'Check the Access Center setup and explain what to fix';

    /** @var list<array{0: 'ok'|'info'|'warn'|'fail', 1: string, 2: string}> */
    private array $results = [];

    private bool $tablesExist = false;

    public function handle(
        AccessCenter $accessCenter,
        PermissionTables $tables,
        Repository $config,
        Gate $gate,
        DefaultGates $defaultGates,
        ViewFactory $views,
    ): int {
        $this->tables($tables, $config);
        $this->guardAndPeople($accessCenter, $config);
        $this->roleDetails($accessCenter);
        $this->roles($accessCenter, $tables);
        $this->gates($accessCenter, $tables, $config, $gate, $defaultGates);
        $this->sessions($accessCenter, $config);
        $this->catalog($accessCenter, $tables);
        $this->page($accessCenter, $config, $views);
        $this->icons($accessCenter, $config);
        $this->ui($accessCenter, $config);
        $this->features($accessCenter);

        $this->newLine();

        foreach ($this->results as [$status, $label, $detail]) {
            [$color, $mark] = match ($status) {
                'ok' => ['green', '✓'],
                'info' => ['gray', 'i'],
                'warn' => ['yellow', '!'],
                'fail' => ['red', '✗'],
            };

            $this->components->twoColumnDetail("<fg={$color};options=bold>{$mark}</> {$label}", $detail);
        }

        $failures = count(array_filter($this->results, static fn (array $result): bool => $result[0] === 'fail'));
        $warnings = count(array_filter($this->results, static fn (array $result): bool => $result[0] === 'warn'));

        $this->newLine();

        if ($failures > 0) {
            $this->components->error("{$failures} ".($failures === 1 ? 'problem needs' : 'problems need').' fixing before the Access Center can work.');

            return self::FAILURE;
        }

        $warnings > 0
            ? $this->components->warn("The Access Center works; {$warnings} ".($warnings === 1 ? 'thing is' : 'things are').' worth a look.')
            : $this->components->info('The Access Center is set up correctly.');

        return self::SUCCESS;
    }

    private function tables(PermissionTables $tables, Repository $config): void
    {
        if ($config->get('permission.teams') === true) {
            $this->add('fail', 'Teams', 'spatie/laravel-permission teams mode is on; the Access Center does not support it yet.');
        }

        $schema = $tables->connection()->getSchemaBuilder();
        $missing = [];

        foreach (['roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions'] as $key) {
            $table = $config->get('permission.table_names.'.$key);
            $table = is_string($table) ? $table : $key;

            if (! $schema->hasTable($table)) {
                $missing[] = $table;
            }
        }

        $this->tablesExist = $missing === [];
        $this->tablesExist
            ? $this->add('ok', 'Permission tables', 'All tables of spatie/laravel-permission exist.')
            : $this->add('fail', 'Permission tables', 'Missing: '.implode(', ', $missing).'. Run php artisan vendor:publish --tag=permission-migrations, then php artisan migrate.');

        if (! $this->tablesExist) {
            return;
        }

        foreach (['roles' => $tables->role(), 'permissions' => $tables->permission()] as $key => $model) {
            $column = $config->get('access-center.label_columns.'.$key);

            if (! is_string($column) || $column === '') {
                continue;
            }

            $schema->hasColumn($model->getTable(), $column)
                ? $this->add('ok', 'Label column', "{$model->getTable()}.{$column}")
                : $this->add('fail', 'Label column', "The {$model->getTable()} table has no column {$column}. Fix label_columns.{$key} in config/access-center.php.");
        }
    }

    private function guardAndPeople(AccessCenter $accessCenter, Repository $config): void
    {
        $guard = $accessCenter->guard();

        is_array($config->get('auth.guards.'.$guard))
            ? $this->add('ok', 'Guard', $guard)
            : $this->add('fail', 'Guard', "The guard [{$guard}] is not defined in config/auth.php. Set guard in config/access-center.php.");

        try {
            $model = $accessCenter->peopleDirectory()->model();
        } catch (Throwable $exception) {
            $this->add('fail', 'People', $exception->getMessage());

            return;
        }

        method_exists($model, 'assignRole')
            ? $this->add('ok', 'People', $model)
            : $this->add('fail', 'People', "{$model} must use the HasRoles trait of spatie/laravel-permission.");
    }

    private function roleDetails(AccessCenter $accessCenter): void
    {
        try {
            $store = $accessCenter->roleDetailsStore();
        } catch (Throwable $exception) {
            $this->add('fail', 'Role details', $exception->getMessage());

            return;
        }

        if ($store instanceof LabelColumnRoleDetailsStore) {
            $store = $store->inner();
        }

        if (! $store instanceof DatabaseRoleDetailsStore) {
            $this->add('info', 'Role details', 'Kept by '.$store::class.'.');

            return;
        }

        $table = $store->tableName();

        $store->connection()->getSchemaBuilder()->hasTable($table)
            ? $this->add('ok', 'Role details', "Table {$table}")
            : $this->add('fail', 'Role details', "The table {$table} is missing. Run php artisan migrate.");
    }

    private function roles(AccessCenter $accessCenter, PermissionTables $tables): void
    {
        $super = $accessCenter->superRoles();

        if ($super === []) {
            $this->add('warn', 'Super roles', 'None are configured, so the default gates let nobody in and nothing stops the last manager losing access.');
        } elseif ($this->tablesExist) {
            $existing = $tables->roleNames();
            $unknown = array_values(array_diff($super, $existing));
            $holders = $tables->superRoleHolders();

            match (true) {
                $unknown === $super => $this->add('warn', 'Super roles', implode(', ', $super).' does not exist yet. Create it and give it to the people who manage access.'),
                $holders === 0 => $this->add('warn', 'Super roles', 'Nobody holds '.implode(' or ', $super).', so the default gates let nobody in.'),
                default => $this->add('ok', 'Super roles', implode(', ', $super).' ('.$holders.' '.($holders === 1 ? 'person' : 'people').')'),
            };
        }

        $protected = array_values(array_diff($accessCenter->protectedRoles(), $super));

        if ($protected !== [] && $this->tablesExist) {
            $unknown = array_values(array_diff($protected, $tables->roleNames()));

            $unknown === []
                ? $this->add('ok', 'Protected roles', implode(', ', $protected))
                : $this->add('warn', 'Protected roles', 'Not found in the ['.$accessCenter->guard().'] guard: '.implode(', ', $unknown).'.');
        }
    }

    private function gates(AccessCenter $accessCenter, PermissionTables $tables, Repository $config, Gate $gate, DefaultGates $defaultGates): void
    {
        $permissions = $this->tablesExist ? $tables->permissionNames() : [];

        foreach (['view', 'manage'] as $action) {
            $ability = $accessCenter->ability($action);

            if ($this->anyOf($accessCenter, $gate, $ability, $action, $permissions)) {
                continue;
            }

            in_array($ability, $defaultGates->defined(), true)
                ? $this->add('info', 'Gate '.$ability, 'Defined by the package: people with a super role pass.')
                : $this->add('ok', 'Gate '.$ability, 'Defined by your app.');
        }

        $abilities = $config->get('access-center.abilities');

        foreach (array_keys(is_array($abilities) ? $abilities : []) as $action) {
            $action = (string) $action;

            if (in_array($action, ['view', 'manage'], true)) {
                continue;
            }

            $ability = $accessCenter->ability($action);

            if ($this->anyOf($accessCenter, $gate, $ability, $action, $permissions)) {
                continue;
            }

            match (true) {
                $gate->has($ability) => $this->add('ok', 'Gate '.$ability, 'Used for '.$action.'.'),
                in_array($ability, $permissions, true) => $this->add('ok', 'Gate '.$ability, 'Used for '.$action.'; people pass with the permission of that name.'),
                default => $this->add('warn', 'Gate '.$ability, "Used for {$action}, but no gate or permission has this name, so nobody can do it."),
            };
        }
    }

    /**
     * Report an ability that the config gives as a list. Returns false for
     * any other ability.
     *
     * @param  list<string>  $permissions
     */
    private function anyOf(AccessCenter $accessCenter, Gate $gate, string $ability, string $action, array $permissions): bool
    {
        if (! str_starts_with($ability, 'access-center.any.')) {
            return false;
        }

        $list = $accessCenter->abilityList(substr($ability, strlen('access-center.any.'))) ?? [];
        $unknown = array_values(array_filter($list, static fn (string $name): bool => ! $gate->has($name) && ! in_array($name, $permissions, true)));
        $detail = 'Used for '.$action.': any of '.implode(', ', $list).', or a super role.';

        $unknown === [] || ! $this->tablesExist
            ? $this->add('ok', 'Gate '.$ability, $detail)
            : $this->add('warn', 'Gate '.$ability, 'No gate or permission is named '.implode(', ', $unknown).'. '.$detail);

        return true;
    }

    private function sessions(AccessCenter $accessCenter, Repository $config): void
    {
        $driver = $config->get('session.driver');

        $driver === 'database'
            ? $this->add('ok', 'Sessions', 'Database sessions: online dots and Sign out everywhere can work.')
            : $this->add('info', 'Sessions', 'The session driver is '.(is_string($driver) ? $driver : 'unknown').', so online dots and Sign out everywhere are off.');
    }

    private function catalog(AccessCenter $accessCenter, PermissionTables $tables): void
    {
        try {
            $catalog = $accessCenter->permissionCatalog();
            $defined = $catalog->defined();
        } catch (Throwable $exception) {
            $this->add('fail', 'Permission catalog', $exception->getMessage());

            return;
        }

        if ($defined === []) {
            $this->add('ok', 'Permission catalog', $catalog::class.': permissions come from the database.');

            return;
        }

        if (! $this->tablesExist) {
            return;
        }

        $missing = array_diff($defined, $tables->permissionNames());

        $missing === []
            ? $this->add('ok', 'Permission catalog', $catalog::class.': '.count($defined).' permissions, all in the database.')
            : $this->add('warn', 'Permission catalog', count($missing).' of '.count($defined).' permissions are missing from the database. Run php artisan access-center:sync.');
    }

    private function page(AccessCenter $accessCenter, Repository $config, ViewFactory $views): void
    {
        $path = $accessCenter->path();

        if ($path === null) {
            $this->add('info', 'Page', 'No route; place <livewire:access-center::page /> in your own page.');
        } else {
            $middleware = array_values(array_filter((array) $config->get('access-center.middleware', []), is_string(...)));
            $url = Route::has('access-center.page') ? route('access-center.page', absolute: false) : '/'.$path;

            in_array('auth', $middleware, true) || array_filter($middleware, static fn (string $name): bool => str_starts_with($name, 'auth:')) !== []
                ? $this->add('ok', 'Page', $url)
                : $this->add('warn', 'Page', $url.' has no auth middleware, so guests get "forbidden" instead of the sign-in page.');
        }

        $layout = $config->get('access-center.layout');
        $view = is_array($layout) ? ($layout['extends'] ?? null) : $layout;

        if ($view === null) {
            $this->add('ok', 'Layout', 'The package\'s own layout.');
        } elseif (is_string($view) && ($views->exists($view) || $views->exists('components.'.$view))) {
            $this->add('ok', 'Layout', $view);
        } else {
            $this->add('fail', 'Layout', 'The layout view ['.(is_string($view) ? $view : get_debug_type($view)).'] does not exist.');
        }

        $font = $config->get('access-center.font');

        if (is_string($font) && trim($font) !== '' && $accessCenter->font() === null) {
            $this->add('warn', 'Font', 'Not a plain CSS font-family list, so the package\'s own font is used: '.$font);
        } elseif ($accessCenter->font() !== null) {
            $this->add('ok', 'Font', $accessCenter->font() === 'inherit' ? 'The layout\'s font.' : (string) $accessCenter->font());
        }
    }

    private function icons(AccessCenter $accessCenter, Repository $config): void
    {
        $extra = $config->get('access-center.icons');
        $broken = [];

        foreach (array_keys(is_array($extra) ? $extra : []) as $name) {
            if (! $accessCenter->icons()->has((string) $name)) {
                $broken[] = (string) $name;
            }
        }

        if ($broken !== []) {
            $this->add('warn', 'Icons', 'Cannot be shown: '.implode(', ', $broken).'. Check the file paths, or install blade-icons.');
        }
    }

    private function ui(AccessCenter $accessCenter, Repository $config): void
    {
        $ui = new Ui($config);
        $kit = $ui->kit();
        $configured = $config->get('access-center.ui');

        if ($configured !== null && $configured !== $kit) {
            $this->add('warn', 'UI kit', 'Unknown kit ['.(is_string($configured) ? $configured : get_debug_type($configured)).'], so the native one is used. Use native, mary or tailwind.');

            return;
        }

        if ($kit === 'native') {
            $this->add('ok', 'UI kit', 'native: the package\'s own CSS.');

            return;
        }

        $css = UiKitSetup::stylesheet(resource_path());
        $stylesheet = $css === null ? '' : (string) file_get_contents($css);
        $name = $css === null ? 'resources/css/app.css' : UiKitSetup::relative(base_path(), $css);
        $problems = [];

        if ($accessCenter->path() !== null && $config->get('access-center.layout') === null) {
            $problems[] = 'The package\'s own layout loads no Tailwind build: set layout to your app\'s layout.';
        }

        if ($css === null) {
            $problems[] = 'No stylesheet in resources/css, resources/sass or resources/scss loads Tailwind CSS v4.';
        } elseif (! UiKitSetup::hasSources($stylesheet)) {
            $problems[] = 'Add '.implode(' and ', UiKitSetup::sources($css, base_path())).' to '.$name.', then rebuild.';
        }

        if ($kit === 'mary' && $css !== null && ! str_contains($stylesheet, 'daisyui')) {
            $problems[] = 'The mary kit needs daisyUI 5 in '.$name.'.';
        }

        $problems === []
            ? $this->add('ok', 'UI kit', $kit === 'mary' ? 'mary: daisyUI classes, compiled by your Tailwind build.' : 'tailwind: Tailwind utilities, compiled by your build.')
            : $this->add('warn', 'UI kit '.$kit, implode(' ', $problems));
    }

    private function features(AccessCenter $accessCenter): void
    {
        $off = array_keys(array_filter($accessCenter->features()->all(), static fn (bool $on): bool => ! $on));

        $this->add('info', 'Features', $off === [] ? 'Everything is on.' : 'Off: '.implode(', ', $off).'.');
    }

    /**
     * @param  'ok'|'info'|'warn'|'fail'  $status
     */
    private function add(string $status, string $label, string $detail): void
    {
        $this->results[] = [$status, $label, $detail];
    }
}
