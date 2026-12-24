<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Workbench\App\Models\User;
use Zarbinco\AccessCenter\Data\RoleDetails;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Snapshot\SnapshotReader;
use Zarbinco\AccessCenter\Tests\Fixtures\PostPermission;

beforeEach(function (): void {
    samplePerson('admin@example.com');
});

it('reads roles with their details, kind, permissions and members', function (): void {
    config(['access-center.roles.protected' => ['support']]);
    $editor = Role::findByName('editor', 'web');
    AccessCenter::roleDetailsStore()->put([$editor->id => new RoleDetails('Editors', 'Run the blog.', '#2563eb', 'pencil-square')]);

    $snapshot = AccessCenter::snapshot();

    expect(array_column($snapshot->roles, 'name'))->toBe(['super-admin', 'support', 'analyst', 'archived', 'editor', 'writer'])
        ->and(array_column($snapshot->roles, 'kind'))->toBe(['super', 'protected', 'custom', 'custom', 'custom', 'custom'])
        ->and($snapshot->roleNamed('editor'))->toBe([
            'id' => $editor->id,
            'name' => 'editor',
            'label' => 'Editors',
            'description' => 'Run the blog.',
            'color' => '#2563eb',
            'icon' => 'pencil-square',
            'kind' => 'custom',
            'permissions' => ['comments.moderate', 'posts.create', 'posts.publish', 'posts.update', 'posts.view'],
            'members' => [samplePerson('editor@example.com')->id],
        ])
        ->and($snapshot->roleNamed('archived')['members'])->toBe([])
        ->and($snapshot->roleNamed('writer')['label'])->toBe('writer');
});

it('reads permissions through the catalog, in the catalog order', function (): void {
    AccessCenter::catalog(PostPermission::class);

    $snapshot = AccessCenter::snapshot();

    expect(array_slice(array_column($snapshot->permissions, 'name'), 0, 4))->toBe(['posts.view', 'posts.publish', 'posts.delete', 'comments.moderate'])
        ->and($snapshot->permissions[1])->toMatchArray([
            'name' => 'posts.publish',
            'label' => 'Publish posts',
            'description' => 'Make a post visible to everyone.',
            'requires' => [['posts.view'], ['posts.update', 'posts.create']],
        ])
        ->and($snapshot->permissions)->toHaveCount(11);
});

it('reads the people who hold a role or a direct permission', function (): void {
    $newcomer = samplePerson('newcomer@example.com');
    $newcomer->givePermissionTo('reports.view');
    $support = samplePerson('support@example.com');

    $snapshot = AccessCenter::snapshot();

    expect(array_column($snapshot->people, 'name'))->toBe(['Ali Support', 'Mina Writer', 'Nora Newcomer', 'Reza Editor', 'Sara Admin'])
        ->and($snapshot->person($newcomer->id))->toBe([
            'id' => $newcomer->id,
            'name' => 'Nora Newcomer',
            'contact' => 'n***@example.com',
            'avatar' => null,
            'url' => null,
            'roles' => [],
            'permissions' => ['reports.view'],
            'online' => false,
        ])
        ->and($snapshot->person($support->id)['roles'])->toBe([
            Role::findByName('support', 'web')->id,
            Role::findByName('analyst', 'web')->id,
        ]);
});

it('reads only the managed guard', function (): void {
    config(['auth.guards.api' => ['driver' => 'session', 'provider' => 'users']]);
    $apiRole = Role::findOrCreate('api-client', 'api');
    Permission::findOrCreate('tokens.create', 'api');
    samplePerson('newcomer@example.com')->assignRole($apiRole);

    $snapshot = AccessCenter::snapshot();

    expect(array_column($snapshot->roles, 'name'))->not->toContain('api-client')
        ->and(array_column($snapshot->permissions, 'name'))->not->toContain('tokens.create')
        ->and(array_column($snapshot->people, 'name'))->not->toContain('Nora Newcomer');

    config(['access-center.guard' => 'api']);
    $api = AccessCenter::snapshot();

    expect($api->guard)->toBe('api')
        ->and(array_column($api->roles, 'name'))->toBe(['api-client'])
        ->and(array_column($api->people, 'name'))->toBe(['Nora Newcomer']);
});

it('skips assignments of other models and of deleted people', function (): void {
    $role = Role::findByName('writer', 'web');
    DB::table('model_has_roles')->insert([
        ['role_id' => $role->id, 'model_type' => 'App\\Models\\Team', 'model_id' => 1],
        ['role_id' => $role->id, 'model_type' => (new User)->getMorphClass(), 'model_id' => 999],
    ]);

    $snapshot = AccessCenter::snapshot();

    expect($snapshot->roleNamed('writer')['members'])->toBe([samplePerson('writer@example.com')->id])
        ->and($snapshot->person(999))->toBeNull()
        ->and($snapshot->people)->toHaveCount(4);
});

it('shows who is online with database sessions', function (): void {
    config(['session.driver' => 'database']);
    $admin = samplePerson('admin@example.com');
    $editor = samplePerson('editor@example.com');
    DB::table('sessions')->insert([
        ['id' => 'a', 'user_id' => $admin->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => now()->subMinute()->getTimestamp()],
        ['id' => 'b', 'user_id' => $editor->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => now()->subHour()->getTimestamp()],
    ]);

    $snapshot = AccessCenter::snapshot();

    expect($snapshot->sessionsSupported)->toBeTrue()
        ->and($snapshot->person($admin->id)['online'])->toBeTrue()
        ->and($snapshot->person($editor->id)['online'])->toBeFalse();

    AccessCenter::features()->disable('sessions.online');

    expect(AccessCenter::snapshot()->person($admin->id)['online'])->toBeFalse();
});

it('reports no online people without database sessions', function (): void {
    expect(AccessCenter::snapshot()->sessionsSupported)->toBeFalse();
});

it('changes the fingerprint when anything the page shows changes', function (string $change): void {
    $before = AccessCenter::snapshot()->fingerprint;

    match ($change) {
        'role permissions' => Role::findByName('writer', 'web')->givePermissionTo('posts.delete'),
        'role name' => Role::findByName('writer', 'web')->update(['name' => 'author']),
        'new role' => Role::findOrCreate('auditor', 'web'),
        'new permission' => Permission::findOrCreate('posts.archive', 'web'),
        'membership' => samplePerson('newcomer@example.com')->assignRole('writer'),
        'direct permission' => samplePerson('newcomer@example.com')->givePermissionTo('posts.view'),
        'role details' => AccessCenter::roleDetailsStore()->put([Role::findByName('writer', 'web')->id => new RoleDetails(color: '#000000')]),
    };

    expect(AccessCenter::snapshot()->fingerprint)->not->toBe($before);
})->with(['role permissions', 'role name', 'new role', 'new permission', 'membership', 'direct permission', 'role details']);

it('keeps the fingerprint while nothing changes', function (): void {
    $snapshot = AccessCenter::snapshot();

    expect(AccessCenter::snapshot()->fingerprint)->toBe($snapshot->fingerprint)
        ->and(app(SnapshotReader::class)->fingerprint())->toBe($snapshot->fingerprint)
        ->and($snapshot->fingerprint)->toMatch('/^[0-9a-f]{64}$/');
});

it('checks the view ability when a viewer is given', function (): void {
    expect(AccessCenter::snapshot(samplePerson('admin@example.com'))->roles)->not->toBeEmpty()
        ->and(fn () => AccessCenter::snapshot(samplePerson('editor@example.com')))->toThrow(AuthorizationException::class);
});

it('turns into an array', function (): void {
    $array = AccessCenter::snapshot()->toArray();

    expect(array_keys($array))->toBe(['guard', 'roles', 'permissions', 'people', 'sessions_supported', 'fingerprint'])
        ->and(json_encode($array, JSON_THROW_ON_ERROR))->toBeString();
});
