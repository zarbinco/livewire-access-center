<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Zarbinco\AccessCenter\Facades\AccessCenter;

beforeEach(function (): void {
    $this->admin = samplePerson('admin@example.com');
});

it('needs an actor', function (): void {
    expect(fn () => AccessCenter::changes()->createRole('auditor')->apply())
        ->toThrow(AuthorizationException::class, 'Sign in to change access.');
});

it('acts as the signed-in user by default', function (): void {
    $this->actingAs($this->admin);

    expect(AccessCenter::changes()->createRole('auditor')->apply()->createdRoles)->toHaveKey('new-1');
});

it('refuses people who may not manage access, and saves nothing', function (): void {
    expect(fn () => AccessCenter::changes()->createRole('auditor')->apply(samplePerson('editor@example.com')))
        ->toThrow(AuthorizationException::class);

    expect(Role::query()->where('name', 'auditor')->exists())->toBeFalse();
});

it('checks each action against its own gate when the config names one', function (): void {
    config(['access-center.abilities.people.assign' => 'access-center.people.assign']);
    Gate::define('access-center.people.assign', fn ($user) => $user->hasRole('support'));
    $support = samplePerson('support@example.com');
    $writer = samplePerson('writer@example.com');

    AccessCenter::changes()->assignRole($writer, Role::findByName('analyst', 'web'))->apply($support);

    expect($writer->fresh()?->hasRole('analyst'))->toBeTrue()
        ->and(fn () => AccessCenter::changes()->createRole('auditor')->apply($support))->toThrow(AuthorizationException::class)
        ->and(fn () => AccessCenter::changes()->assignRole($writer, Role::findByName('editor', 'web'))->apply($this->admin))->toThrow(AuthorizationException::class);
});

it('passes the person and the role to the gate', function (): void {
    config(['access-center.abilities.people.assign' => 'access-center.people.assign']);
    Gate::define('access-center.people.assign', fn ($user, Model $person, Role $role): bool => $role->name === 'analyst');
    $writer = samplePerson('writer@example.com');

    AccessCenter::changes()->assignRole($writer, Role::findByName('analyst', 'web'))->apply($this->admin);

    expect($writer->fresh()?->hasRole('analyst'))->toBeTrue()
        ->and(fn () => AccessCenter::changes()->assignRole($writer, Role::findByName('editor', 'web'))->apply($this->admin))
        ->toThrow(AuthorizationException::class);
});

it('passes the role to the gates of role actions', function (string $action, Closure $change): void {
    $seen = [];
    config(['access-center.abilities.'.$action => 'test.'.$action]);
    Gate::define('test.'.$action, function ($user, Role $role) use (&$seen): bool {
        $seen[] = $role->name;

        return true;
    });

    $change(AccessCenter::changes())->apply($this->admin);

    expect($seen)->toBe(['writer']);
})->with([
    'update' => ['roles.update', fn ($changes) => $changes->updateRole(Role::findByName('writer', 'web'), label: 'Writers')],
    'permissions' => ['roles.permissions', fn ($changes) => $changes->updateRole(Role::findByName('writer', 'web'), permissions: [])],
    'appearance' => ['roles.appearance', fn ($changes) => $changes->updateRole(Role::findByName('writer', 'web'), color: '#000000')],
    'delete' => ['roles.delete', fn ($changes) => $changes->deleteRole(Role::findByName('writer', 'web'))],
]);

it('checks the actor as stored now, not as loaded earlier', function (): void {
    $admin = samplePerson('admin@example.com');
    $admin->load('roles');
    DB::table('model_has_roles')->where('model_id', $admin->id)->delete();
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    expect($admin->hasRole('super-admin'))->toBeTrue()
        ->and(fn () => AccessCenter::changes()->createRole('auditor')->apply($admin))->toThrow(AuthorizationException::class);
});

it('tells when the actor removed their own access', function (): void {
    $second = samplePerson('editor@example.com');
    $second->assignRole('super-admin');

    expect(AccessCenter::changes()->assignRole($second, 'writer')->apply($this->admin)->actorLostAccess)->toBeFalse()
        ->and(AccessCenter::changes()->removeRole($this->admin, Role::findByName('super-admin', 'web'))->apply($this->admin)->actorLostAccess)->toBeTrue();
});
