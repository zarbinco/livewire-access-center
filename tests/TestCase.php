<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\Concerns\WithLaravelMigrations;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\PermissionServiceProvider;
use Workbench\App\Models\User;
use Zarbinco\AccessCenter\AccessCenterServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;
    use WithLaravelMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function getPackageProviders($app): array
    {
        return [
            PermissionServiceProvider::class,
            LivewireServiceProvider::class,
            AccessCenterServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        // SQLite in memory by default; CI sets ACCESS_CENTER_TEST_DB to mysql or pgsql.
        $connection = getenv('ACCESS_CENTER_TEST_DB');

        $app['config']->set('database.default', is_string($connection) && $connection !== '' ? $connection : 'testing');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('permission.cache.store', 'array');
        $app['config']->set('view.paths', [...$app['config']->get('view.paths', []), __DIR__.'/views']);
    }

    protected function defineRoutes($router): void
    {
        $router->get('login', static fn (): string => 'Sign in')->name('login');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__).'/workbench/database/migrations');
    }
}
