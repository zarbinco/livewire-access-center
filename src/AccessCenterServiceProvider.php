<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Zarbinco\AccessCenter\Support\Features;

final class AccessCenterServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('access-center')
            ->hasConfigFile()
            ->hasTranslations();
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(Features::class);
        $this->app->singleton(AccessCenter::class);
    }
}
