<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;
use Spatie\LaravelPackageTools\Commands\InstallCommand;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Spatie\Permission\PermissionRegistrar;
use Zarbinco\AccessCenter\Commands\DoctorCommand;
use Zarbinco\AccessCenter\Commands\PermissionTablesCheck;
use Zarbinco\AccessCenter\Commands\ProviderRegistration;
use Zarbinco\AccessCenter\Commands\SyncCommand;
use Zarbinco\AccessCenter\Commands\UiKitSetup;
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
            ->hasRoute('web')
            ->publishesServiceProvider('AccessCenterServiceProvider')
            ->hasCommands(DoctorCommand::class, SyncCommand::class)
            ->hasInstallCommand(static function (InstallCommand $command): void {
                $command->setHidden(false);
                $command->setDescription('Publish the Access Center config and service provider, and run its migration');
                $command
                    ->startWith(static function (InstallCommand $command): void {
                        PermissionTablesCheck::offerToPublish($command);
                    })
                    ->publishConfigFile()
                    ->copyAndRegisterServiceProviderInApp()
                    ->askToRunMigrations()
                    ->endWith(static function (InstallCommand $command): void {
                        if (! ProviderRegistration::ensure($command->getLaravel())) {
                            $command->warn('  Add App\\Providers\\AccessCenterServiceProvider::class to bootstrap/providers.php.');
                        }

                        UiKitSetup::run($command, $command->getLaravel());

                        $command->newLine();
                        $command->line('  Next: check the setup with <info>php artisan access-center:doctor</info>.');
                        $command->line('  The gates in <info>app/Providers/AccessCenterServiceProvider.php</info> decide who may open the page and change access.');
                        $command->newLine();
                    });
            });
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(Features::class);
        $this->app->singleton(AccessCenter::class);
        $this->app->singleton(Assets::class);
        $this->app->singleton(Icons::class);
        $this->app->singleton(DefaultGates::class);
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
            $this->app->make(DefaultGates::class)->define($this->app->make(Gate::class), $this->app->make(AccessCenter::class), $this->app->make('config'));
        });
    }
}
