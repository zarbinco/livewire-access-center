<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Zarbinco\AccessCenter\Data\AppliedChange;
use Zarbinco\AccessCenter\Data\RoleDetails;
use Zarbinco\AccessCenter\Events\AccessChanged;
use Zarbinco\AccessCenter\Facades\AccessCenter;

beforeEach(function (): void {
    $this->admin = samplePerson('admin@example.com');
});

function role(string $name): Role
{
    return Role::findByName($name, 'web');
}

it('creates a role with permissions and details', function (): void {
    $result = AccessCenter::changes()
        ->createRole('auditor', ['reports.view', 'reports.export'], label: 'Auditors', description: 'Read the books.', color: '#0F766E', icon: 'chart-bar')
        ->apply($this->admin);

    $auditor = role('auditor');

    expect($result->createdRoles)->toBe(['new-1' => $auditor->id])
        ->and($result->changes)->toEqual([
            new AppliedChange('role.created', 'role', $auditor->id, 'auditor', [
                'permissions' => ['reports.export', 'reports.view'],
                'label' => 'Auditors',
                'description' => 'Read the books.',
                'color' => '#0f766e',
                'icon' => 'chart-bar',
            ]),
        ])
        ->and(AccessCenter::snapshot()->roleNamed('auditor'))->toMatchArray([
            'label' => 'Auditors',
            'color' => '#0f766e',
            'icon' => 'chart-bar',
            'permissions' => ['reports.export', 'reports.view'],
        ]);
});

it('renames a role and changes its details', function (): void {
    $writer = role('writer');

    $result = AccessCenter::changes()
        ->updateRole($writer, name: 'author', label: 'Authors', color: '#dc2626')
        ->apply($this->admin);

    expect($writer->fresh()?->name)->toBe('author')
        ->and(array_map(fn (AppliedChange $change): array => [$change->action, $change->details], $result->changes))->toBe([
            ['role.renamed', ['from' => 'writer', 'to' => 'author']],
            ['role.updated', ['label' => [null, 'Authors'], 'color' => [null, '#dc2626']]],
        ]);
});

it('clears a detail with an empty value', function (): void {
    $writer = role('writer');
    AccessCenter::roleDetailsStore()->put([$writer->id => new RoleDetails('Writers', null, '#2563eb', 'pencil-square')]);

    AccessCenter::apply(['roles' => ['update' => [['id' => $writer->id, 'color' => null, 'icon' => '']]]], $this->admin);

    expect(AccessCenter::roleDetailsStore()->get([$writer->id])[$writer->id]->toArray())->toBe([
        'label' => 'Writers',
        'description' => null,
        'color' => null,
        'icon' => null,
    ]);
});

it('swaps two role names in one change set', function (): void {
    $writer = role('writer');
    $editor = role('editor');

    AccessCenter::changes()
        ->updateRole($writer, name: 'editor')
        ->updateRole($editor, name: 'writer')
        ->apply($this->admin);

    expect($writer->fresh()?->name)->toBe('editor')
        ->and($editor->fresh()?->name)->toBe('writer');
});

it('changes the permissions of a role', function (): void {
    $writer = role('writer');

    $result = AccessCenter::changes()
        ->updateRole($writer, permissions: ['posts.view', 'posts.update', 'posts.delete'])
        ->apply($this->admin);

    expect(AccessCenter::snapshot()->roleNamed('writer')['permissions'])->toBe(['posts.delete', 'posts.update', 'posts.view'])
        ->and($result->changes[0]->action)->toBe('role.permissions_changed')
        ->and($result->changes[0]->details)->toBe(['added' => ['posts.delete'], 'removed' => ['posts.create']])
        ->and(samplePerson('writer@example.com')->fresh()?->can('posts.delete'))->toBeTrue();
});

it('deletes a role with its details and memberships', function (): void {
    $writer = role('writer');
    $member = samplePerson('writer@example.com');
    AccessCenter::roleDetailsStore()->put([$writer->id => new RoleDetails(color: '#2563eb')]);

    $result = AccessCenter::changes()->deleteRole($writer)->apply($this->admin);

    expect(Role::query()->where('name', 'writer')->exists())->toBeFalse()
        ->and(AccessCenter::roleDetailsStore()->get([$writer->id]))->toBe([])
        ->and($member->fresh()?->roles)->toHaveCount(0)
        ->and($result->changes[0]->toArray())->toBe([
            'action' => 'role.deleted',
            'subject' => 'role',
            'id' => $writer->id,
            'name' => 'writer',
            'details' => ['permissions' => ['posts.create', 'posts.update', 'posts.view'], 'members' => [(string) $member->id]],
        ]);
});

it('saves nothing when one part of the change set is wrong', function (): void {
    expect(fn () => AccessCenter::changes()
        ->createRole('auditor', ['reports.view'])
        ->updateRole(role('writer'), permissions: ['posts.view', 'posts.fly'])
        ->apply($this->admin))->toThrow(ValidationException::class, 'There is no permission named “posts.fly”.');

    expect(Role::query()->where('name', 'auditor')->exists())->toBeFalse();
});

it('refuses names that are taken', function (array $changes): void {
    expect(fn () => AccessCenter::apply($changes, $this->admin))->toThrow(ValidationException::class, 'There is already a role named');
})->with([
    'new role' => [['roles' => ['create' => [['name' => 'writer']]]]],
    'rename' => [['roles' => ['update' => [['id' => 3, 'name' => 'editor']]]]],
    'two new roles' => [['roles' => ['create' => [['name' => 'auditor'], ['name' => 'auditor']]]]],
]);

it('refuses malformed change sets', function (array $changes, string $field): void {
    try {
        AccessCenter::apply($changes, $this->admin);
        $this->fail('The change set was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
})->with([
    'unknown section' => [['users' => []], 'users'],
    'unknown key' => [['roles' => ['create' => [['name' => 'auditor', 'level' => 3]]]], 'roles.create.0'],
    'missing name' => [['roles' => ['create' => [['label' => 'Auditors']]]], 'roles.create.0.name'],
    'blank name' => [['roles' => ['create' => [['name' => '   ']]]], 'roles.create.0.name'],
    'long name' => [['roles' => ['create' => [['name' => str_repeat('a', 256)]]]], 'roles.create.0.name'],
    'bad colour' => [['roles' => ['create' => [['name' => 'auditor', 'color' => 'red']]]], 'roles.create.0.color'],
    'unknown icon' => [['roles' => ['create' => [['name' => 'auditor', 'icon' => 'dragon']]]], 'roles.create.0.icon'],
    'unknown role' => [['roles' => ['update' => [['id' => 999, 'name' => 'ghost']]]], 'roles.update.0.id'],
    'unknown role to delete' => [['roles' => ['delete' => [999]]], 'roles.delete.0'],
    'array id' => [['roles' => ['delete' => [[1]]]], 'roles.delete.0'],
    'repeated id' => [['roles' => ['delete' => [3, 3]]], 'roles.delete.0'],
    'short fingerprint' => [['fingerprint' => 'abc'], 'fingerprint'],
    'too many' => [['roles' => ['delete' => range(1, 201)]], 'roles.delete'],
]);

it('trims names', function (): void {
    AccessCenter::apply(['roles' => ['create' => [['name' => '  auditor  ', 'label' => ' Auditors ']]]], $this->admin);

    expect(AccessCenter::snapshot()->roleNamed('auditor')['label'])->toBe('Auditors');
});

it('does nothing and fires no event when nothing changes', function (): void {
    Event::fake([AccessChanged::class]);
    $writer = role('writer');

    $result = AccessCenter::changes()
        ->updateRole($writer, name: 'writer', permissions: ['posts.view', 'posts.create', 'posts.update'])
        ->apply($this->admin);

    expect($result->isEmpty())->toBeTrue()
        ->and($result->fingerprint)->toBe(AccessCenter::snapshot()->fingerprint);
    Event::assertNotDispatched(AccessChanged::class);
});

it('fires one event with everything that changed', function (): void {
    Event::fake([AccessChanged::class]);

    $result = AccessCenter::changes()
        ->createRole('auditor', ['reports.view'])
        ->assignRole(samplePerson('newcomer@example.com'), 'auditor')
        ->apply($this->admin);

    Event::assertDispatchedTimes(AccessChanged::class, 1);
    Event::assertDispatched(AccessChanged::class, fn (AccessChanged $event): bool => $event->actor->is($this->admin)
        && $event->guard === 'web'
        && $event->changes === $result->changes
        && array_column(array_map(fn (AppliedChange $change): array => $change->toArray(), $event->changes), 'action') === ['role.created', 'person.roles_changed']);
});

it('changes several roles that share permissions in one change set', function (): void {
    AccessCenter::apply([
        'roles' => [
            'create' => [['key' => 'new-1', 'name' => 'reviewer', 'permissions' => ['posts.view', 'posts.update']]],
            'update' => [
                ['id' => role('editor')->id, 'permissions' => ['posts.view', 'posts.update', 'posts.delete']],
                ['id' => role('writer')->id, 'permissions' => ['posts.view', 'posts.update']],
            ],
        ],
    ], $this->admin);

    expect(role('editor')->permissions->pluck('name')->sort()->values()->all())->toBe(['posts.delete', 'posts.update', 'posts.view'])
        ->and(role('writer')->permissions->pluck('name')->sort()->values()->all())->toBe(['posts.update', 'posts.view'])
        ->and(role('reviewer')->permissions->pluck('name')->sort()->values()->all())->toBe(['posts.update', 'posts.view']);
});

it('refuses a permission listed twice for one role', function (): void {
    expect(fn () => AccessCenter::apply([
        'roles' => ['update' => [['id' => role('writer')->id, 'permissions' => ['posts.view', 'posts.view']]]],
    ], $this->admin))->toThrow(ValidationException::class, 'Each entry may be listed only once.');
});
