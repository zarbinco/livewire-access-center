<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Http\Controllers\AssetController;
use Zarbinco\AccessCenter\Livewire\Page;
use Zarbinco\AccessCenter\Support\Assets;

$path = AccessCenter::path();
$domain = config('access-center.domain');
$domain = is_string($domain) && $domain !== '' ? $domain : null;

// The page, when the app wants the package to register it.
if ($path !== null) {
    $page = Route::middleware([...(array) config('access-center.middleware', ['web', 'auth']), 'can:'.AccessCenter::ability('view')])
        ->prefix($path)
        ->name('access-center.');

    if ($domain !== null) {
        $page->domain($domain);
    }

    $page->group(static function (): void {
        Route::livewire('/', Page::class)->name('page');
    });
}

// The built CSS and JS. They hold no data, so they need no middleware.
$assets = Route::prefix(($path ?? 'access-center').'/assets')->name('access-center.');

if ($domain !== null) {
    $assets->domain($domain);
}

$assets->group(static function (): void {
    Route::get('{file}', AssetController::class)
        ->where('file', implode('|', array_map(preg_quote(...), array_keys(Assets::FILES))))
        ->name('asset');
});
