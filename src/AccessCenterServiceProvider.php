<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Spatie\Permission\PermissionRegistrar;
use Zarbinco\AccessCenter\Support\Assets;
use Zarbinco\AccessCenter\Support\DefaultGates;
use Zarbinco\AccessCenter\Support\Features;
use Zarbinco\AccessCenter\Support\Icons;

final class AccessCenterServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('access-center')
            ->hasConfigFile()
            ->hasTranslations()
            ->hasViews()
            ->hasAssets()
            ->hasMigration('create_access_center_roles_table')
            ->runsMigrations()
            ->hasRoute('web');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(Features::class);
        $this->app->singleton(AccessCenter::class);
        $this->app->singleton(Assets::class);
        $this->app->singleton(Icons::class);
    }

    public function packageBooted(): void
    {
        Livewire::addNamespace(
            'access-center',
            classNamespace: 'Zarbinco\\AccessCenter\\Livewire',
            classPath: __DIR__.'/Livewire',
            classViewPath: __DIR__.'/../resources/views/livewire',
        );

        // Forget a role's label, colour and icon when the role is deleted
        // anywhere in the app, also where the database has no foreign keys.
        $roleClass = $this->app->make(PermissionRegistrar::class)->getRoleClass();

        if (is_subclass_of($roleClass, Model::class)) {
            $roleClass::deleted(function (Model $role): void {
                $key = $role->getKey();

                if (is_int($key) || is_string($key)) {
                    $this->app->make(AccessCenter::class)->roleDetailsStore()->forget([$key]);
                }
            });
        }

        // Define the default gates after every provider has booted, so a
        // gate that the app defines anywhere in its own providers wins.
        $this->app->booted(function (): void {
            DefaultGates::define($this->app->make(Gate::class), $this->app->make(AccessCenter::class));
        });
    }
}
