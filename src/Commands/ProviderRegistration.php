<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Commands;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Makes sure the published AccessCenterServiceProvider is listed in
 * bootstrap/providers.php. The install step of spatie/laravel-package-tools
 * only finds the list when it names AppServiceProvider by its full class
 * name, which apps that import it with `use` do not.
 *
 * @internal
 */
final class ProviderRegistration
{
    public static function ensure(Application $app): bool
    {
        $provider = $app->getNamespace().'Providers\\AccessCenterServiceProvider';
        $path = $app->getBootstrapProvidersPath();

        if (! is_file($path) || ! is_file($app->path('Providers/AccessCenterServiceProvider.php'))) {
            return false;
        }

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }

        $listed = require $path;

        if (is_array($listed) && in_array($provider, $listed, true)) {
            return true;
        }

        return ServiceProvider::addProviderToBootstrapFile($provider, $path);
    }
}
