<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Tests;

use DirectoryIterator;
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

    /**
     * Each parallel test process gets its own copy of the Laravel skeleton,
     * so a test that publishes files there, such as the install command,
     * cannot pull them away from a process that is booting.
     */
    public static function applicationBasePath()
    {
        $skeleton = parent::applicationBasePath();
        $token = getenv('TEST_TOKEN');

        if (! is_string($token) || $token === '' || ! is_dir($skeleton)) {
            return $skeleton;
        }

        $copy = sys_get_temp_dir().'/access-center-skeleton-'.md5($skeleton.'|'.filemtime($skeleton.'/composer.json')).'-'.$token;

        if (! is_dir($copy)) {
            $partial = $copy.'.'.getmypid();
            self::copySkeleton($skeleton, $partial);
            rename($partial, $copy);
        }

        return $copy;
    }

    /**
     * Copy a directory, keeping links as links, so the skeleton's vendor
     * link is not copied in full.
     */
    private static function copySkeleton(string $from, string $to): void
    {
        if (! is_dir($to)) {
            mkdir($to, 0777, true);
        }

        foreach (new DirectoryIterator($from) as $item) {
            if ($item->isDot()) {
                continue;
            }

            $target = $to.'/'.$item->getFilename();

            if ($item->isLink()) {
                symlink((string) ($item->getRealPath() ?: $item->getLinkTarget()), $target);
            } elseif ($item->isDir()) {
                self::copySkeleton($item->getPathname(), $target);
            } else {
                copy($item->getPathname(), $target);
            }
        }
    }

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
