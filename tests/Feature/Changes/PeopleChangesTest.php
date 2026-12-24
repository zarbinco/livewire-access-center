<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Zarbinco\AccessCenter\Exceptions\FeatureDisabledException;
use Zarbinco\AccessCenter\Facades\AccessCenter;

beforeEach(function (): void {
    $this->admin = samplePerson('admin@example.com');
});

it('gives and removes roles', function (): void {
    $support = samplePerson('support@example.com');

    $result = AccessCenter::changes()
        ->assignRole($support, Role::findByName('writer', 'web'))
        ->removeRole($support, Role::findByName('analyst', 'web'))
        ->apply($this->admin);

    expect($support->fresh()?->getRoleNames()->sort()->values()->all())->toBe(['support', 'writer'])
        ->and($result->changes[0]->toArray())->toBe([
            'action' => 'person.roles_changed',
            'subject' => 'person',
            'id' => $support->id,
            'name' => 'Ali Support',
            'details' => ['added' => ['writer'], 'removed' => ['analyst']],
        ]);
});

it('skips roles a person already has or does not have', function (): void {
    $writer = samplePerson('writer@example.com');

    $result = AccessCenter::changes()
        ->assignRole($writer, Role::findByName('writer', 'web'))
        ->removeRole($writer, Role::findByName('editor', 'web'))
        ->apply($this->admin);

    expect($result->isEmpty())->toBeTrue();
});

it('gives a role created in the same change set', function (): void {
    $newcomer = samplePerson('newcomer@example.com');

    $result = AccessCenter::changes()->createRole('auditor', ['reports.view'])->assignRole($newcomer, 'auditor')->apply($this->admin);

    expect($newcomer->fresh()?->hasRole('auditor'))->toBeTrue()
        ->and($result->createdRoles)->toHaveKey('new-1');
});

it('adds a person with no access only when adding people is on', function (): void {
    $newcomer = samplePerson('newcomer@example.com');
    AccessCenter::features()->disable('people.add');

    expect(fn () => AccessCenter::changes()->assignRole($newcomer, Role::findByName('writer', 'web'))->apply($this->admin))
        ->toThrow(FeatureDisabledException::class, '[people.add]')
        ->and(fn () => AccessCenter::changes()->assignRole(samplePerson('writer@example.com'), Role::findByName('analyst', 'web'))->apply($this->admin))
        ->not->toThrow(Throwable::class);

    AccessCenter::features()->enable('people.add')->disable('people.assign');

    expect(fn () => AccessCenter::changes()->assignRole($newcomer, Role::findByName('writer', 'web'))->apply($this->admin))
        ->not->toThrow(Throwable::class)
        ->and(fn () => AccessCenter::changes()->assignRole($newcomer, Role::findByName('analyst', 'web'))->apply($this->admin))
        ->toThrow(FeatureDisabledException::class, '[people.assign]');
});

it('grants and revokes direct permissions when they are on', function (): void {
    $writer = samplePerson('writer@example.com');

    expect(fn () => AccessCenter::changes()->givePermission($writer, 'reports.view')->apply($this->admin))
        ->toThrow(FeatureDisabledException::class, '[people.direct_permissions]');

    AccessCenter::features()->enable('people.direct_permissions');
    $result = AccessCenter::changes()->givePermission($writer, 'reports.view', 'reports.export')->apply($this->admin);

    expect(AccessCenter::snapshot()->person($writer->id)['permissions'])->toBe(['reports.export', 'reports.view'])
        ->and($result->changes[0]->details)->toBe(['granted' => ['reports.view', 'reports.export'], 'revoked' => []]);

    AccessCenter::changes()->revokePermission($writer, 'reports.view')->apply($this->admin);

    expect(AccessCenter::snapshot()->person($writer->id)['permissions'])->toBe(['reports.export']);
});

it('leaves roles of other guards alone', function (): void {
    config(['auth.guards.api' => ['driver' => 'session', 'provider' => 'users']]);
    $support = samplePerson('support@example.com');
    $support->assignRole(Role::findOrCreate('api-client', 'api'));

    AccessCenter::changes()->removeRole($support, Role::findByName('analyst', 'web'))->apply($this->admin);

    expect($support->fresh()?->roles->pluck('name')->sort()->values()->all())->toBe(['api-client', 'support']);
});

it('refuses unknown people, roles and permissions', function (array $person, string $field): void {
    AccessCenter::features()->enable('people.direct_permissions');

    try {
        AccessCenter::apply(['people' => [$person]], $this->admin);
        $this->fail('The change set was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
})->with([
    'person' => [['id' => 999, 'add' => [3]], 'people.0.id'],
    'role' => [['id' => 2, 'add' => [999]], 'people.0.add'],
    'removed role' => [['id' => 2, 'remove' => [999]], 'people.0.remove'],
    'permission' => [['id' => 2, 'grant' => ['posts.fly']], 'people.0.grant'],
    'add and remove' => [['id' => 2, 'add' => [3], 'remove' => [3]], 'people.0'],
    'grant and revoke' => [['id' => 2, 'grant' => ['posts.view'], 'revoke' => ['posts.view']], 'people.0'],
]);

it('reports ids that cannot be people as unknown', function (): void {
    try {
        AccessCenter::apply(['people' => [['id' => 'not-a-number', 'add' => [3]]]], $this->admin);
        $this->fail('The change set was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('people.0.id');
    }
});

it('gives the same role to several people in one change set', function (): void {
    $admin = samplePerson('admin@example.com');
    $writer = samplePerson('writer@example.com');
    $support = samplePerson('support@example.com');
    $analyst = Role::findByName('analyst', 'web');

    AccessCenter::apply(['people' => [
        ['id' => $writer->id, 'add' => [$analyst->id]],
        ['id' => $support->id, 'remove' => [$analyst->id]],
        ['id' => samplePerson('editor@example.com')->id, 'add' => [$analyst->id]],
    ]], $admin);

    expect($writer->fresh()->hasRole('analyst'))->toBeTrue()
        ->and($support->fresh()->hasRole('analyst'))->toBeFalse()
        ->and(samplePerson('editor@example.com')->hasRole('analyst'))->toBeTrue();
});
