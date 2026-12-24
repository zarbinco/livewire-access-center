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
php artisan vendor:publish --tag=access-center-config
```

The page is then at `/access` for anyone who passes the `access-center.view` gate.
By default, only members of the `super-admin` role pass it. Define the gates yourself to change that:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('access-center.view', fn ($user) => $user->hasRole(['super-admin', 'support']));
Gate::define('access-center.manage', fn ($user) => $user->hasRole('super-admin'));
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
