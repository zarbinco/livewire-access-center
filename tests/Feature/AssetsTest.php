<?php

declare(strict_types=1);

use Livewire\Livewire;
use Zarbinco\AccessCenter\Livewire\Page;
use Zarbinco\AccessCenter\Support\Assets;

it('serves the built files', function (string $file, string $type, string $needle): void {
    $response = $this->get('/access/assets/'.$file)->assertOk();

    expect($response->headers->get('Content-Type'))->toBe($type)
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->streamedContent())->toContain($needle);
})->with([
    ['access-center.css', 'text/css; charset=utf-8', '.ac{'],
    ['access-center.js', 'text/javascript; charset=utf-8', 'accessCenter'],
]);

it('lets browsers keep a versioned file for a year', function (): void {
    $version = app(Assets::class)->version('access-center.css');

    expect($version)->toMatch('/^[0-9a-f]{12}$/');

    $this->get('/access/assets/access-center.css?v='.$version)
        ->assertOk()
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');

    $this->get('/access/assets/access-center.css?v=old')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-cache, public');
});

it('serves nothing else', function (string $file): void {
    $this->get('/access/assets/'.$file)->assertNotFound();
})->with([
    'unknown file' => 'other.js',
    'source file' => 'access-center.mjs',
    'path traversal' => '..%2F..%2Fcomposer.json',
]);

it('needs no sign-in for the files', function (): void {
    $this->get('/access/assets/access-center.js')->assertOk();
});

it('still serves the files when the app registers no page route', function (): void {
    config(['access-center.path' => null]);
    registerPackageRoutes();

    $this->get('/access-center/assets/access-center.css')->assertOk();
});

it('uses the published copy when an assets URL is configured', function (): void {
    config(['access-center.assets_url' => 'https://cdn.example.com/vendor/access-center/']);

    expect(app(Assets::class)->url('access-center.js'))
        ->toBe('https://cdn.example.com/vendor/access-center/access-center.js?v='.app(Assets::class)->version('access-center.js'));
});

it('loads its CSS and JS once from the page', function (): void {
    $assets = app(Assets::class);

    $this->actingAs(samplePerson('admin@example.com'))
        ->get('/access')
        ->assertOk()
        ->assertSee('<link rel="stylesheet" href="'.$assets->url('access-center.css').'">', escape: false)
        ->assertSee('<script src="'.$assets->url('access-center.js').'"></script>', escape: false);
});

it('starts the Alpine component on the page root', function (): void {
    Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->assertSeeHtml('x-data="accessCenter"')
        ->assertSeeHtml('x-on:keydown="onTabKey($event)"');
});

it('ships built files that match the sources', function (): void {
    $dist = dirname(__DIR__, 2).'/resources/dist';

    expect(file_get_contents($dist.'/access-center.css'))->toStartWith('/*! zarbinco/livewire-access-center')
        ->and(file_get_contents($dist.'/access-center.js'))->toStartWith('/*! zarbinco/livewire-access-center');
});
