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
    | one, and 'class' is dark when <html> has the class "dark", as with
    | Tailwind's class-based dark mode and Flux. When your app uses daisyUI,
    | the page takes its theme colours.
    |
    | Font: null keeps the package's own system font stack, 'inherit' uses
    | the font of your layout, and any other value is a CSS font-family
    | list, such as '"Vazirmatn", sans-serif'. The package loads no font
    | files, so load the font in your layout or stylesheet.
    |
    */

    'layout' => null,

    'theme' => 'auto',

    'font' => null,

    /*
    |--------------------------------------------------------------------------
    | UI kit
    |--------------------------------------------------------------------------
    |
    | How the page's controls (buttons, fields, switches, badges, tabs) are
    | drawn. The layout always comes from the package's own CSS.
    |
    | - 'native': the package's own CSS. Needs nothing from your build.
    | - 'mary': daisyUI 5 classes, the ones maryUI's components render, so
    |   the controls take your daisyUI theme.
    | - 'tailwind': Tailwind CSS v4 utilities, for apps without daisyUI, such
    |   as the Laravel starter kits with Flux.
    |
    | 'mary' and 'tailwind' are compiled by your app's Tailwind CSS v4 build.
    | Add these lines to the stylesheet that loads Tailwind, with paths
    | relative to it (php artisan access-center:install does it for you), and
    | show the page in your own layout:
    |
    |     @source '../../vendor/zarbinco/livewire-access-center/resources/views';
    |     @source '../../vendor/zarbinco/livewire-access-center/resources/ui';
    |
    | 'ui_classes' replaces the classes of an element, by its name in
    | resources/ui/<kit>.php, such as 'button button-primary' => 'btn btn-accent'.
    |
    */

    'ui' => 'native',

    'ui_classes' => [],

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
    | Instead of a gate name, give a list of permission or gate names, of
    | which one is enough, such as ['users.view', 'roles.manage']. The
    | package defines the gate for it, and members of a super role pass.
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
    | Roles
    |--------------------------------------------------------------------------
    |
    | Super roles always keep every permission, at least one person must keep
    | a super role, and only people with a super role can give or take one.
    | Protected roles cannot be renamed or deleted. Use role names as they
    | are stored in the roles table.
    |
    | Colours are the swatches offered next to the colour picker. Icons are
    | the names offered for roles; null offers every built-in role icon.
    |
    */

    'roles' => [
        'super' => ['super-admin'],
        'protected' => [],
        'colors' => [
            '#2563eb', '#0891b2', '#0f766e', '#059669', '#65a30d', '#ca8a04',
            '#ea580c', '#dc2626', '#db2777', '#9333ea', '#4f46e5', '#475569',
        ],
        'icons' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Role details
    |--------------------------------------------------------------------------
    |
    | The roles table holds only a name, so each role's label, description,
    | colour and icon live in the package's own table. Give the class of
    | your own RoleDetailsStore to keep them somewhere else.
    |
    */

    'role_details' => [
        'store' => null,
        'table' => 'access_center_roles',
    ],

    /*
    |--------------------------------------------------------------------------
    | Label columns
    |--------------------------------------------------------------------------
    |
    | When your roles or permissions tables already have a column for a
    | display name, such as 'title' or 'display_name', name it here. Role
    | labels are then read from that column and saved to it (keep it
    | nullable), and a permission label found there wins over the label
    | from the catalog. Null keeps labels in the package.
    |
    */

    'label_columns' => [
        'roles' => null,
        'permissions' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Permission catalog
    |--------------------------------------------------------------------------
    |
    | Where labels, groups and descriptions of permissions come from:
    |
    | - null or 'database': the permission names in the database; the part
    |   before the first dot is the group ("posts.create" is in "posts").
    |   Entries in the 'permissions' list below add details to the ones
    |   they name, so describe only the permissions that need it.
    | - 'config': the 'permissions' list below is the full list.
    | - a string-backed enum class, whose cases may implement
    |   Zarbinco\AccessCenter\Contracts\DescribesPermission.
    | - the class of your own Zarbinco\AccessCenter\Contracts\PermissionCatalog.
    |
    */

    'catalog' => null,

    // Details by permission name. Labels and descriptions may be translation keys.
    'permissions' => [
        // 'posts.publish' => [
        //     'label' => 'Publish posts',
        //     'group' => 'posts',
        //     'description' => 'Make a post visible to everyone.',
        //     'requires' => ['posts.view'],
        //     'sensitive' => true,
        // ],
    ],

    // Names of permission groups by key: the part before the first dot, or
    // the 'group' given above. Named groups are shown first, in this order.
    // Names may be translation keys.
    'groups' => [
        // 'posts' => 'Posts',
    ],

    /*
    |--------------------------------------------------------------------------
    | Findings
    |--------------------------------------------------------------------------
    |
    | The page points out things worth a look: permissions given without the
    | ones they need, roles nobody has, roles that give nothing, direct
    | permissions, permissions nobody is given, and more than
    | super_people_max people with a super role (0 turns that one off).
    | Add checks of your own as classes that implement
    | Zarbinco\AccessCenter\Contracts\FindingCheck.
    |
    */

    'findings' => [
        'super_people_max' => 3,
        'checks' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | People
    |--------------------------------------------------------------------------
    |
    | The user model and the columns shown for each person. A null model uses
    | the model of the guard's user provider. Contact details are masked by
    | default, for example "s***@example.com". Give the class of your own
    | PeopleDirectory to show avatars, phone numbers or profile links.
    |
    */

    'people' => [
        'directory' => null,
        'model' => null,
        'name' => 'name',
        'contact' => 'email',
        'mask_contact' => true,
        // Searches one person may run per minute when adding someone.
        'searches_per_minute' => 30,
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
    | How the page's messages are shown: 'toast' uses the package's own
    | toast (and sends the browser event "access-center-notify"), 'mary' uses
    | MaryUI's toast, null shows nothing, or give the class of your own
    | Zarbinco\AccessCenter\Contracts\Notifier.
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
    | Extra icons
    |--------------------------------------------------------------------------
    |
    | Icons to offer besides the built-in Heroicons, by name: the path of an
    | SVG file, or 'blade:<icon name>' when your app uses blade-icons.
    |
    |     'forklift' => resource_path('svg/forklift.svg'),
    |     'truck-fast' => 'blade:fas-truck-fast',
    |
    */

    'icons' => [],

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
