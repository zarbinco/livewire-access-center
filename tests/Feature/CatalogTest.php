<?php

declare(strict_types=1);

use Zarbinco\AccessCenter\Catalogs\ConfigCatalog;
use Zarbinco\AccessCenter\Catalogs\DatabaseCatalog;
use Zarbinco\AccessCenter\Catalogs\EnumCatalog;
use Zarbinco\AccessCenter\Data\PermissionDefinition;
use Zarbinco\AccessCenter\Exceptions\InvalidConfigurationException;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Tests\Fixtures\PlainPermission;
use Zarbinco\AccessCenter\Tests\Fixtures\PostPermission;
use Zarbinco\AccessCenter\Tests\Fixtures\StaticCatalog;

it('shows database names and groups them by their first part', function (string $name, ?string $group): void {
    $definition = (new DatabaseCatalog)->describe([$name])[$name];

    expect($definition->label)->toBe($name)
        ->and($definition->group)->toBe($group)
        ->and($definition->requires)->toBe([])
        ->and($definition->sensitive)->toBeFalse();
})->with([
    ['posts.create', 'posts'],
    ['orders:refund', 'orders'],
    ['edit articles', 'edit'],
    ['dashboard', null],
    ['.hidden', null],
]);

it('uses the database catalog by default', function (): void {
    expect(AccessCenter::permissionCatalog())->toBeInstanceOf(DatabaseCatalog::class)
        ->and(AccessCenter::permissionCatalog()->defined())->toBe([]);
});

it('reads labels, groups, descriptions and requirements from the config', function (): void {
    app('translator')->addLines(['permissions.publish' => 'Publish posts'], 'en');
    config([
        'access-center.catalog' => 'config',
        'access-center.permissions' => [
            'posts.publish' => [
                'label' => 'permissions.publish',
                'group' => 'Posts',
                'description' => 'Make a post visible to everyone.',
                'requires' => ['posts.view', ['posts.update', 'posts.create'], '', ['']],
                'sensitive' => true,
            ],
            'posts.view' => 'See posts',
        ],
    ]);

    $catalog = AccessCenter::permissionCatalog();
    $definitions = $catalog->describe(['posts.publish', 'posts.view', 'users.manage']);

    expect($catalog)->toBeInstanceOf(ConfigCatalog::class)
        ->and($catalog->defined())->toBe(['posts.publish', 'posts.view'])
        ->and($definitions['posts.publish']->toArray())->toBe([
            'name' => 'posts.publish',
            'label' => 'Publish posts',
            'group' => 'Posts',
            'description' => 'Make a post visible to everyone.',
            'requires' => [['posts.view'], ['posts.update', 'posts.create']],
            'sensitive' => true,
        ])
        ->and($definitions['posts.view']->label)->toBe('See posts')
        ->and($definitions['posts.view']->group)->toBe('posts')
        ->and($definitions['users.manage'])->toEqual(PermissionDefinition::fromName('users.manage'));
});

it('reads permissions from an enum', function (): void {
    AccessCenter::catalog(PostPermission::class);

    $catalog = AccessCenter::permissionCatalog();
    $definitions = $catalog->describe(['posts.publish', 'posts.delete', 'posts.view', 'unknown.permission']);

    expect($catalog)->toBeInstanceOf(EnumCatalog::class)
        ->and($catalog->defined())->toBe(['posts.view', 'posts.publish', 'posts.delete'])
        ->and($definitions['posts.publish']->toArray())->toBe([
            'name' => 'posts.publish',
            'label' => 'Publish posts',
            'group' => 'Publish',
            'description' => 'Make a post visible to everyone.',
            'requires' => [['posts.view'], ['posts.update', 'posts.create']],
            'sensitive' => false,
        ])
        ->and($definitions['posts.delete']->sensitive)->toBeTrue()
        ->and($definitions['unknown.permission']->label)->toBe('unknown.permission');
});

it('reads plain enums by their values', function (): void {
    config(['access-center.catalog' => PlainPermission::class]);

    $definitions = AccessCenter::permissionCatalog()->describe(['reports.export']);

    expect(AccessCenter::permissionCatalog()->defined())->toBe(['reports.export', 'settings'])
        ->and($definitions['reports.export']->label)->toBe('reports.export')
        ->and($definitions['reports.export']->group)->toBe('reports');
});

it('accepts a catalog class or instance', function (): void {
    config(['access-center.catalog' => StaticCatalog::class]);
    expect(AccessCenter::permissionCatalog())->toBeInstanceOf(StaticCatalog::class);

    $catalog = new StaticCatalog;
    AccessCenter::catalog($catalog);
    expect(AccessCenter::permissionCatalog())->toBe($catalog);
});

it('refuses a catalog setting it cannot use', function (mixed $catalog): void {
    config(['access-center.catalog' => $catalog]);

    expect(fn () => AccessCenter::permissionCatalog())->toThrow(InvalidConfigurationException::class);
})->with([
    'unknown word' => 'yaml',
    'missing class' => 'App\\Missing\\Catalog',
    'other class' => stdClass::class,
    'array' => [['posts']],
]);

it('refuses an enum class that is not backed', function (): void {
    expect(fn () => new EnumCatalog(stdClass::class))->toThrow(InvalidArgumentException::class);
});
