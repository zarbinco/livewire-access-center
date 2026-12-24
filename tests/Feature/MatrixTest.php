<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Workbench\App\Models\User;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Livewire\Page;

it('hands the snapshot and its settings to the page script', function (): void {
    $admin = samplePerson('admin@example.com');
    $html = Livewire::actingAs($admin)->test(Page::class)->html();
    $client = clientConfig($html);

    expect($client['snapshot'])->toBe([...AccessCenter::snapshot()->toArray(), 'actor' => $admin->getKey()])
        ->and($client['locale'])->toBe('en')
        ->and($client['rtl'])->toBeFalse()
        ->and($client['readOnly'])->toBeFalse()
        ->and($client['features'])->toBe(AccessCenter::features()->all())
        ->and($client['copy']['people'])->toBe(['one' => ':count person', 'other' => ':count people'])
        ->and($client['colors'])->toBe(config('access-center.roles.colors'))
        ->and($client['iconChoices'])->toBe(AccessCenter::icons()->roleChoices())
        ->and($client['groups'])->toBe([])
        ->and($client['reserved'])->toBe(['super-admin']);

    config(['access-center.groups' => ['posts' => 'Blog posts']]);

    expect(clientConfig(Livewire::actingAs($admin)->test(Page::class)->html())['groups'])->toBe([['key' => 'posts', 'label' => 'Blog posts']]);
});

it('sends the icons people can pick and the icons roles use', function (): void {
    $admin = samplePerson('admin@example.com');
    AccessCenter::changes()->updateRole(Role::findByName('editor', 'web'), icon: 'truck')->apply($admin);
    config(['access-center.roles.icons' => ['key', 'star']]);

    $client = clientConfig(Livewire::actingAs($admin)->test(Page::class)->html());

    expect(array_keys($client['icons']))->toEqualCanonicalizing(['key', 'star', 'truck'])
        ->and($client['icons']['truck'])->toStartWith('<svg')
        ->and($client['iconChoices'])->toBe(['key', 'star']);
});

it('tells the script which actions the viewer may take', function (): void {
    Gate::define('access-center.roles.delete', fn (User $user): bool => false);
    Gate::define('access-center.people.assign', fn (User $user, User $person, Role $role): bool => true);
    config([
        'access-center.abilities.roles.delete' => 'access-center.roles.delete',
        'access-center.abilities.people.assign' => 'access-center.people.assign',
    ]);
    AccessCenter::features()->enable('permissions.create');

    $can = clientConfig(Livewire::actingAs(samplePerson('admin@example.com'))->test(Page::class)->html())['can'];

    expect($can['roles.create'])->toBeTrue()
        ->and($can['roles.delete'])->toBeFalse()
        // A gate that needs its subject is decided when the change is applied.
        ->and($can['people.assign'])->toBeTrue()
        ->and($can['permissions.create'])->toBeTrue()
        ->and($can)->not->toHaveKeys(['views.matrix', 'findings', 'command_palette', 'sessions.online']);
});

it('allows no actions on a read-only page', function (): void {
    Gate::define('access-center.view', fn (User $user): bool => $user->hasRole(['super-admin', 'support']));

    $client = clientConfig(Livewire::actingAs(samplePerson('support@example.com'))->test(Page::class)->html());

    expect($client['readOnly'])->toBeTrue()->and($client['can'])->toBe([]);
});

it('keeps text from the database from closing the settings script', function (): void {
    $admin = samplePerson('admin@example.com');
    AccessCenter::changes()->updateRole(Role::findByName('editor', 'web'), label: '</script><script>alert(1)</script>')->apply($admin);

    $html = Livewire::actingAs($admin)->test(Page::class)->html();

    expect($html)->not->toContain('<script>alert(1)')
        ->and(collect(clientConfig($html)['snapshot']['roles'])->firstWhere('name', 'editor')['label'])
        ->toBe('</script><script>alert(1)</script>');
});

it('sends the texts of the page language', function (): void {
    app()->setLocale('fa');

    $client = clientConfig(Livewire::actingAs(samplePerson('admin@example.com'))->test(Page::class)->html());

    expect($client['locale'])->toBe('fa')
        ->and($client['rtl'])->toBeTrue()
        ->and($client['copy']['matrix']['cell']['on'])->toBe('دارد');
});

it('draws the matrix in the matrix view only', function (): void {
    $admin = samplePerson('admin@example.com');

    Livewire::actingAs($admin)
        ->test(Page::class)
        ->set('view', 'matrix')
        ->assertSeeHtml('class="ac-matrix"')
        ->assertSeeHtml('aria-label="Which role has which permission"')
        ->set('view', 'people')
        ->assertDontSeeHtml('class="ac-matrix"');
});

it('offers staged changes and a new role dialog only to people who manage', function (): void {
    Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->assertSeeHtml('class="ac-changes"')
        ->assertSeeHtml('x-ref="newRoleDialog"')
        ->assertSeeHtml('id="ac-role-sheet"');

    Gate::define('access-center.view', fn (User $user): bool => $user->hasRole(['super-admin', 'support']));

    Livewire::actingAs(samplePerson('support@example.com'))
        ->test(Page::class)
        ->assertDontSeeHtml('class="ac-changes"')
        ->assertDontSeeHtml('x-ref="newRoleDialog"')
        ->assertSeeHtml('id="ac-role-sheet"');
});

it('keeps the drawn parts away from Livewire updates', function (): void {
    Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->set('view', 'matrix')
        ->assertSeeHtml('<div class="ac-matrix-wrap" wire:ignore>')
        ->assertSeeHtml('<div class="ac-overlays" wire:ignore>');
});

it('draws the people list in the people view only', function (): void {
    Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->set('view', 'people')
        ->assertSeeHtml('<div class="ac-people-wrap" wire:ignore>')
        ->assertSeeHtml('placeholder="Search people"')
        ->assertDontSeeHtml('access-center::messages')
        ->set('view', 'matrix')
        ->assertDontSeeHtml('class="ac-people-wrap"');
});

it('has a person panel for everyone who may view', function (): void {
    Gate::define('access-center.view', fn (User $user): bool => $user->hasRole(['super-admin', 'support']));

    Livewire::actingAs(samplePerson('support@example.com'))
        ->test(Page::class)
        ->assertSeeHtml('id="ac-person-sheet"')
        ->assertSeeHtml('Remove all access');
});

it('draws the map in the map view only', function (): void {
    Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->set('view', 'map')
        ->assertSeeHtml('<div class="ac-map-wrap" wire:ignore')
        ->assertSeeHtml('x-ref="mapLines"')
        ->assertDontSeeHtml('access-center::messages')
        ->set('view', 'people')
        ->assertDontSeeHtml('class="ac-map-wrap"');
});

it('offers the Ctrl K search when it is turned on', function (): void {
    $html = Livewire::actingAs(samplePerson('admin@example.com'))->test(Page::class)->html();

    expect($html)->toContain('x-ref="paletteDialog"')
        ->and($html)->toContain('class="ac-button ac-palette-button"')
        ->and(clientConfig($html)['views'])->toBe([
            ['key' => 'map', 'label' => 'Map'],
            ['key' => 'matrix', 'label' => 'Matrix'],
            ['key' => 'people', 'label' => 'People'],
        ]);

    config(['access-center.features.command_palette' => false, 'access-center.features.views.map' => false]);

    $html = Livewire::actingAs(samplePerson('admin@example.com'))->test(Page::class)->html();

    expect($html)->not->toContain('x-ref="paletteDialog"')
        ->and($html)->not->toContain('ac-palette-button')
        ->and(array_column(clientConfig($html)['views'], 'key'))->toBe(['matrix', 'people']);
});
