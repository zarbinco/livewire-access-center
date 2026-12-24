<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Zarbinco\AccessCenter\Exceptions\GuardrailException;
use Zarbinco\AccessCenter\Facades\AccessCenter;

beforeEach(function (): void {
    $this->admin = samplePerson('admin@example.com');
    $this->super = Role::findByName('super-admin', 'web');
});

function guardrail(Closure $apply): string
{
    try {
        $apply();
    } catch (GuardrailException $exception) {
        return $exception->rule;
    }

    throw new RuntimeException('No guardrail stopped the change.');
}

it('keeps at least one person with a super role', function (): void {
    expect(guardrail(fn () => AccessCenter::changes()->removeRole($this->admin, $this->super)->apply($this->admin)))->toBe('last_super')
        ->and($this->admin->fresh()?->hasRole('super-admin'))->toBeTrue();

    $result = AccessCenter::changes()
        ->assignRole(samplePerson('editor@example.com'), $this->super)
        ->removeRole($this->admin, $this->super)
        ->apply($this->admin);

    expect(samplePerson('editor@example.com')->hasRole('super-admin'))->toBeTrue()
        ->and($result->actorLostAccess)->toBeTrue();
});

it('does not ask for a super role holder when nobody holds one yet', function (): void {
    $this->admin->removeRole($this->super);
    Gate::define('access-center.manage', fn () => true);

    expect(AccessCenter::changes()->createRole('auditor')->apply($this->admin)->isEmpty())->toBeFalse();
});

it('keeps the permissions of super roles', function (): void {
    expect(guardrail(fn () => AccessCenter::changes()->updateRole($this->super, permissions: ['posts.view'])->apply($this->admin)))->toBe('super_permissions');
});

it('lets super roles change their label, description, colour and icon', function (): void {
    AccessCenter::changes()->updateRole($this->super, label: 'Owners', color: '#9333ea', icon: 'key')->apply($this->admin);

    expect(AccessCenter::snapshot()->roleNamed('super-admin'))->toMatchArray(['label' => 'Owners', 'color' => '#9333ea', 'icon' => 'key']);
});

it('never renames or deletes protected roles', function (Closure $change): void {
    config(['access-center.roles.protected' => ['support']]);

    expect(guardrail(fn () => $change(AccessCenter::changes())->apply($this->admin)))->toBe('protected_role');
})->with([
    'rename super' => fn ($changes) => $changes->updateRole(Role::findByName('super-admin', 'web'), name: 'owner'),
    'delete super' => fn ($changes) => $changes->deleteRole(Role::findByName('super-admin', 'web')),
    'rename protected' => fn ($changes) => $changes->updateRole(Role::findByName('support', 'web'), name: 'helpdesk'),
    'delete protected' => fn ($changes) => $changes->deleteRole(Role::findByName('support', 'web')),
]);

it('keeps the names of protected roles for them', function (Closure $change): void {
    config(['access-center.roles.protected' => ['auditor']]);

    expect(guardrail(fn () => $change(AccessCenter::changes())->apply($this->admin)))->toBe('reserved_name');
})->with([
    'new role' => fn ($changes) => $changes->createRole('auditor'),
    'rename' => fn ($changes) => $changes->updateRole(Role::findByName('writer', 'web'), name: 'auditor'),
    'super name' => fn ($changes) => $changes->createRole('super-admin'),
]);

it('lets only super role holders give or take a super role', function (): void {
    $support = samplePerson('support@example.com');
    Gate::define('access-center.manage', fn ($user) => $user->hasRole(['super-admin', 'support']));

    expect(guardrail(fn () => AccessCenter::changes()->assignRole($support, $this->super)->apply($support)))->toBe('super_assignment')
        ->and(guardrail(fn () => AccessCenter::changes()->removeRole($this->admin, $this->super)->apply($support)))->toBe('super_assignment');

    AccessCenter::changes()->assignRole(samplePerson('newcomer@example.com'), Role::findByName('writer', 'web'))->apply($support);

    expect(samplePerson('newcomer@example.com')->hasRole('writer'))->toBeTrue();
});

it('explains each rule in the current language', function (string $rule): void {
    expect((new GuardrailException($rule, 'editor'))->getMessage())->not->toContain('guardrails.');
})->with(['last_super', 'super_permissions', 'super_assignment', 'protected_role', 'reserved_name']);
