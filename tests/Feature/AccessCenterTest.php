<?php

declare(strict_types=1);

use Zarbinco\AccessCenter\AccessCenter as AccessCenterManager;
use Zarbinco\AccessCenter\Facades\AccessCenter;

it('registers one shared instance behind the facade', function (): void {
    expect(app(AccessCenterManager::class))->toBe(AccessCenter::getFacadeRoot())
        ->and(AccessCenter::features())->toBe(app(AccessCenterManager::class)->features());
});

it('merges the package config', function (): void {
    expect(config('access-center.path'))->toBe('access')
        ->and(config('access-center.abilities.manage'))->toBe('access-center.manage');
});

it('uses the default guard unless one is configured', function (): void {
    config(['auth.defaults.guard' => 'admin']);
    expect(AccessCenter::guard())->toBe('admin');

    config(['access-center.guard' => 'staff']);
    expect(AccessCenter::guard())->toBe('staff');
});

it('resolves the gate for each action', function (): void {
    config(['access-center.abilities' => [
        'view' => 'see-access',
        'manage' => 'run-access',
        'roles.delete' => 'delete-roles',
    ]]);

    expect(AccessCenter::ability('view'))->toBe('see-access')
        ->and(AccessCenter::ability())->toBe('run-access')
        ->and(AccessCenter::ability('roles.create'))->toBe('run-access')
        ->and(AccessCenter::ability('roles.delete'))->toBe('delete-roles');
});

it('falls back to the package gate names', function (): void {
    config(['access-center.abilities' => []]);

    expect(AccessCenter::ability('view'))->toBe('access-center.view')
        ->and(AccessCenter::ability('people.assign'))->toBe('access-center.manage');
});

it('treats super roles as protected', function (): void {
    config(['access-center.roles' => ['super' => ['owner'], 'protected' => ['customer', '', null]]]);

    expect(AccessCenter::superRoles())->toBe(['owner'])
        ->and(AccessCenter::protectedRoles())->toBe(['owner', 'customer'])
        ->and(AccessCenter::isSuperRole('owner'))->toBeTrue()
        ->and(AccessCenter::isSuperRole('customer'))->toBeFalse()
        ->and(AccessCenter::isProtectedRole('owner'))->toBeTrue()
        ->and(AccessCenter::isProtectedRole('editor'))->toBeFalse();
});

it('normalises the page path', function (mixed $path, ?string $expected): void {
    config(['access-center.path' => $path]);

    expect(AccessCenter::path())->toBe($expected);
})->with([
    ['access', 'access'],
    ['/admin/access/', 'admin/access'],
    [null, null],
    ['/', null],
]);

it('knows which locales are right to left', function (): void {
    expect(AccessCenter::isRtl('fa'))->toBeTrue()
        ->and(AccessCenter::isRtl('fa_IR'))->toBeTrue()
        ->and(AccessCenter::isRtl('ar-EG'))->toBeTrue()
        ->and(AccessCenter::isRtl('en'))->toBeFalse();

    app()->setLocale('he');
    config(['app.locale' => 'he']);

    expect(AccessCenter::isRtl())->toBeTrue();
});

it('ships English and Persian text with the same keys', function (): void {
    $english = Arr::dot(require dirname(__DIR__, 2).'/resources/lang/en/messages.php');
    $persian = Arr::dot(require dirname(__DIR__, 2).'/resources/lang/fa/messages.php');

    expect(array_keys($persian))->toEqualCanonicalizing(array_keys($english))
        ->and(__('access-center::messages.title'))->toBe('Access Center')
        ->and(__('access-center::messages.title', [], 'fa'))->toBe('مرکز دسترسی');
});

it('formats counts with or without the intl extension', function (): void {
    expect(AccessCenter::formatNumber(1234))->toBe('1,234');
});
