# Livewire Access Center

A roles and permissions admin page for Laravel apps that use
[spatie/laravel-permission](https://github.com/spatie/laravel-permission), built with Livewire.

> **Status:** 0.x, early releases. The API and configuration may still change before 1.0; breaking changes are listed in the [changelog](CHANGELOG.md).

![The Matrix view: roles across, permissions down](docs/images/matrix.png)

## What it does

- **One page, three views.** A **Map** of people, roles and permissions with lines between what is linked, a **Matrix** of roles × permissions, and a **People** list. Panels open for a role, a permission and a person.
- **Roles.** Create, rename and delete roles, change their permissions, and give each one a label, description, colour and icon.
- **People.** Give and take roles, add someone who has no access yet, grant direct permissions (optional), and sign a person out everywhere.
- **Permissions.** Optionally create, rename and delete permissions in the page (off by default, for apps that define them in code).
- **Review before apply.** Every change is staged, listed in plain words with sensitive permissions called out, and saved in one database transaction that refuses stale data. Undo, discard, and a warning before leaving with unsaved changes.
- **Findings.** Points out roles missing permissions their permissions need (with a one-click fix), roles nobody has, permissions nobody is given, too many super admins, and checks of your own.
- **Ctrl K search** for roles, permissions, people and actions; full keyboard use; light and dark themes.
- **Safe by default.** Every feature can be turned off, every action checks its own Laravel gate on the server, and guardrails always apply: someone keeps a super role, super roles keep every permission, and protected roles keep their names.
- **Any language.** English by default, every text in language files, right-to-left layout supported (a Persian translation ships with the package).
- **Nothing to build, or your own look.** The page brings its own CSS and uses the Alpine.js that ships with Livewire, so it works without Tailwind. Apps with Tailwind CSS v4 can draw the controls with Tailwind utilities, or with daisyUI classes like maryUI's components (see [UI kits](#ui-kits)).

| Map | People | Findings |
| --- | --- | --- |
| ![Map view](docs/images/map.png) | ![A person's panel](docs/images/person.png) | ![Findings panel](docs/images/findings.png) |

## Requirements

| Dependency | Version |
| --- | --- |
| PHP | 8.4 or later |
| Laravel | 13 or later |
| Livewire | 4.3 or later |
| spatie/laravel-permission | 7 or 8 |

The page sits behind your app's sign-in (the `auth` middleware), so the app needs one, such as a
Laravel starter kit.

## Installation

```bash
composer require zarbinco/livewire-access-center
php artisan access-center:install
```

`access-center:install` publishes `config/access-center.php` and `app/Providers/AccessCenterServiceProvider.php`
(registered in `bootstrap/providers.php`), offers to publish spatie's migration when its tables are missing,
and runs the migrations.

If your user model does not use spatie's `HasRoles` trait yet, add it:

```php
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasRoles;
    // ...
}
```

Give yourself the super role, for example in `php artisan tinker`:

```php
Spatie\Permission\Models\Role::findOrCreate('super-admin');
App\Models\User::where('email', 'you@example.com')->first()->assignRole('super-admin');
```

Then check the setup, which says what to fix if anything is missing, and open `/access`:

```bash
php artisan access-center:doctor
```

Who may open the page is decided by two gates in the published provider. By default,
only members of a super role pass them:

```php
// app/Providers/AccessCenterServiceProvider.php
Gate::define('access-center.view', fn (User $user): bool => $user->hasRole(['super-admin', 'support']));
Gate::define('access-center.manage', fn (User $user): bool => $user->hasRole('super-admin'));
```

People who pass `view` but not `manage` see a read-only page.

### First steps

1. Name your super roles in `config/access-center.php` (`roles.super`, default `['super-admin']`). They always hold every permission; give them that in your app too, for example with `Gate::before(fn ($user) => $user->hasRole('super-admin') ?: null);` in a service provider.
2. If your code checks role names, list those roles in `roles.protected` so nobody renames or deletes them.
3. If your permissions are defined in code, describe them in the config or an enum (see [the permission catalog](docs/extending.md#permission-catalog)) and create the missing ones with `php artisan access-center:sync`.
4. Turn off what your app does not want, under `features`. Permission editing and direct permissions are off by default.

## Placing the page in your admin

The page opens in its own minimal layout. To show it inside your admin layout, set `layout` in
`config/access-center.php` to a Blade layout that outputs `{{ $slot }}`, or to
`['extends' => 'layouts.admin', 'section' => 'content']` for a classic `@yield` layout.
In an app made from Laravel's Livewire starter kit, that is:

```php
'layout' => 'layouts.app',
'theme' => 'class', // dark when <html> has the class "dark", as Flux and Tailwind set it
```

You can also put the component in any page and set `path` to `null`:

```blade
<livewire:access-center::page />
```

Other pages can link straight to a view, a person or a role:
`/access?view=people&person=12`, `/access?role=3`.

## UI kits

The page's layout always comes from the package's own CSS. Its controls (buttons, fields, switches,
badges, tabs, tiles and alerts) are drawn by one of three kits, set with `ui` in `config/access-center.php`:

| Kit | Controls | Needs |
| --- | --- | --- |
| `native` (default) | The package's own CSS | Nothing |
| `tailwind` | Tailwind CSS utilities, for apps such as the Laravel starter kits with Flux | Tailwind CSS v4 |
| `mary` | daisyUI 5 classes, the ones maryUI's components render, so the controls take your daisyUI theme | Tailwind CSS v4 and daisyUI 5 |

`tailwind` and `mary` are compiled by your app's build, so the stylesheet that loads Tailwind needs the
package's views as sources (the paths are relative to that stylesheet):

```css
@source '../../vendor/zarbinco/livewire-access-center/resources/views';
@source '../../vendor/zarbinco/livewire-access-center/resources/ui';
```

`access-center:install` asks for the kit when your app builds Tailwind CSS v4 and adds these lines for you,
also when the stylesheet is a Sass file under `resources/sass`. Then run `npm run build`, and show the page in
your own layout (`layout`, or `path` set to `null`), since the package's own layout loads no Tailwind build.
`php artisan access-center:doctor` checks all of this.

To change the classes of one element, name it in `ui_classes` as it is named in the kit's file
(`resources/ui/mary.php` or `resources/ui/tailwind.php`), and add the file with your classes to `@source` too:

```php
'ui' => 'mary',
'ui_classes' => [
    'button button-primary' => 'btn btn-sm btn-accent',
],
```

To use your layout's font, set `'font' => 'inherit'`.

## Documentation

- [Configuration](docs/configuration.md): every setting, with its default.
- [Extending](docs/extending.md): your own permission catalog, people directory, role details store, notifier, findings and icons; gates for single actions; the PHP API and events.

## Changing access in PHP

Everything the page does is also available in PHP, for scripts, seeders and tests. Each change checks its
feature and its gate for the person who makes it, the guardrails always apply, and nothing is saved
unless everything succeeds.

```php
use Zarbinco\AccessCenter\Facades\AccessCenter;

$snapshot = AccessCenter::snapshot();   // roles, permissions, people and a fingerprint

$result = AccessCenter::changes()
    ->basedOn($snapshot->fingerprint)   // optional: refuse if anything changed since
    ->createRole('auditor', ['reports.view'], label: 'Auditors', color: '#0f766e', icon: 'chart-bar')
    ->assignRole($user, 'auditor')
    ->apply($admin);                    // or apply() as the signed-in user

AccessCenter::signOutEverywhere($user, $admin);   // needs the database session driver
```

Listen to `Zarbinco\AccessCenter\Events\AccessChanged` to keep an audit log: it carries the actor and
every change that was applied. See [Extending](docs/extending.md#php-api-and-events) for the full list.

## Front-end assets

The page's CSS and JS are served by the package, so there is nothing to build or publish.
To serve them as static files instead, for example from a CDN, publish them and set `assets_url`:

```bash
php artisan vendor:publish --tag=access-center-assets
```

## Translations

```bash
php artisan vendor:publish --tag=access-center-translations
```

Then edit or add files under `lang/vendor/access-center`. Locales listed in `rtl_locales` are shown right to left.

## Development

```bash
composer install
composer test      # Pest
composer analyse   # Larastan, level 8
composer lint      # Pint
composer serve     # demo app at http://localhost:8000

npm install
npm run build      # rebuilds resources/dist from resources/js and resources/css
npm test           # JS tests
```

See [CONTRIBUTING.md](CONTRIBUTING.md). Report security issues as described in [SECURITY.md](SECURITY.md).

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

The MIT License (MIT). See [LICENSE.md](LICENSE.md). Role icons are [Heroicons](https://heroicons.com) (MIT).
