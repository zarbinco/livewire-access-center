<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter;

use Illuminate\Contracts\Auth\Access\Gate;
use Livewire\Livewire;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Zarbinco\AccessCenter\Support\Assets;
use Zarbinco\AccessCenter\Support\DefaultGates;
use Zarbinco\AccessCenter\Support\Features;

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
            ->hasRoute('web');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(Features::class);
        $this->app->singleton(AccessCenter::class);
        $this->app->singleton(Assets::class);
    }

    public function packageBooted(): void
    {
        Livewire::addNamespace(
            'access-center',
            classNamespace: 'Zarbinco\\AccessCenter\\Livewire',
            classPath: __DIR__.'/Livewire',
            classViewPath: __DIR__.'/../resources/views/livewire',
        );

        // Define the default gates after every provider has booted, so a
        // gate that the app defines anywhere in its own providers wins.
        $this->app->booted(function (): void {
            DefaultGates::define($this->app->make(Gate::class), $this->app->make(AccessCenter::class));
        });
    }
}
