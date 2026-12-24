<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Support\DefaultGates;
use Zarbinco\AccessCenter\Tests\Fixtures\PostPermission;

beforeEach(function (): void {
    samplePerson('admin@example.com');
});

it('reports a working setup', function (): void {
    $this->artisan('access-center:doctor')
        ->expectsOutputToContain('All tables of spatie/laravel-permission exist.')
        ->expectsOutputToContain('Workbench\App\Models\User')
        ->expectsOutputToContain('super-admin (1 person)')
        ->expectsOutputToContain('Defined by the package')
        ->expectsOutputToContain('online dots and Sign out everywhere are off')
        ->expectsOutputToContain('Off: permissions.create')
        ->expectsOutputToContain('The Access Center is set up correctly.')
        ->assertSuccessful();
});

it('fails when a table is missing', function (): void {
    Schema::drop('access_center_roles');

    $this->artisan('access-center:doctor')
        ->expectsOutputToContain('The table access_center_roles is missing. Run php artisan migrate.')
        ->expectsOutputToContain('1 problem needs fixing')
        ->assertFailed();
});

it('fails in spatie teams mode', function (): void {
    config(['permission.teams' => true]);

    $this->artisan('access-center:doctor')->expectsOutputToContain('teams mode is on')->assertFailed();
});

it('fails with a guard or layout that does not exist', function (array $config, string $message): void {
    config($config);

    $this->artisan('access-center:doctor')->expectsOutputToContain($message)->assertFailed();
})->with([
    'guard' => [['access-center.guard' => 'staff'], 'The guard [staff] is not defined'],
    'layout' => [['access-center.layout' => 'layouts.missing'], 'The layout view [layouts.missing] does not exist.'],
    'classic layout' => [['access-center.layout' => ['extends' => 'layouts.gone', 'section' => 'content']], '[layouts.gone] does not exist'],
]);

it('accepts a component layout', function (): void {
    config(['access-center.layout' => 'component-layout']);

    $this->artisan('access-center:doctor')->expectsOutputToContain('component-layout')->assertSuccessful();
});

it('warns when nobody holds a super role', function (): void {
    DB::table('model_has_roles')->delete();

    $this->artisan('access-center:doctor')
        ->expectsOutputToContain('Nobody holds super-admin')
        ->expectsOutputToContain('worth a look')
        ->assertSuccessful();
});

it('warns about protected roles and gates that do not exist', function (): void {
    config([
        'access-center.roles.protected' => ['support', 'owners'],
        'access-center.abilities' => ['view' => 'access-center.view', 'manage' => 'access-center.manage', 'roles.delete' => 'delete-roles', 'people.assign' => 'users.manage'],
    ]);
    app()->instance(DefaultGates::class, new DefaultGates);

    $this->artisan('access-center:doctor')
        ->expectsOutputToContain('Not found in the [web] guard: owners.')
        ->expectsOutputToContain('Used for roles.delete, but no gate or permission has this name')
        ->expectsOutputToContain('people pass with the permission of that name')
        ->expectsOutputToContain('Defined by your app.')
        ->assertSuccessful();
});

it('suggests a sync when the catalog defines missing permissions', function (): void {
    AccessCenter::catalog(PostPermission::class);
    DB::table('permissions')->where('name', 'posts.delete')->delete();

    $this->artisan('access-center:doctor')
        ->expectsOutputToContain('1 of 3 permissions are missing from the database. Run php artisan access-center:sync.')
        ->assertSuccessful();
});

it('explains why session features are off or on', function (): void {
    config(['session.driver' => 'database']);

    $this->artisan('access-center:doctor')->expectsOutputToContain('Database sessions')->assertSuccessful();
});

it('warns when the page has no auth middleware', function (): void {
    config(['access-center.middleware' => ['web']]);

    $this->artisan('access-center:doctor')->expectsOutputToContain('has no auth middleware')->assertSuccessful();
});

it('reports the font, and warns about one it cannot use', function (): void {
    config(['access-center.font' => '"Vazirmatn", sans-serif']);
    $this->artisan('access-center:doctor')->expectsOutputToContain('"Vazirmatn", sans-serif');

    config(['access-center.font' => 'Inter; color: red']);
    $this->artisan('access-center:doctor')->expectsOutputToContain('Not a plain CSS font-family list');
});

it('checks the UI kit against the app\'s Tailwind build', function (): void {
    $css = resource_path('css/app.css');

    try {
        $this->artisan('access-center:doctor')->expectsOutputToContain('native: the package\'s own CSS.');

        config(['access-center.ui' => 'bootstrap']);
        $this->artisan('access-center:doctor')->expectsOutputToContain('Unknown kit [bootstrap]');

        config(['access-center.ui' => 'mary', 'access-center.layout' => 'component-layout']);
        $this->artisan('access-center:doctor')->expectsOutputToContain('No stylesheet in resources/css, resources/sass or resources/scss loads Tailwind CSS v4.');

        File::ensureDirectoryExists(dirname($css));
        File::put($css, "@import 'tailwindcss';\n");
        $this->artisan('access-center:doctor')->expectsOutputToContain("../../vendor/zarbinco/livewire-access-center/resources/ui'; to resources/css/app.css, then rebuild.");
        $this->artisan('access-center:doctor')->expectsOutputToContain('The mary kit needs daisyUI 5 in resources/css/app.css.');

        File::put($css, "@import 'tailwindcss';\n@plugin \"daisyui\";\n@source '../../vendor/zarbinco/livewire-access-center/resources/views';\n");
        $this->artisan('access-center:doctor')->expectsOutputToContain('mary: daisyUI classes, compiled by your Tailwind build.');

        config(['access-center.layout' => null]);
        $this->artisan('access-center:doctor')->expectsOutputToContain('The package\'s own layout loads no Tailwind build');
    } finally {
        File::deleteDirectory(resource_path('css'));
    }
});

it('does not ask for a layout when the app shows the page in its own', function (): void {
    $css = resource_path('css/app.css');
    File::ensureDirectoryExists(dirname($css));
    File::put($css, "@import 'tailwindcss';\n@source '../../vendor/zarbinco/livewire-access-center/resources/views';\n");
    config(['access-center.ui' => 'tailwind', 'access-center.path' => null, 'access-center.layout' => null]);

    try {
        $this->artisan('access-center:doctor')->expectsOutputToContain('tailwind: Tailwind utilities, compiled by your build.');
    } finally {
        File::deleteDirectory(resource_path('css'));
    }
});
