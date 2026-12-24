<?php

declare(strict_types=1);

use Spatie\Permission\Models\Permission;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Tests\Fixtures\PostPermission;

beforeEach(function (): void {
    samplePerson('admin@example.com');
});

it('has nothing to sync when permissions live in the database', function (): void {
    $this->artisan('access-center:sync')
        ->expectsOutputToContain('defines no permissions in code')
        ->assertSuccessful();
});

it('creates the permissions the catalog defines but the database lacks', function (): void {
    config(['access-center.catalog' => 'config', 'access-center.permissions' => [
        'posts.view' => [],
        'posts.archive' => ['label' => 'Archive posts'],
        'invoices.view' => [],
    ]]);

    $this->artisan('access-center:sync')
        ->expectsOutputToContain('2 permissions were created in the [web] guard')
        ->expectsOutputToContain('posts.archive')
        ->expectsOutputToContain('10 permissions exist in the database but not in the catalog')
        ->assertSuccessful();

    expect(Permission::query()->where('guard_name', 'web')->whereIn('name', ['posts.archive', 'invoices.view'])->count())->toBe(2)
        ->and(AccessCenter::snapshot()->permissions)->toHaveCount(13);

    $this->artisan('access-center:sync')->expectsOutputToContain('Every permission the catalog defines exists')->assertSuccessful();
});

it('only lists what it would create in a dry run', function (): void {
    AccessCenter::catalog(PostPermission::class);
    Permission::query()->where('name', 'posts.delete')->delete();

    $this->artisan('access-center:sync', ['--dry-run' => true])
        ->expectsOutputToContain('1 permissions would be created')
        ->expectsOutputToContain('posts.delete')
        ->assertSuccessful();

    expect(Permission::query()->where('name', 'posts.delete')->exists())->toBeFalse();
});

it('creates permissions in the managed guard', function (): void {
    config(['auth.guards.api' => ['driver' => 'session', 'provider' => 'users'], 'access-center.guard' => 'api']);
    AccessCenter::catalog(PostPermission::class);

    $this->artisan('access-center:sync')->assertSuccessful();

    expect(Permission::query()->where('guard_name', 'api')->pluck('name')->sort()->values()->all())
        ->toBe(collect(PostPermission::cases())->map->value->sort()->values()->all());
});
