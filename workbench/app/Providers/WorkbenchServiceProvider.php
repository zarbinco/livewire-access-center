<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Illuminate\Support\ServiceProvider;
use Workbench\App\Models\User;

class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['auth.providers.users.model' => User::class]);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'workbench');

        // Describe the sample permissions, to show labels, groups and requirements.
        // The demo also turns on permission editing and direct permissions,
        // which are off by default.
        config([
            'access-center.features.permissions.create' => true,
            'access-center.features.permissions.update' => true,
            'access-center.features.permissions.delete' => true,
            'access-center.features.people.direct_permissions' => true,
            'access-center.catalog' => 'config',
            'access-center.permissions' => [
                'posts.view' => ['label' => 'See posts', 'group' => 'Posts', 'description' => 'Read every post, drafts included.'],
                'posts.create' => ['label' => 'Write posts', 'group' => 'Posts', 'requires' => ['posts.view']],
                'posts.update' => ['label' => 'Edit posts', 'group' => 'Posts', 'requires' => ['posts.view']],
                'posts.publish' => ['label' => 'Publish posts', 'group' => 'Posts', 'description' => 'Make a post visible to everyone.', 'requires' => ['posts.update']],
                'posts.delete' => ['label' => 'Delete posts', 'group' => 'Posts', 'requires' => ['posts.view'], 'sensitive' => true],
                'comments.moderate' => ['label' => 'Moderate comments', 'group' => 'Comments', 'description' => 'Hide, approve or remove comments.'],
                'users.view' => ['label' => 'See people', 'group' => 'People'],
                'users.manage' => ['label' => 'Manage people', 'group' => 'People', 'requires' => ['users.view'], 'sensitive' => true],
                'reports.view' => ['label' => 'See reports', 'group' => 'Reports'],
                'reports.export' => ['label' => 'Export reports', 'group' => 'Reports', 'requires' => ['reports.view'], 'sensitive' => true],
                'settings.manage' => ['label' => 'Change settings', 'group' => 'Settings', 'sensitive' => true],
            ],
        ]);
    }
}
