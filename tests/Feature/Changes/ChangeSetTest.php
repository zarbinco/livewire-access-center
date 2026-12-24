<?php

declare(strict_types=1);

use Spatie\Permission\Models\Role;
use Zarbinco\AccessCenter\Exceptions\FeatureDisabledException;
use Zarbinco\AccessCenter\Exceptions\StaleSnapshotException;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Tests\Fixtures\PostPermission;

beforeEach(function (): void {
    $this->admin = samplePerson('admin@example.com');
});

it('builds the array the page sends', function (): void {
    $writer = Role::findByName('writer', 'web');
    $newcomer = samplePerson('newcomer@example.com');

    expect(AccessCenter::changes()
        ->basedOn(str_repeat('a', 64))
        ->createPermission(PostPermission::Delete)
        ->renamePermission('posts.view', 'posts.read')
        ->deletePermission(PostPermission::Publish)
        ->createRole('auditor', ['reports.view'], color: '#000000')
        ->updateRole('writer', label: 'Writers', permissions: [])
        ->deleteRole('archived')
        ->assignRole($newcomer, 'auditor', 'writer')
        ->removeRole($newcomer, $writer)
        ->givePermission($newcomer->id, PostPermission::View)
        ->revokePermission($newcomer, 'reports.view')
        ->toArray())->toBe([
            'fingerprint' => str_repeat('a', 64),
            'permissions' => [
                'create' => [['name' => 'posts.delete']],
                'update' => [['id' => 1, 'name' => 'posts.read']],
                'delete' => [5],
            ],
            'roles' => [
                'create' => [['key' => 'new-1', 'name' => 'auditor', 'color' => '#000000', 'permissions' => ['reports.view']]],
                'update' => [['id' => $writer->id, 'label' => 'Writers', 'permissions' => []]],
                'delete' => [Role::findByName('archived', 'web')->id],
            ],
            'people' => [[
                'id' => $newcomer->id,
                'add' => ['new-1', $writer->id],
                'remove' => [$writer->id],
                'grant' => ['posts.view'],
                'revoke' => ['reports.view'],
            ]],
        ]);
});

it('passes unknown names on, so applying them reports them', function (): void {
    expect(AccessCenter::changes()->deleteRole('ghost')->toArray())->toBe(['roles' => ['delete' => ['ghost']]]);
});

it('refuses a change set prepared against an older snapshot', function (): void {
    $snapshot = AccessCenter::snapshot();
    Role::findByName('writer', 'web')->givePermissionTo('posts.delete');

    expect(fn () => AccessCenter::changes()->basedOn($snapshot->fingerprint)->createRole('auditor')->apply($this->admin))
        ->toThrow(StaleSnapshotException::class, 'Someone else changed roles');
});

it('accepts a change set prepared against the current snapshot and returns the new fingerprint', function (): void {
    $result = AccessCenter::changes()->basedOn(AccessCenter::snapshot()->fingerprint)->createRole('auditor')->apply($this->admin);

    expect($result->fingerprint)->toBe(AccessCenter::snapshot()->fingerprint)
        ->and($result->toArray())->toHaveKeys(['changes', 'created_roles', 'fingerprint', 'actor_lost_access']);
});

it('refuses a change when its feature is off, and allows it when on', function (string $feature, Closure $change): void {
    AccessCenter::features()->enable('permissions.create', 'permissions.update', 'permissions.delete', 'people.direct_permissions')->disable($feature);

    expect(fn () => $change(AccessCenter::changes())->apply($this->admin))->toThrow(FeatureDisabledException::class, "[{$feature}]");

    AccessCenter::features()->enable($feature);

    expect($change(AccessCenter::changes())->apply($this->admin)->isEmpty())->toBeFalse();
})->with('change per feature');

dataset('change per feature', [
    'roles.create' => ['roles.create', fn ($changes) => $changes->createRole('auditor')],
    'roles.update' => ['roles.update', fn ($changes) => $changes->updateRole('writer', name: 'author')],
    'roles.update (label)' => ['roles.update', fn ($changes) => $changes->updateRole('writer', label: 'Writers')],
    'roles.delete' => ['roles.delete', fn ($changes) => $changes->deleteRole('archived')],
    'roles.permissions' => ['roles.permissions', fn ($changes) => $changes->updateRole('writer', permissions: [])],
    'roles.permissions (new role)' => ['roles.permissions', fn ($changes) => $changes->createRole('auditor', ['reports.view'])],
    'roles.appearance' => ['roles.appearance', fn ($changes) => $changes->updateRole('writer', color: '#000000')],
    'roles.appearance (new role)' => ['roles.appearance', fn ($changes) => $changes->createRole('auditor', icon: 'key')],
    'permissions.create' => ['permissions.create', fn ($changes) => $changes->createPermission('posts.archive')],
    'permissions.update' => ['permissions.update', fn ($changes) => $changes->renamePermission('posts.view', 'posts.read')],
    'permissions.delete' => ['permissions.delete', fn ($changes) => $changes->deletePermission('posts.view')],
    'people.assign' => ['people.assign', fn ($changes) => $changes->assignRole(samplePerson('writer@example.com'), 'analyst')],
    'people.add' => ['people.add', fn ($changes) => $changes->assignRole(samplePerson('newcomer@example.com'), 'writer')],
    'people.direct_permissions' => ['people.direct_permissions', fn ($changes) => $changes->givePermission(samplePerson('writer@example.com'), 'reports.view')],
]);
