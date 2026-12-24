<?php

declare(strict_types=1);

// Configuration for zarbinco/livewire-access-center.
// Publish it with: php artisan vendor:publish --tag=access-center-config

return [

    /*
    |--------------------------------------------------------------------------
    | Page route
    |--------------------------------------------------------------------------
    |
    | The Access Center page is served at this path, with these middleware.
    | Set the path to null to register no page route, for example when you
    | place <livewire:access-center::page /> inside your own admin page.
    |
    */

    'path' => env('ACCESS_CENTER_PATH', 'access'),

    'domain' => env('ACCESS_CENTER_DOMAIN'),

    'middleware' => ['web', 'auth'],

    /*
    |--------------------------------------------------------------------------
    | Guard
    |--------------------------------------------------------------------------
    |
    | The guard whose roles and permissions the page manages. Null uses the
    | default guard of your app (auth.defaults.guard).
    |
    */

    'guard' => null,

    /*
    |--------------------------------------------------------------------------
    | Layout and theme
    |--------------------------------------------------------------------------
    |
    | Null renders the page in the package's own minimal layout, which needs
    | nothing from your front-end build. To show the page inside your admin
    | layout, give the name of a Blade layout that outputs {{ $slot }}, for
    | example 'components.layouts.admin'. For a classic layout that uses
    | @yield, give ['extends' => 'layouts.admin', 'section' => 'content'].
    |
    | Theme: 'auto' follows the operating system, 'light' and 'dark' force
    | one. When your app uses daisyUI, the page takes its theme colours.
    |
    */

    'layout' => null,

    'theme' => 'auto',

    /*
    |--------------------------------------------------------------------------
    | Features
    |--------------------------------------------------------------------------
    |
    | Decide what exists in your app at all. A feature that is turned off is
    | hidden in the page, refused on the server and refused by the PHP API.
    | Who may use an enabled feature is decided by the abilities below.
    |
    | You can also switch features at runtime, for example in a test:
    | AccessCenter::features()->disable('roles.delete');
    |
    */

    'features' => [

        // Which views the page shows.
        'views' => [
            'map' => true,
            'matrix' => true,
            'people' => true,
        ],

        'roles' => [
            'create' => true,       // Create new roles.
            'update' => true,       // Rename a role, change its label and description.
            'delete' => true,       // Delete roles that are not protected.
            'permissions' => true,  // Change which permissions a role has.
            'appearance' => true,   // Choose a colour and an icon for each role.
        ],

        // Managing the permissions themselves in the page. Off by default,
        // because most apps check permissions by name in code, and renaming
        // one in the page would break those checks.
        'permissions' => [
            'create' => false,
            'update' => false,
            'delete' => false,
        ],

        'people' => [
            'assign' => true,               // Give and remove roles.
            'add' => true,                  // Give a first role to someone who has none yet.
            'direct_permissions' => false,  // Grant permissions to a person outside roles.
        ],

        // These need the database session driver and turn themselves off
        // with any other driver.
        'sessions' => [
            'online' => true,    // Show who is signed in right now.
            'sign_out' => true,  // "Sign out everywhere" for a person.
        ],

        'findings' => true,          // Health findings, such as empty roles.
        'command_palette' => true,   // Ctrl K search.
    ],

    /*
    |--------------------------------------------------------------------------
    | Abilities
    |--------------------------------------------------------------------------
    |
    | Each action checks a Laravel gate. 'view' opens the page; 'manage' is
    | used by every action that has no gate of its own here. Add a key for
    | an action to give it its own gate, for example:
    |
    |     'roles.delete' => 'access-center.roles.delete',
    |
    | When your app has not defined these gates, the package defines them:
    | members of a super role pass, everyone else is refused. Someone who
    | passes 'view' but not 'manage' sees a read-only page.
    |
    */

    'abilities' => [
        'view' => 'access-center.view',
        'manage' => 'access-center.manage',
    ],

    /*
    |--------------------------------------------------------------------------
    | Special roles
    |--------------------------------------------------------------------------
    |
    | Super roles always keep every permission, and at least one person must
    | keep a super role. Protected roles cannot be renamed or deleted. Use
    | role names as they are stored in the roles table.
    |
    */

    'roles' => [
        'super' => ['super-admin'],
        'protected' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Permission catalog
    |--------------------------------------------------------------------------
    |
    | Where labels, groups and descriptions of permissions come from. Null
    | shows the permission names from the database. You can also register
    | a catalog class or enum from a service provider.
    |
    */

    'catalog' => null,

    /*
    |--------------------------------------------------------------------------
    | People
    |--------------------------------------------------------------------------
    |
    | The user model and the columns shown for each person. Null uses the
    | model of the guard's user provider. Contact details are masked by
    | default, for example "s***@example.com".
    |
    */

    'people' => [
        'model' => null,
        'name' => 'name',
        'contact' => 'email',
        'mask_contact' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | After self lockout
    |--------------------------------------------------------------------------
    |
    | Where to send someone who removes their own access to the page.
    |
    */

    'after_self_lockout' => '/',

    /*
    |--------------------------------------------------------------------------
    | Notifier
    |--------------------------------------------------------------------------
    |
    | How success and error messages are shown: 'toast' uses the package's
    | own toast, 'mary' uses MaryUI's toast, or give a class name.
    |
    */

    'notifier' => 'toast',

    /*
    |--------------------------------------------------------------------------
    | Assets
    |--------------------------------------------------------------------------
    |
    | Null serves the package's CSS and JS through its own route, so nothing
    | has to be published or built. To serve them as static files instead,
    | run php artisan vendor:publish --tag=access-center-assets and set the
    | URL of the published folder, for example '/vendor/access-center'.
    |
    */

    'assets_url' => null,

    /*
    |--------------------------------------------------------------------------
    | Right-to-left languages
    |--------------------------------------------------------------------------
    |
    | Locales that the package's own layout shows right to left.
    |
    */

    'rtl_locales' => ['ar', 'ckb', 'dv', 'fa', 'he', 'ku', 'ps', 'sd', 'ug', 'ur', 'yi'],

];
