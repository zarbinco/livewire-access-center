<?php

declare(strict_types=1);

use Zarbinco\AccessCenter\Exceptions\FeatureDisabledException;
use Zarbinco\AccessCenter\Exceptions\UnknownFeatureException;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Support\Features;

beforeEach(function (): void {
    config(['session.driver' => 'database']);
});

it('matches the documented defaults', function (): void {
    expect(AccessCenter::features()->all())->toBe(Features::DEFAULTS);
});

it('has a default for every key in the shipped config file', function (): void {
    $config = require dirname(__DIR__, 2).'/config/access-center.php';

    expect(array_keys(Arr::dot($config['features'])))->toEqualCanonicalizing(array_keys(Features::DEFAULTS))
        ->and(Arr::dot($config['features']))->toBe(Features::DEFAULTS);
});

it('reads the config', function (): void {
    config(['access-center.features.roles.delete' => false]);

    expect(AccessCenter::features()->enabled('roles.delete'))->toBeFalse()
        ->and(AccessCenter::features()->disabled('roles.delete'))->toBeTrue();
});

it('falls back to the default for a key the published config lacks', function (): void {
    config(['access-center.features' => ['views' => ['map' => false]]]);

    expect(AccessCenter::features()->enabled('views.map'))->toBeFalse()
        ->and(AccessCenter::features()->enabled('roles.create'))->toBeTrue()
        ->and(AccessCenter::features()->enabled('permissions.create'))->toBeFalse();
});

it('switches features at runtime over the config', function (): void {
    config(['access-center.features.permissions.create' => false]);

    AccessCenter::features()->enable('permissions.create')->disable('roles.delete', 'findings');

    expect(AccessCenter::features()->enabled('permissions.create'))->toBeTrue()
        ->and(AccessCenter::features()->enabled('roles.delete'))->toBeFalse()
        ->and(AccessCenter::features()->enabled('findings'))->toBeFalse();

    AccessCenter::features()->reset();

    expect(AccessCenter::features()->enabled('permissions.create'))->toBeFalse()
        ->and(AccessCenter::features()->enabled('roles.delete'))->toBeTrue();
});

it('turns session features off without the database session driver', function (string $feature): void {
    config(['session.driver' => 'file']);
    AccessCenter::features()->enable($feature);

    expect(AccessCenter::features()->enabled($feature))->toBeFalse();
})->with(['sessions.online', 'sessions.sign_out']);

it('refuses unknown feature keys', function (string $method, string $feature): void {
    expect(fn () => AccessCenter::features()->{$method}($feature))
        ->toThrow(UnknownFeatureException::class, "[{$feature}] is not an Access Center feature.");
})->with([
    ['enabled', 'roles.destroy'],
    ['enable', 'roles'],
    ['disable', 'views.graph'],
]);

it('throws when an action needs a feature that is off', function (): void {
    AccessCenter::features()->disable('roles.create');

    expect(fn () => AccessCenter::features()->ensureEnabled('roles.create'))
        ->toThrow(FeatureDisabledException::class, 'The Access Center feature [roles.create] is turned off.');

    AccessCenter::features()->ensureEnabled('roles.update');
});

it('tells whether any of several features is on', function (): void {
    AccessCenter::features()->disable('permissions.create', 'permissions.update', 'permissions.delete');

    expect(AccessCenter::features()->anyEnabled('permissions.create', 'permissions.update', 'permissions.delete'))->toBeFalse()
        ->and(AccessCenter::features()->anyEnabled('permissions.create', 'roles.create'))->toBeTrue();
});
