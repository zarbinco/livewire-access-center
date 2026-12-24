<?php

declare(strict_types=1);

use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Support\Icons;

it('ships every built-in role icon', function (): void {
    foreach (Icons::ROLE_ICONS as $name) {
        expect(AccessCenter::icons()->svg($name))->toStartWith('<svg ')->toContain('currentColor');
    }

    expect(AccessCenter::icons()->roleChoices())->toBe(Icons::ROLE_ICONS)
        ->and(count(Icons::ROLE_ICONS))->toBeGreaterThanOrEqual(40);
});

it('ships icons for the page itself', function (string $name): void {
    expect(AccessCenter::icons()->has($name))->toBeTrue();
})->with(['x-mark', 'plus', 'trash', 'magnifying-glass', 'check', 'exclamation-triangle']);

it('offers only the configured role icons', function (): void {
    config(['access-center.roles.icons' => ['key', 'truck', 'not-an-icon']]);

    expect(AccessCenter::icons()->roleChoices())->toBe(['key', 'truck']);
});

it('adds icons from SVG files', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'icon').'.svg';
    file_put_contents($path, '<svg viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>');
    config(['access-center.icons' => ['forklift' => $path, 'gone' => '/missing/file.svg']]);

    expect(AccessCenter::icons()->has('forklift'))->toBeTrue()
        ->and(AccessCenter::icons()->svg('forklift'))->toBe('<svg viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>')
        ->and(AccessCenter::icons()->has('gone'))->toBeFalse()
        ->and(AccessCenter::icons()->roleChoices())->toContain('forklift')->not->toContain('gone');
});

it('accepts blade-icons names without requiring the package', function (): void {
    config(['access-center.icons' => ['truck-fast' => 'blade:fas-truck-fast']]);

    expect(AccessCenter::icons()->has('truck-fast'))->toBeTrue()
        ->and(AccessCenter::icons()->svg('truck-fast'))->toBe('');
});

it('refuses names that are not icons', function (string $name): void {
    expect(AccessCenter::icons()->has($name))->toBeFalse()
        ->and(AccessCenter::icons()->svg($name))->toBe('');
})->with(['../composer', 'Key', 'missing-icon', '']);
