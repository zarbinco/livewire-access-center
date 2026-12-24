# Configuration

Publish the file with `php artisan vendor:publish --tag=access-center-config`
(the install command does this for you). Every key is optional; this page lists them with their defaults.

Settings work in three layers:

1. **Features** decide what exists in your app at all. A feature that is turned off is hidden in the page, refused on the server and refused by the PHP API.
2. **Abilities** are Laravel gates that decide who may use each enabled feature.
3. **Guardrails** always apply and cannot be turned off.

## Page route

| Key | Default | Meaning |
| --- | --- | --- |
| `path` | `env('ACCESS_CENTER_PATH', 'access')` | Where the page is served. `null` registers no page route, for when you place `<livewire:access-center::page />` in your own page. |
| `domain` | `env('ACCESS_CENTER_DOMAIN')` | Serve the page on this domain only. |
| `middleware` | `['web', 'auth']` | Middleware of the page route. The `can:` middleware for the `view` ability is always added. |
| `guard` | `null` | The guard whose roles and permissions the page manages. `null` uses `auth.defaults.guard`. |
| `after_self_lockout` | `'/'` | Where to send someone who removes their own access to the page. |

## Layout and look

| Key | Default | Meaning |
| --- | --- | --- |
| `layout` | `null` | `null` uses the package's own minimal layout. A string is a Blade layout component that outputs `{{ $slot }}`, such as `'components.layouts.admin'`. For a classic layout use `['extends' => 'layouts.admin', 'section' => 'content']`. |
| `theme` | `'auto'` | `'auto'` follows the operating system; `'light'` or `'dark'` force one; `'class'` is dark when `<html>` has the class `dark` (Tailwind's class-based dark mode, Flux). With daisyUI, the page takes the theme colours. |
| `font` | `null` | `null` keeps the package's own system font stack; `'inherit'` uses the font of your layout; any other value is a CSS font-family list, such as `'"Vazirmatn", sans-serif'`. The package loads no font files, so load the font in your layout. A value with anything other than names, quotes, commas and spaces is ignored, and the doctor warns about it. |
| `ui` | `'native'` | The kit that draws the controls: `'native'` (the package's own CSS), `'tailwind'` (Tailwind CSS v4 utilities) or `'mary'` (daisyUI 5 classes, like maryUI's components). `'tailwind'` and `'mary'` need the package's `resources/views` and `resources/ui` folders as `@source` in your Tailwind stylesheet, and your own layout. See [UI kits](../README.md#ui-kits). An unknown value uses `'native'`, and the doctor warns about it. |
| `ui_classes` | `[]` | Classes that replace a kit's classes for one element, keyed by its name in `resources/ui/<kit>.php`, such as `['button button-primary' => 'btn btn-sm btn-accent']`. Not used by the `native` kit. |
| `notifier` | `'toast'` | How messages such as "Changes applied." are shown: `'toast'` (the package's own toast, which also sends the browser event `access-center-notify` with `type` and `message`), `'mary'` (MaryUI's `toast()`), `null` for none, or the class of your own `Notifier`. |
| `assets_url` | `null` | `null` serves the CSS and JS through the package's own route. After `vendor:publish --tag=access-center-assets`, set the URL of the published folder, such as `'/vendor/access-center'`. |
| `rtl_locales` | `['ar', 'ckb', 'dv', 'fa', 'he', 'ku', 'ps', 'sd', 'ug', 'ur', 'yi']` | Locales shown right to left. |

## Features

All features are on by default, except permission editing and direct permissions.

| Key | Default | Controls |
| --- | --- | --- |
| `features.views.map`, `.matrix`, `.people` | on | Which views the page shows. The first enabled view opens by default. |
| `features.roles.create` | on | New roles, empty or starting from another role's permissions. |
| `features.roles.update` | on | Rename a role, change its label and description. |
| `features.roles.delete` | on | Delete roles that are not protected or super. |
| `features.roles.permissions` | on | Change which permissions a role has. |
| `features.roles.appearance` | on | Role colour and icon. |
| `features.permissions.create`, `.update`, `.delete` | **off** | Create, rename and delete permissions in the page. Leave off when your code checks permission names, because a rename breaks those checks. |
| `features.people.assign` | on | Give and take roles of people who already have access. |
| `features.people.add` | on | Give a first role or permission to someone who has none yet, and search for them. |
| `features.people.direct_permissions` | **off** | Grant permissions to a person outside their roles. |
| `features.sessions.online` | on | Show who is signed in now. Needs the `database` session driver; off by itself with any other driver. |
| `features.sessions.sign_out` | on | "Sign out everywhere" for a person. Needs the `database` session driver. |
| `features.findings` | on | The findings tile and panel, and your own finding checks. |
| `features.command_palette` | on | The Ctrl K search. |

Features can also be switched at runtime, for example in a service provider or a test:

```php
AccessCenter::features()->disable('roles.delete');
AccessCenter::features()->enable('people.direct_permissions');
AccessCenter::features()->enabled('roles.delete'); // false
```

## Abilities

```php
'abilities' => [
    'view' => 'access-center.view',
    'manage' => 'access-center.manage',
],
```

`view` opens the page. `manage` is used by every action that has no gate of its own. Give an action
its own gate by adding its feature key, for example `'people.assign' => 'access-center.assign'`.
See [Extending](extending.md#gates-for-single-actions) for the arguments each gate receives.

Instead of a gate name, give a list of permission or gate names, of which one is enough. The package then
defines a gate named `access-center.any.<action>` for it, which members of a super role also pass, so you
don't have to write gates of your own:

```php
'abilities' => [
    'view' => ['users.view', 'roles.manage'],
    'manage' => ['roles.manage'],
    'people.assign' => ['users.update', 'roles.manage'],
],
```

A single string is always a gate name. To use one permission, give it as a list: `['roles.manage']`.

When your app has not defined the `view` and `manage` gates, the package defines them: members of a super role
pass, everyone else is refused. The install command publishes a provider where you define your own.

## Roles

| Key | Default | Meaning |
| --- | --- | --- |
| `roles.super` | `['super-admin']` | Super roles. They hold every permission, keep it, at least one person must keep one, and only their members can give or take one. |
| `roles.protected` | `[]` | Roles your code checks by name. They cannot be renamed or deleted, and their names cannot be taken. Super roles are always protected. |
| `roles.colors` | 12 colours | The swatches offered next to the colour picker, as hex values. |
| `roles.icons` | `null` | Icon names offered for roles. `null` offers every built-in icon. |
| `icons` | `[]` | Extra icons by name: the path of an SVG file, or `'blade:<name>'` when your app uses blade-icons. |
| `role_details.store` | `null` | Where role labels, descriptions, colours and icons are kept. `null` uses the package's own table; or give the class of your own `RoleDetailsStore`. |
| `role_details.table` | `'access_center_roles'` | The package's own table. |
| `label_columns.roles` | `null` | A column of the roles table that already holds a display name, such as `'title'`. Role labels are then read from it and saved to it (keep it nullable); the description, colour and icon stay in the role details store. |
| `label_columns.permissions` | `null` | A column of the permissions table that holds a display name. A label found there wins over the label from the catalog. The page does not edit permission labels. |

## Permissions

| Key | Default | Meaning |
| --- | --- | --- |
| `catalog` | `null` | Where permission labels, groups, descriptions and requirements come from: `null` or `'database'` (names from the database, grouped by the part before the first dot), `'config'` (the `permissions` list), a string-backed enum class, or the class of your own `PermissionCatalog`. |
| `permissions` | `[]` | Details by permission name, with optional `label`, `group`, `description`, `requires` and `sensitive`. Labels and descriptions may be translation keys. With the `'config'` catalog this is the full list of permissions. With the default `'database'` catalog it adds details to the permissions it names, so you describe only the ones that need it. |
| `groups` | `[]` | Names of permission groups by key (the part before the first dot, or the `group` of an entry), such as `['posts' => 'Posts']`. Named groups are shown first, in this order. Names may be translation keys. |

```php
'catalog' => 'config',

'permissions' => [
    'posts.view' => ['label' => 'See posts', 'group' => 'Posts'],
    'posts.publish' => [
        'label' => 'Publish posts',
        'group' => 'Posts',
        'description' => 'Make a post visible to everyone.',
        'requires' => ['posts.view', ['posts.update', 'posts.create']], // posts.view, and one of the two
        'sensitive' => true,
    ],
],
```

With the default database catalog, describe only what needs it:

```php
'permissions' => [
    'posts.publish' => ['requires' => ['posts.view'], 'sensitive' => true],
],

'groups' => [
    'posts' => 'permission-groups.posts', // a translation key
],
```

`requires` lists what a permission needs to be useful; the page warns when a role lacks it and offers to
add it. `sensitive` permissions are called out in Review.

## People

| Key | Default | Meaning |
| --- | --- | --- |
| `people.directory` | `null` | `null` uses the guard's user model; or the class of your own `PeopleDirectory`, for avatars, phone numbers or profile links. |
| `people.model` | `null` | The user model. `null` uses the model of the guard's user provider. |
| `people.name` | `'name'` | Column with the person's name. |
| `people.contact` | `'email'` | Column shown under the name, or `null` for none. |
| `people.mask_contact` | `true` | Show contact details masked, such as `s***@example.com`. A masked contact is found in search only when the whole of it is typed. |
| `people.searches_per_minute` | `30` | How many people searches one viewer may run each minute when adding someone. |

## Findings

| Key | Default | Meaning |
| --- | --- | --- |
| `findings.super_people_max` | `3` | Warn when more people than this hold a super role. `0` turns the warning off. |
| `findings.checks` | `[]` | Classes that implement `FindingCheck`, shown with the built-in findings. See [Extending](extending.md#findings-of-your-own). |
