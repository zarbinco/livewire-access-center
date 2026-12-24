<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Workbench\App\Models\User;
use Zarbinco\AccessCenter\Contracts\Notifier;
use Zarbinco\AccessCenter\Exceptions\InvalidConfigurationException;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Livewire\Page;
use Zarbinco\AccessCenter\Notifiers\MaryNotifier;
use Zarbinco\AccessCenter\Notifiers\SilentNotifier;
use Zarbinco\AccessCenter\Notifiers\ToastNotifier;

/**
 * What the page's apply action returned.
 *
 * @return array<string, mixed>
 */
function returned(Testable $page): array
{
    return data_get($page->effects, 'returns.0');
}

beforeEach(function (): void {
    $this->admin = samplePerson('admin@example.com');
});

it('applies the staged changes and returns the new snapshot', function (): void {
    $writer = Role::findByName('writer', 'web');
    $page = Livewire::actingAs($this->admin)->test(Page::class);

    $page->call('apply', [
        'fingerprint' => AccessCenter::snapshot()->fingerprint,
        'roles' => [
            'create' => [['key' => 'new-1', 'name' => 'reviewer', 'permissions' => ['posts.view']]],
            'update' => [['id' => $writer->id, 'permissions' => ['posts.view', 'posts.update', 'posts.publish']]],
        ],
    ]);

    $result = returned($page);
    $reviewer = Role::findByName('reviewer', 'web');

    expect($result['ok'])->toBeTrue()
        ->and($result['errors'])->toBe([])
        ->and($result['created'])->toBe(['new-1' => $reviewer->id])
        ->and($result['snapshot'])->toBe([...AccessCenter::snapshot()->toArray(), 'actor' => $this->admin->id])
        ->and($writer->fresh()->hasPermissionTo('posts.publish'))->toBeTrue();

    $page->assertDispatched('access-center-notify', type: 'success', message: 'Changes applied.');
});

it('does not render again after applying', function (): void {
    $page = Livewire::actingAs($this->admin)->test(Page::class)
        ->call('apply', ['roles' => ['create' => [['key' => 'new-1', 'name' => 'reviewer']]]]);

    expect($page->effects)->not->toHaveKey('html')
        ->and(returned($page)['ok'])->toBeTrue();
});

it('says nothing when nothing changed', function (): void {
    Livewire::actingAs($this->admin)->test(Page::class)
        ->call('apply', [])
        ->assertNotDispatched('access-center-notify')
        ->assertReturned(fn (array $result): bool => $result['ok'] === true);
});

it('returns validation errors as a list', function (): void {
    $page = Livewire::actingAs($this->admin)->test(Page::class)->call('apply', [
        'roles' => ['create' => [['key' => 'new-1', 'name' => ''], ['key' => 'new-2', 'name' => 'x', 'color' => 'red']]],
    ]);

    $result = returned($page);

    expect($result['ok'])->toBeFalse()
        ->and($result['stale'])->toBeFalse()
        ->and($result['errors'])->toHaveCount(2)
        ->and(Role::where('name', 'x')->exists())->toBeFalse();

    $page->assertNotDispatched('access-center-notify');
});

it('returns the latest snapshot when someone else changed access meanwhile', function (): void {
    $page = Livewire::actingAs($this->admin)->test(Page::class);
    $old = AccessCenter::snapshot()->fingerprint;
    Role::findByName('writer', 'web')->givePermissionTo('posts.publish');

    $page->call('apply', ['fingerprint' => $old, 'roles' => ['create' => [['key' => 'new-1', 'name' => 'reviewer']]]]);
    $result = returned($page);

    expect($result['ok'])->toBeFalse()
        ->and($result['stale'])->toBeTrue()
        ->and($result['snapshot']['fingerprint'])->toBe(AccessCenter::snapshot()->fingerprint)
        ->and($result['snapshot']['fingerprint'])->not->toBe($old)
        ->and(Role::where('name', 'reviewer')->exists())->toBeFalse();
});

it('explains guardrails', function (): void {
    $super = Role::findByName('super-admin', 'web');

    $page = Livewire::actingAs($this->admin)->test(Page::class)->call('apply', ['roles' => ['delete' => [$super->id]]]);

    expect(returned($page))->toMatchArray([
        'ok' => false,
        'errors' => [__('access-center::messages.guardrails.protected_role', ['name' => 'super-admin'])],
    ]);
});

it('refuses changes the viewer may not make', function (): void {
    Gate::define('access-center.view', fn (User $user): bool => $user->hasRole(['super-admin', 'support']));
    $support = samplePerson('support@example.com');

    $page = Livewire::actingAs($support)->test(Page::class)->call('apply', ['roles' => ['create' => [['key' => 'new-1', 'name' => 'reviewer']]]]);

    expect(returned($page))->toMatchArray(['ok' => false, 'errors' => ['You are not allowed to make one of these changes.']])
        ->and(Role::where('name', 'reviewer')->exists())->toBeFalse();
});

it('refuses changes that are turned off', function (): void {
    AccessCenter::features()->disable('roles.delete');

    $page = Livewire::actingAs($this->admin)->test(Page::class)
        ->call('apply', ['roles' => ['delete' => [Role::findByName('archived', 'web')->id]]]);

    expect(returned($page))->toMatchArray(['ok' => false, 'errors' => ['One of these changes is turned off in this app.']]);
});

it('sends people who remove their own access away', function (): void {
    config(['access-center.after_self_lockout' => '/dashboard']);
    $other = samplePerson('editor@example.com');
    $super = Role::findByName('super-admin', 'web');
    AccessCenter::apply(['people' => [['id' => $other->id, 'add' => [$super->id]]]], $this->admin);

    $page = Livewire::actingAs($this->admin)->test(Page::class)
        ->call('apply', ['people' => [['id' => $this->admin->id, 'remove' => [$super->id]]]]);

    expect(returned($page))->toMatchArray(['ok' => true, 'redirect' => '/dashboard', 'snapshot' => null]);
    $page->assertRedirect('/dashboard');
});

it('uses the configured notifier', function (): void {
    expect(AccessCenter::notifier())->toBeInstanceOf(ToastNotifier::class);

    config(['access-center.notifier' => 'mary']);
    expect(AccessCenter::notifier())->toBeInstanceOf(MaryNotifier::class);

    config(['access-center.notifier' => null]);
    expect(AccessCenter::notifier())->toBeInstanceOf(SilentNotifier::class);

    config(['access-center.notifier' => 'none']);
    expect(AccessCenter::notifier())->toBeInstanceOf(SilentNotifier::class);

    config(['access-center.notifier' => RecordingNotifier::class]);
    expect(AccessCenter::notifier())->toBeInstanceOf(RecordingNotifier::class);

    config(['access-center.notifier' => 'growl']);
    expect(fn () => AccessCenter::notifier())->toThrow(InvalidConfigurationException::class);
});

it('tells your own notifier about applied changes', function (): void {
    config(['access-center.notifier' => RecordingNotifier::class]);
    app()->singleton(RecordingNotifier::class);

    Livewire::actingAs($this->admin)->test(Page::class)
        ->call('apply', ['roles' => ['create' => [['key' => 'new-1', 'name' => 'reviewer']]]])
        ->assertNotDispatched('access-center-notify');

    expect(app(RecordingNotifier::class)->messages)->toBe([['success', 'Changes applied.']]);
});

it('shows applied changes in MaryUI toasts', function (): void {
    config(['access-center.notifier' => 'mary']);

    $page = Livewire::actingAs($this->admin)->test(Page::class)
        ->call('apply', ['roles' => ['create' => [['key' => 'new-1', 'name' => 'reviewer']]]]);

    $js = collect($page->effects['xjs'] ?? [])->pluck('expression')->implode("\n");

    expect($js)->toStartWith('window.toast?.({"toast":{"type":"success","title":"Changes applied."')
        ->and($js)->toContain('"css":"alert-success"');
});

final class RecordingNotifier implements Notifier
{
    /** @var list<array{string, string}> */
    public array $messages = [];

    public function notify(Component $page, string $type, string $message): void
    {
        $this->messages[] = [$type, $message];
    }
}

it('applies permission changes together with the roles that use them', function (): void {
    AccessCenter::features()->enable('permissions.create', 'permissions.update', 'permissions.delete');
    $update = Permission::findByName('posts.update', 'web');
    $settings = Permission::findByName('settings.manage', 'web');
    $writer = Role::findByName('writer', 'web');

    $page = Livewire::actingAs($this->admin)->test(Page::class)->call('apply', [
        'permissions' => ['create' => [['name' => 'posts.pin']], 'update' => [['id' => $update->id, 'name' => 'posts.edit']], 'delete' => [$settings->id]],
        'roles' => ['update' => [['id' => $writer->id, 'permissions' => ['posts.create', 'posts.edit', 'posts.pin', 'posts.view']]]],
    ]);

    expect(returned($page)['ok'])->toBeTrue()
        ->and($writer->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['posts.create', 'posts.edit', 'posts.pin', 'posts.view'])
        ->and(Role::findByName('editor', 'web')->hasPermissionTo('posts.edit'))->toBeTrue()
        ->and(Permission::where('name', 'settings.manage')->exists())->toBeFalse();
});
