<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Livewire\Page;

$path = AccessCenter::path();

if ($path !== null) {
    $routes = Route::middleware([...(array) config('access-center.middleware', ['web', 'auth']), 'can:'.AccessCenter::ability('view')])
        ->prefix($path)
        ->name('access-center.');

    $domain = config('access-center.domain');

    if (is_string($domain) && $domain !== '') {
        $routes->domain($domain);
    }

    $routes->group(static function (): void {
        Route::livewire('/', Page::class)->name('page');
    });
}
