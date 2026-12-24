# Livewire Access Center

A roles and permissions admin page for Laravel apps that use
[spatie/laravel-permission](https://github.com/spatie/laravel-permission), built with Livewire.

> **Status:** under development, not released yet. The API and configuration may still change.

## What it does

- One page with three views: a map of people, roles and permissions, a roles × permissions matrix, and a people list.
- Create, rename and delete roles, change their permissions, and give each role a colour and an icon.
- Give and remove roles, with every change staged and reviewed before it is applied in one database transaction.
- Every feature can be turned off in config, and every action checks its own Laravel gate.
- English by default, every text in language files, right-to-left languages supported (a Persian translation ships with the package).
- No front-end build in your app: the page brings its own CSS and uses the Alpine.js that ships with Livewire.

## Requirements

| Dependency | Version |
| --- | --- |
| PHP | 8.4 or later |
| Laravel | 13 or later |
| Livewire | 4 or later |
| spatie/laravel-permission | 7 or 8 |

## Installation

```bash
composer require zarbinco/livewire-access-center
php artisan access-center:install   # config, app/Providers/AccessCenterServiceProvider.php, migration
php artisan access-center:doctor    # checks the setup and says what to fix
```

The page is then at `/access` for anyone who passes the `access-center.view` gate.
The gates live in the published `AccessCenterServiceProvider`; by default only people with
a super role (`super-admin`) pass them. Change them to fit your app:

```php
Gate::define('access-center.view', fn ($user) => $user->hasRole(['super-admin', 'support']));
Gate::define('access-center.manage', fn ($user) => $user->hasRole('super-admin'));
```

When your permissions are defined in code (in config or in an enum catalog), create the ones
the database lacks with:

```bash
php artisan access-center:sync --dry-run
php artisan access-center:sync
```

## Configuration

See [`config/access-center.php`](config/access-center.php). Settings work in three layers:

1. **Features** decide what exists in your app at all. A feature that is turned off is hidden in the page and refused on the server.
2. **Abilities** are Laravel gates that decide who may use each enabled feature.
3. **Guardrails** always apply: at least one person keeps a super role, super roles keep every permission, and protected roles cannot be renamed or deleted.

```php
use Zarbinco\AccessCenter\Facades\AccessCenter;

AccessCenter::features()->disable('roles.delete');
AccessCenter::features()->enabled('people.assign'); // true
```

## Changing access in PHP

Everything the page does is also available in PHP, for scripts and tests. Each change checks its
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

Listen to `Zarbinco\AccessCenter\Events\AccessChanged` to keep an audit log: it carries the actor
and every change that was applied.

## Front-end assets

The page brings its own CSS and JS. They are served by the package, so there is nothing to build or publish.
To serve them as static files instead, for example from a CDN:

```bash
php artisan vendor:publish --tag=access-center-assets
```

and set `assets_url` in `config/access-center.php` to the URL of the published folder.

## Translations

```bash
php artisan vendor:publish --tag=access-center-translations
```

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

## License

The MIT License (MIT). See [LICENSE.md](LICENSE.md).
