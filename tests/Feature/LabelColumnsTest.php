<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Zarbinco\AccessCenter\Data\RoleDetails;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Roles\DatabaseRoleDetailsStore;
use Zarbinco\AccessCenter\Roles\LabelColumnRoleDetailsStore;

beforeEach(function (): void {
    samplePerson('admin@example.com');
});

it('keeps role labels in the package unless a column is named', function (): void {
    expect(AccessCenter::labelColumn('roles'))->toBeNull()
        ->and(AccessCenter::labelColumn('permissions'))->toBeNull()
        ->and(AccessCenter::roleDetailsStore())->toBeInstanceOf(DatabaseRoleDetailsStore::class);
});

it('reads role labels from the column and saves them there', function (): void {
    config(['access-center.label_columns.roles' => 'title']);
    $editor = Role::findByName('editor', 'web');
    $writer = Role::findByName('writer', 'web');
    DB::table('roles')->where('id', $editor->id)->update(['title' => 'Chief editors']);

    $store = AccessCenter::roleDetailsStore();

    expect($store)->toBeInstanceOf(LabelColumnRoleDetailsStore::class)
        ->and($store->get([$editor->id, $writer->id]))->toEqual([$editor->id => new RoleDetails('Chief editors')]);

    $store->put([$writer->id => new RoleDetails('Writers', 'Draft posts.', '#059669', 'pencil')]);

    expect(DB::table('roles')->where('id', $writer->id)->value('title'))->toBe('Writers')
        ->and(DB::table('access_center_roles')->where('role_id', $writer->id)->first())
        ->toMatchObject(['label' => null, 'description' => 'Draft posts.', 'color' => '#059669', 'icon' => 'pencil'])
        ->and($store->get([$writer->id]))->toEqual([$writer->id => new RoleDetails('Writers', 'Draft posts.', '#059669', 'pencil')]);

    $store->put([$writer->id => new RoleDetails]);

    expect(DB::table('roles')->where('id', $writer->id)->value('title'))->toBeNull()
        ->and($store->get([$writer->id]))->toBe([])
        ->and($store->get([]))->toBe([]);
});

it('still shows a label saved in the package while the column is empty', function (): void {
    $editor = Role::findByName('editor', 'web');
    AccessCenter::roleDetailsStore()->put([$editor->id => new RoleDetails('Editors', color: '#2563eb')]);

    config(['access-center.label_columns.roles' => 'title']);

    expect(AccessCenter::roleDetailsStore()->get([$editor->id]))->toEqual([$editor->id => new RoleDetails('Editors', color: '#2563eb')]);

    DB::table('roles')->where('id', $editor->id)->update(['title' => 'Newsroom']);

    expect(AccessCenter::roleDetailsStore()->get([$editor->id]))->toEqual([$editor->id => new RoleDetails('Newsroom', color: '#2563eb')]);
});

it('saves labels from changes in the column, and shows them in the snapshot', function (): void {
    config(['access-center.label_columns.roles' => 'title']);
    $admin = samplePerson('admin@example.com');

    $result = AccessCenter::changes()
        ->createRole('auditor', label: 'Auditors', color: '#475569')
        ->updateRole('editor', label: 'Newsroom')
        ->apply($admin);

    $auditor = Role::findByName('auditor', 'web');

    expect($result->changes)->not->toBeEmpty()
        ->and(DB::table('roles')->where('id', $auditor->id)->value('title'))->toBe('Auditors')
        ->and(DB::table('roles')->where('name', 'editor')->value('title'))->toBe('Newsroom')
        ->and(AccessCenter::snapshot()->roleNamed('auditor'))->toMatchArray(['label' => 'Auditors', 'color' => '#475569'])
        ->and(AccessCenter::snapshot()->roleNamed('editor')['label'])->toBe('Newsroom');

    AccessCenter::changes()->updateRole('editor', label: '')->apply($admin);

    expect(DB::table('roles')->where('name', 'editor')->value('title'))->toBeNull()
        ->and(AccessCenter::snapshot()->roleNamed('editor')['label'])->toBe('editor');
});

it('takes permission labels from the column before the catalog', function (): void {
    config([
        'access-center.label_columns.permissions' => 'title',
        'access-center.permissions' => ['posts.view' => 'See posts', 'posts.publish' => 'Publish posts'],
    ]);
    DB::table('permissions')->where('name', 'posts.publish')->update(['title' => 'Put posts live']);
    DB::table('permissions')->where('name', 'posts.delete')->update(['title' => '  ']);

    $labels = array_column(AccessCenter::snapshot()->permissions, 'label', 'name');

    expect($labels['posts.publish'])->toBe('Put posts live')
        ->and($labels['posts.delete'])->toBe('posts.delete');

    config(['access-center.catalog' => 'config']);
    $labels = array_column(AccessCenter::snapshot()->permissions, 'label', 'name');

    expect($labels['posts.publish'])->toBe('Put posts live')
        ->and($labels['posts.view'])->toBe('See posts');

    expect(Permission::findByName('posts.publish', 'web')->title)->toBe('Put posts live');
});

it('checks the label columns in the doctor', function (): void {
    config(['access-center.label_columns' => ['roles' => 'title', 'permissions' => 'display_name']]);

    $this->artisan('access-center:doctor')
        ->expectsOutputToContain('roles.title')
        ->expectsOutputToContain('The permissions table has no column display_name.')
        ->assertFailed();
});
