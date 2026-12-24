<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Workbench\App\Models\User;
use Zarbinco\AccessCenter\Livewire\Page;

it('finds people to add, with masked contact details and without drawing the page again', function (): void {
    $page = Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->call('searchPeople', 'nora');

    $newcomer = User::query()->where('email', 'newcomer@example.com')->firstOrFail();

    expect(data_get($page->effects, 'returns.0'))->toBe([
        ['id' => $newcomer->id, 'name' => 'Nora Newcomer', 'contact' => 'n***@example.com', 'avatar' => null, 'url' => null],
    ])->and($page->effects)->not->toHaveKey('html');
});

it('finds a masked contact only by the whole of it', function (): void {
    $page = Livewire::actingAs(samplePerson('admin@example.com'))->test(Page::class);

    expect(data_get($page->call('searchPeople', 'newcomer@')->effects, 'returns.0'))->toBe([])
        ->and(data_get($page->call('searchPeople', 'newcomer@example.com')->effects, 'returns.0.0.name'))->toBe('Nora Newcomer');
});

it('finds nobody for short terms', function (): void {
    $page = Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->call('searchPeople', ' n ');

    expect(data_get($page->effects, 'returns.0'))->toBe([]);
});

it('finds nobody when adding people is turned off', function (): void {
    config(['access-center.features.people.add' => false]);

    $page = Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->call('searchPeople', 'nora');

    expect(data_get($page->effects, 'returns.0'))->toBe([]);
});

it('finds nobody for people who may only view', function (): void {
    Gate::define('access-center.view', fn (User $user): bool => $user->hasRole(['super-admin', 'support']));

    $page = Livewire::actingAs(samplePerson('support@example.com'))
        ->test(Page::class)
        ->call('searchPeople', 'nora');

    expect(data_get($page->effects, 'returns.0'))->toBe([]);
});

it('adds someone new to a role through the page', function (): void {
    $admin = samplePerson('admin@example.com');
    $newcomer = User::query()->where('email', 'newcomer@example.com')->firstOrFail();

    Livewire::actingAs($admin)
        ->test(Page::class)
        ->call('apply', ['people' => [['id' => $newcomer->id, 'add' => [Role::findByName('writer', 'web')->id]]]]);

    expect($newcomer->fresh()->hasRole('writer'))->toBeTrue();
});
