<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Gate as AccessGate;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Zarbinco\AccessCenter\AccessCenter;
use Zarbinco\AccessCenter\Support\DefaultGates;

it('lets members of a super role view and manage', function (): void {
    $admin = samplePerson('admin@example.com');
    $editor = samplePerson('editor@example.com');

    expect(Gate::forUser($admin)->allows('access-center.view'))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('access-center.manage'))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('access-center.view'))->toBeFalse()
        ->and(Gate::forUser($editor)->allows('access-center.manage'))->toBeFalse();
});

it('only counts super roles of the managed guard', function (): void {
    $person = samplePerson('newcomer@example.com');
    Role::findOrCreate('super-admin', 'api');

    config(['auth.guards.api' => ['driver' => 'session', 'provider' => 'users']]);
    $person->assignRole(Role::findByName('super-admin', 'api'));

    expect(Gate::forUser($person->fresh())->allows('access-center.manage'))->toBeFalse();

    config(['access-center.guard' => 'api']);

    expect(Gate::forUser($person->fresh())->allows('access-center.manage'))->toBeTrue();
});

it('lets nobody in when no super role is configured', function (): void {
    config(['access-center.roles.super' => []]);

    expect(Gate::forUser(samplePerson('admin@example.com'))->allows('access-center.manage'))->toBeFalse();
});

it('keeps gates that the app defined', function (): void {
    $gate = new AccessGate(app(), fn () => null);
    $gate->define('access-center.view', fn (): bool => true);
    $gate->define('access-center.manage', fn (): bool => false);

    (new DefaultGates)->define($gate, app(AccessCenter::class));

    $newcomer = samplePerson('newcomer@example.com');

    expect($gate->forUser($newcomer)->allows('access-center.view'))->toBeTrue()
        ->and($gate->forUser(samplePerson('admin@example.com'))->allows('access-center.manage'))->toBeFalse();
});

it('defines the gates named in the config', function (): void {
    config(['access-center.abilities' => ['view' => 'see-access', 'manage' => 'run-access']]);
    $gate = new AccessGate(app(), fn () => null);

    (new DefaultGates)->define($gate, app(AccessCenter::class));

    expect($gate->has(['see-access', 'run-access']))->toBeTrue()
        ->and($gate->forUser(samplePerson('admin@example.com'))->allows('see-access'))->toBeTrue();
});

it('refuses users without spatie roles', function (): void {
    $user = new class extends Illuminate\Foundation\Auth\User {};

    expect(app(AccessCenter::class)->holdsSuperRole($user))->toBeFalse();
});

it('remembers which gates it defined', function (): void {
    $gate = new AccessGate(app(), fn () => null);
    $gate->define('access-center.view', fn (): bool => true);
    $defaults = new DefaultGates;

    $defaults->define($gate, app(AccessCenter::class));

    expect($defaults->defined())->toBe(['access-center.manage'])
        ->and(app(DefaultGates::class)->defined())->toBe(['access-center.manage', 'access-center.view']);
});
