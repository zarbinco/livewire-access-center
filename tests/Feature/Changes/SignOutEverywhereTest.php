<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Zarbinco\AccessCenter\Events\SessionsEnded;
use Zarbinco\AccessCenter\Exceptions\FeatureDisabledException;
use Zarbinco\AccessCenter\Facades\AccessCenter;

beforeEach(function (): void {
    config(['session.driver' => 'database']);
    $this->admin = samplePerson('admin@example.com');
    $this->editor = samplePerson('editor@example.com');
});

function addSession(string $id, int|string $user): void
{
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
}

it('ends every session of a person and replaces their remember-me token', function (): void {
    Event::fake([SessionsEnded::class]);
    addSession('phone', $this->editor->id);
    addSession('laptop', $this->editor->id);
    addSession('admin', $this->admin->id);
    DB::table('users')->where('id', $this->editor->id)->update(['remember_token' => 'old-token']);

    expect(AccessCenter::signOutEverywhere($this->editor, $this->admin))->toBe(2)
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['admin'])
        ->and(DB::table('users')->where('id', $this->editor->id)->value('remember_token'))->not->toBe('old-token');

    Event::assertDispatched(SessionsEnded::class, fn (SessionsEnded $event): bool => $event->person->is($this->editor) && $event->sessions === 2 && $event->actor->is($this->admin));
});

it('keeps the current session when people sign themselves out', function (): void {
    $this->actingAs($this->admin);
    $session = app('session.store');
    $session->setId(str_repeat('c', 40));
    $session->start();
    request()->setLaravelSession($session);
    addSession($session->getId(), $this->admin->id);
    addSession('old-phone', $this->admin->id);

    expect(AccessCenter::signOutEverywhere($this->admin))->toBe(1)
        ->and(DB::table('sessions')->pluck('id')->all())->toBe([$session->getId()]);
});

it('needs the database session driver', function (): void {
    config(['session.driver' => 'file']);

    expect(fn () => AccessCenter::signOutEverywhere($this->editor, $this->admin))->toThrow(FeatureDisabledException::class, '[sessions.sign_out]');
});

it('can be turned off', function (): void {
    AccessCenter::features()->disable('sessions.sign_out');

    expect(fn () => AccessCenter::signOutEverywhere($this->editor, $this->admin))->toThrow(FeatureDisabledException::class);
});

it('checks its gate with the person', function (): void {
    config(['access-center.abilities' => ['sessions.sign_out' => 'test.sign-out']]);
    Gate::define('test.sign-out', fn ($user, $person): bool => $person->email !== 'admin@example.com');

    expect(AccessCenter::signOutEverywhere($this->editor, $this->admin))->toBe(0)
        ->and(fn () => AccessCenter::signOutEverywhere($this->admin, $this->admin))->toThrow(AuthorizationException::class);
});

it('uses the manage gate by default', function (): void {
    expect(fn () => AccessCenter::signOutEverywhere($this->editor, samplePerson('writer@example.com')))->toThrow(AuthorizationException::class);
});

it('refuses unknown people', function (): void {
    expect(fn () => AccessCenter::signOutEverywhere(999, $this->admin))->toThrow(ValidationException::class, 'This person cannot be found.');
});
