<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->providers = base_path('bootstrap/providers.php');
    $this->originalProviders = File::get($this->providers);
    File::put($this->providers, "<?php\n\nreturn [\n    App\\Providers\\AppServiceProvider::class,\n];\n");
});

afterEach(function (): void {
    File::put($this->providers, $this->originalProviders);
    File::delete([config_path('access-center.php'), app_path('Providers/AccessCenterServiceProvider.php')]);
});

it('publishes the config and a service provider with the gates', function (): void {
    $this->artisan('access-center:install')
        ->expectsConfirmation('Would you like to run the migrations now?', 'no')
        ->expectsOutputToContain('php artisan access-center:doctor')
        ->assertSuccessful();

    expect(config_path('access-center.php'))->toBeFile()
        ->and(File::get(app_path('Providers/AccessCenterServiceProvider.php')))
        ->toContain('namespace App\Providers;')
        ->toContain("Gate::define('access-center.manage'")
        ->and(File::get($this->providers))->toContain('App\Providers\AccessCenterServiceProvider::class');
});

it('registers the provider when the app imports its providers with use', function (): void {
    File::put($this->providers, "<?php\n\nuse App\\Providers\\AppServiceProvider;\n\nreturn [\n    AppServiceProvider::class,\n];\n");

    $this->artisan('access-center:install')
        ->expectsConfirmation('Would you like to run the migrations now?', 'no')
        ->assertSuccessful();

    $providers = require $this->providers;

    expect($providers)->toBe(['App\Providers\AccessCenterServiceProvider', 'App\Providers\AppServiceProvider']);

    $this->artisan('access-center:install')
        ->expectsConfirmation('Would you like to run the migrations now?', 'no')
        ->assertSuccessful();

    expect(require $this->providers)->toBe($providers);
});

it('is listed among the artisan commands', function (): void {
    $this->artisan('list')->expectsOutputToContain('access-center:install')->assertSuccessful();
});
