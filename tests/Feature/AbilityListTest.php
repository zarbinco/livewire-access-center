<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Workbench\App\Models\User;
use Zarbinco\AccessCenter\AccessCenter as AccessCenterService;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Livewire\Page;
use Zarbinco\AccessCenter\Support\DefaultGates;

it('lets in anyone with one of the listed permissions, and members of a super role', function (): void {
    config(['access-center.abilities' => ['view' => ['users.view', 'posts.publish'], 'manage' => ['users.manage']]]);

    expect(AccessCenter::ability('view'))->toBe('access-center.any.view')
        ->and(AccessCenter::ability())->toBe('access-center.any.manage')
        ->and(AccessCenter::ability('roles.create'))->toBe('access-center.any.manage')
        ->and(AccessCenter::abilityList('view'))->toBe(['users.view', 'posts.publish'])
        ->and(AccessCenter::abilityList('roles.create'))->toBeNull();

    $view = AccessCenter::ability('view');
    $manage = AccessCenter::ability('manage');
    $allows = fn (string $email, string $ability): bool => Gate::forUser(samplePerson($email))->allows($ability);

    expect($allows('support@example.com', $view))->toBeTrue()
        ->and($allows('editor@example.com', $view))->toBeTrue()
        ->and($allows('admin@example.com', $view))->toBeTrue()
        ->and($allows('writer@example.com', $view))->toBeFalse()
        ->and($allows('newcomer@example.com', $view))->toBeFalse()
        ->and($allows('admin@example.com', $manage))->toBeTrue()
        ->and($allows('support@example.com', $manage))->toBeFalse();

    Livewire::actingAs(samplePerson('support@example.com'))->test(Page::class)->assertSeeText('Read only');
    Livewire::actingAs(samplePerson('writer@example.com'))->test(Page::class)->assertForbidden();
});

it('hands the subject to gates in the list', function (): void {
    Gate::define('assign-analysts', fn (User $user, User $person, Role $role): bool => $role->name === 'analyst');
    config(['access-center.abilities' => ['people.assign' => ['users.manage', 'assign-analysts']]]);
    $editor = samplePerson('editor@example.com');
    $writer = samplePerson('writer@example.com');

    expect(Gate::forUser($editor)->allows(AccessCenter::ability('people.assign'), [$writer, Role::findByName('analyst', 'web')]))->toBeTrue()
        ->and(Gate::forUser($editor)->allows(AccessCenter::ability('people.assign'), [$writer, Role::findByName('support', 'web')]))->toBeFalse();

    AccessCenter::changes()->assignRole($writer, 'analyst')->apply($editor);

    expect($writer->fresh()->hasRole('analyst'))->toBeTrue()
        ->and(fn () => AccessCenter::changes()->assignRole($writer, 'support')->apply($editor))->toThrow(AuthorizationException::class);
});

it('reads the list when it is checked', function (): void {
    config(['access-center.abilities.view' => ['users.view']]);
    $view = AccessCenter::ability('view');
    $editor = samplePerson('editor@example.com');

    expect(Gate::forUser($editor)->allows($view))->toBeFalse();

    config(['access-center.abilities.view' => ['posts.view']]);

    expect(Gate::forUser($editor)->allows($view))->toBeTrue();

    config(['access-center.abilities.view' => 'access-center.view']);

    expect(Gate::forUser(samplePerson('admin@example.com'))->allows($view))->toBeFalse();
});

it('ignores lists that are empty or hold something other than names', function (mixed $list): void {
    config(['access-center.abilities' => ['view' => $list, 'manage' => $list]]);

    expect(AccessCenter::ability('view'))->toBe('access-center.view')
        ->and(AccessCenter::ability())->toBe('access-center.manage')
        ->and(AccessCenter::abilityList('view'))->toBeNull();
})->with([
    'empty' => [[]],
    'an empty name' => [['users.view', '']],
    'a number' => [[5]],
    'keyed' => [['a' => 'users.view']],
]);

it('defines the gates for lists when the app boots', function (): void {
    config(['access-center.abilities' => ['view' => ['users.view'], 'roles' => ['delete' => ['posts.delete']], 'people.assign' => ['users.manage']]]);

    (new DefaultGates)->define(app(Illuminate\Contracts\Auth\Access\Gate::class), app(AccessCenterService::class), config());

    expect(Gate::has(['access-center.any.view', 'access-center.any.roles.delete', 'access-center.any.people.assign']))->toBeTrue();
});

it('explains lists in the doctor', function (): void {
    samplePerson('admin@example.com');
    config(['access-center.abilities' => ['view' => ['users.view', 'reports.view'], 'manage' => ['users.manage', 'nope']]]);

    $this->artisan('access-center:doctor')
        ->expectsOutputToContain('any of users.view, reports.view')
        ->expectsOutputToContain('No gate or permission is named nope.');
});
