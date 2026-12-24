<?php

declare(strict_types=1);

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Zarbinco\AccessCenter\Data\RoleDetails;
use Zarbinco\AccessCenter\Facades\AccessCenter;

/**
 * The sample data of the tests, plus role labels, colours and icons for the
 * workbench demo app. "archived" keeps the automatic colour and letter.
 */
class DemoSeeder extends Seeder
{
    public const array DETAILS = [
        'super-admin' => ['Super admin', 'Holds every permission.', '#7c3aed', 'shield-check'],
        'editor' => ['Editor', 'Runs the blog: writes, edits and publishes.', '#d97706', 'pencil-square'],
        'writer' => ['Writer', 'Writes drafts for the editors.', '#059669', 'document-text'],
        'support' => ['Support', 'Helps people and keeps comments tidy.', '#0284c7', 'lifebuoy'],
        'analyst' => ['Analyst', null, '#e11d48', 'chart-bar'],
    ];

    public function run(): void
    {
        $this->call(DatabaseSeeder::class);

        $details = [];

        foreach (self::DETAILS as $role => [$label, $description, $color, $icon]) {
            $details[Role::findByName($role, 'web')->getKey()] = new RoleDetails($label, $description, $color, $icon);
        }

        AccessCenter::roleDetailsStore()->put($details);
    }
}
