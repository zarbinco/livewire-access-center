<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Workbench\App\Models\User;
use Zarbinco\AccessCenter\Livewire\Page;

beforeEach(function (): void {
    config(['session.driver' => 'database']);
    $this->admin = samplePerson('admin@example.com');
    $this->editor = samplePerson('editor@example.com');
});

function pageSession(string $id, int|string $user): void
{
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
}

it('signs a person out everywhere from their panel and says so', function (): void {
    pageSession('phone', $this->editor->id);
    pageSession('laptop', $this->editor->id);

    $page = Livewire::actingAs($this->admin)
        ->test(Page::class)
        ->call('signOutEverywhere', $this->editor->id);

    expect(data_get($page->effects, 'returns.0'))->toBe(['ok' => true, 'error' => null])
        ->and(DB::table('sessions')->where('user_id', $this->editor->id)->count())->toBe(0)
        ->and($page->effects)->not->toHaveKey('html');

    $page->assertDispatched('access-center-notify', type: 'success', message: 'Reza Editor was signed out of 2 sessions.');
});

it('says so when a person had no sessions', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Page::class)
        ->call('signOutEverywhere', $this->editor->id)
        ->assertDispatched('access-center-notify', message: 'Reza Editor had no open sessions.');
});

it('refuses people who may only view', function (): void {
    Gate::define('access-center.view', fn (User $user): bool => $user->hasRole(['super-admin', 'support']));
    pageSession('phone', $this->editor->id);

    $page = Livewire::actingAs(samplePerson('support@example.com'))
        ->test(Page::class)
        ->call('signOutEverywhere', $this->editor->id);

    expect(data_get($page->effects, 'returns.0'))->toBe(['ok' => false, 'error' => 'You are not allowed to make one of these changes.'])
        ->and(DB::table('sessions')->count())->toBe(1);

    $page->assertNotDispatched('access-center-notify');
});

it('refuses when the feature is off or sessions are not in the database', function (string $setting): void {
    config([$setting => $setting === 'session.driver' ? 'file' : false]);

    $page = Livewire::actingAs($this->admin)
        ->test(Page::class)
        ->call('signOutEverywhere', $this->editor->id);

    expect(data_get($page->effects, 'returns.0'))->toBe(['ok' => false, 'error' => 'One of these changes is turned off in this app.']);
})->with(['access-center.features.sessions.sign_out', 'session.driver']);

it('refuses unknown people', function (): void {
    $page = Livewire::actingAs($this->admin)
        ->test(Page::class)
        ->call('signOutEverywhere', 999);

    expect(data_get($page->effects, 'returns.0'))->toBe(['ok' => false, 'error' => 'This person cannot be found.']);
});

it('uses the gate for signing out with the person', function (): void {
    Gate::define('access-center.sessions.sign_out', fn (User $user, User $person): bool => ! $person->hasRole('editor'));
    config(['access-center.abilities.sessions.sign_out' => 'access-center.sessions.sign_out']);

    $page = Livewire::actingAs($this->admin)
        ->test(Page::class)
        ->call('signOutEverywhere', $this->editor->id);

    expect(data_get($page->effects, 'returns.0.ok'))->toBeFalse();
});
