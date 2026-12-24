<?php

declare(strict_types=1);

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Workbench\App\Models\User;

/**
 * Sample roles, permissions and people for the workbench demo app.
 * Every sample person signs in with the password "password".
 */
class DatabaseSeeder extends Seeder
{
    public const array PERMISSIONS = [
        'posts.view', 'posts.create', 'posts.update', 'posts.delete', 'posts.publish',
        'comments.moderate',
        'users.view', 'users.manage',
        'reports.view', 'reports.export',
        'settings.manage',
    ];

    public const array ROLES = [
        'super-admin' => [],
        'editor' => ['posts.view', 'posts.create', 'posts.update', 'posts.publish', 'comments.moderate'],
        'writer' => ['posts.view', 'posts.create', 'posts.update'],
        'support' => ['users.view', 'reports.view', 'comments.moderate'],
        'analyst' => ['reports.view', 'reports.export'],
        'archived' => [],
    ];

    public const array PEOPLE = [
        ['Sara Admin', 'admin@example.com', ['super-admin']],
        ['Reza Editor', 'editor@example.com', ['editor']],
        ['Mina Writer', 'writer@example.com', ['writer']],
        ['Ali Support', 'support@example.com', ['support', 'analyst']],
        ['Nora Newcomer', 'newcomer@example.com', []],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::ROLES as $role => $permissions) {
            Role::findOrCreate($role, 'web')->syncPermissions($permissions);
        }

        foreach (self::PEOPLE as [$name, $email, $roles]) {
            User::query()
                ->firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password'])
                ->syncRoles($roles);
        }
    }
}
