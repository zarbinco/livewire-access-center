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

it('asks for a UI kit when the app builds Tailwind CSS, and sets it up', function (): void {
    $css = resource_path('css/app.css');
    File::ensureDirectoryExists(dirname($css));
    File::put($css, "@import 'tailwindcss';\n@plugin \"daisyui\";\n");

    try {
        $this->artisan('access-center:install')
            ->expectsConfirmation('Would you like to run the migrations now?', 'no')
            ->expectsChoice('Which UI kit should the Access Center page use?', 'mary', [
                'native' => 'native: the package\'s own CSS',
                'mary' => 'mary: daisyUI classes, like maryUI',
                'tailwind' => 'tailwind: Tailwind CSS utilities',
            ])
            ->expectsOutputToContain('Added the package\'s views to the @source lines of resources/css/app.css.')
            ->assertSuccessful();

        expect(File::get(config_path('access-center.php')))->toContain("'ui' => 'mary',")
            ->and(File::get($css))->toContain("@source '../../vendor/zarbinco/livewire-access-center/resources/views';");
    } finally {
        File::deleteDirectory(resource_path('css'));
    }
});

it('keeps the native kit without asking when the app has no Tailwind build', function (): void {
    $this->artisan('access-center:install')
        ->doesntExpectOutputToContain('Which UI kit')
        ->expectsConfirmation('Would you like to run the migrations now?', 'no')
        ->assertSuccessful();

    expect(File::get(config_path('access-center.php')))->toContain("'ui' => 'native',");
});
