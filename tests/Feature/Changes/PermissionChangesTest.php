<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Zarbinco\AccessCenter\Exceptions\FeatureDisabledException;
use Zarbinco\AccessCenter\Facades\AccessCenter;

beforeEach(function (): void {
    $this->admin = samplePerson('admin@example.com');
});

it('leaves permissions alone unless the app turns their editing on', function (Closure $change, string $feature): void {
    expect(fn () => $change(AccessCenter::changes())->apply($this->admin))
        ->toThrow(FeatureDisabledException::class, "[{$feature}]");
})->with([
    'create' => [fn ($changes) => $changes->createPermission('posts.archive'), 'permissions.create'],
    'rename' => [fn ($changes) => $changes->renamePermission(1, 'posts.read'), 'permissions.update'],
    'delete' => [fn ($changes) => $changes->deletePermission(1), 'permissions.delete'],
]);

describe('with permission editing on', function (): void {
    beforeEach(function (): void {
        AccessCenter::features()->enable('permissions.create', 'permissions.update', 'permissions.delete');
    });

    it('creates a permission and gives it to a role in the same change set', function (): void {
        $result = AccessCenter::changes()
            ->createPermission('posts.archive')
            ->updateRole(Role::findByName('editor', 'web'), permissions: [...Role::findByName('editor', 'web')->permissions->pluck('name')->all(), 'posts.archive'])
            ->apply($this->admin);

        expect(Permission::query()->where('name', 'posts.archive')->value('guard_name'))->toBe('web')
            ->and(array_column(array_map(fn ($change) => $change->toArray(), $result->changes), 'action'))->toBe(['permission.created', 'role.permissions_changed'])
            ->and(samplePerson('editor@example.com')->fresh()?->can('posts.archive'))->toBeTrue();
    });

    it('renames a permission, and roles keep it', function (): void {
        $view = Permission::findByName('posts.view', 'web');

        $result = AccessCenter::changes()->renamePermission($view, 'posts.read')->apply($this->admin);

        expect($view->fresh()?->name)->toBe('posts.read')
            ->and($result->changes[0]->details)->toBe(['from' => 'posts.view', 'to' => 'posts.read'])
            ->and(AccessCenter::snapshot()->roleNamed('writer')['permissions'])->toContain('posts.read');
    });

    it('swaps two permission names', function (): void {
        $view = Permission::findByName('posts.view', 'web');
        $create = Permission::findByName('posts.create', 'web');

        AccessCenter::changes()->renamePermission($view, 'posts.create')->renamePermission($create, 'posts.view')->apply($this->admin);

        expect($view->fresh()?->name)->toBe('posts.create')
            ->and($create->fresh()?->name)->toBe('posts.view');
    });

    it('deletes a permission from every role and person', function (): void {
        $support = samplePerson('support@example.com');
        $support->givePermissionTo('reports.export');
        $export = Permission::findByName('reports.export', 'web');

        AccessCenter::changes()->deletePermission($export)->apply($this->admin);

        expect(Permission::query()->whereKey($export->id)->exists())->toBeFalse()
            ->and(AccessCenter::snapshot()->roleNamed('analyst')['permissions'])->toBe(['reports.view'])
            ->and(AccessCenter::snapshot()->person($support->id)['permissions'])->toBe([]);
    });

    it('refuses a permission name that is taken', function (): void {
        expect(fn () => AccessCenter::changes()->createPermission('posts.view')->apply($this->admin))
            ->toThrow(ValidationException::class, 'There is already a permission named “posts.view”.');
    });

    it('refuses permissions of another guard', function (): void {
        $api = Permission::findOrCreate('tokens.create', 'api');

        expect(fn () => AccessCenter::changes()->deletePermission($api)->apply($this->admin))
            ->toThrow(ValidationException::class, 'This permission does not exist.');
    });
});
