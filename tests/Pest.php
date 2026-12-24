<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Workbench\Database\Seeders\DatabaseSeeder;
use Zarbinco\AccessCenter\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

/**
 * Seed the workbench sample data and return the sample person with this email.
 */
function samplePerson(string $email): User
{
    if (! User::query()->exists()) {
        test()->seed(DatabaseSeeder::class);
    }

    return User::query()->where('email', $email)->firstOrFail();
}

/**
 * Register the package routes again, after a test changed the route config.
 */
function registerPackageRoutes(): void
{
    require dirname(__DIR__).'/routes/web.php';

    app('router')->getRoutes()->refreshNameLookups();
}
