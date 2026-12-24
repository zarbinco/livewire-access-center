# Changelog

All notable changes to `zarbinco/livewire-access-center` are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the
package uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.2.0] - 2026-12-24

### Added

- UI kits: `ui` decides how the page's controls (buttons, fields, switches, badges, tabs, tiles and alerts) are drawn. `'native'` keeps the package's own CSS, `'tailwind'` uses Tailwind CSS v4 utilities (for apps such as the Laravel starter kits with Flux), and `'mary'` uses daisyUI 5 classes, the ones maryUI's components render, so the controls take the app's daisyUI theme. The layout always comes from the package's own CSS. `ui_classes` replaces the classes of single elements.
- `access-center:install` asks for the UI kit when the app builds Tailwind CSS v4, suggests `mary` when the stylesheet uses daisyUI, and adds the package's views to the `@source` lines of the app's Tailwind stylesheet, also a Sass entry under `resources/sass`. `access-center:doctor` checks the kit, the `@source` lines, daisyUI for `mary` and the layout.
- `font`: `null` keeps the package's system font stack, `'inherit'` uses the layout's font, and any other value is a CSS font-family list. The doctor warns about a value it cannot use.
- `label_columns`: read role and permission labels from a column of spatie's own tables, such as `title`, and save role labels there, for apps that already keep display names in those tables.
- `groups`: names for permission groups (translation keys allowed). Named groups come first in the page, in the order given.
- An ability in `abilities` may be a list of permission or gate names, of which one is enough, such as `'view' => ['users.view', 'roles.manage']`. Holders of a super role always pass. The doctor lists them and warns about names that are neither a gate nor a permission.

### Changed

- The default `'database'` catalog now takes details (label, group, description, requirements, sensitive) from the `permissions` config for the permissions listed there, so an app describes only the permissions that need it. The database still decides which permissions exist.
- With the native kit, the page's main colour also follows Tailwind's `--color-accent` (Flux) when there is no daisyUI `--color-primary`.

### Fixed

- Dialogs stay centred in apps whose CSS resets the margins of every element, such as Tailwind's preflight.

## [0.1.0] - 2026-12-24

First release.

### Added

- Package skeleton: service provider, configuration file, feature switches and English and Persian language files.
- The Access Center page at `/access` (configurable, or none), as a Livewire component that can also be placed in any page: `<livewire:access-center::page />`. It opens in the package's own layout, an app layout component or a classic `@yield` layout.
- Default `access-center.view` and `access-center.manage` gates for members of the super roles, defined only when the app has not defined them. People who may view but not manage see a read-only page.
- The page's own CSS and JS, built into `resources/dist` and served by the package with long-lived cache headers, so apps need no Node build and no publish step. They can still be published and served as static files (`assets_url`). Light and dark themes, daisyUI colours when present, right-to-left layout, keyboard navigation between the view tabs.
- Plug-in points with defaults: a permission catalog (database names, the config, an enum, or your own class), a people directory (the guard's user model with masked contact details), and a store for role labels, descriptions, colours and icons (the package's own `access_center_roles` table, created by a migration that runs automatically).
- About 50 Heroicons to choose from for roles, plus icons the app adds as SVG files or blade-icons names; preset role colours in config.
- `AccessCenter::snapshot()`: roles with their details, kind, permissions and members; the guard's permissions as the catalog describes them; and the people who hold a role or a direct permission, with who is online when sessions are stored in the database. A fingerprint identifies the exact state.
- `AccessCenter::apply()` and the `AccessCenter::changes()` builder: create, rename and delete roles, change their permissions, label, description, colour and icon; create, rename and delete permissions (off by default); give and remove roles; add people who have no access yet; grant and revoke direct permissions (off by default). One transaction with locked rows and an optional fingerprint check; each action checks its feature and its gate, with the role, permission or person passed to the gate.
- Guardrails that always apply: someone keeps a super role, super roles keep their permissions, only super role holders give or take a super role, protected roles keep their names, and their names cannot be taken.
- `AccessChanged` event with every applied change, for audit logs, and `ChangeResult::$actorLostAccess` for people who removed their own access.
- `AccessCenter::signOutEverywhere()`: ends a person's database sessions and replaces their remember-me token, and fires `SessionsEnded`.
- `php artisan access-center:install` publishes the config and an `AccessCenterServiceProvider` with the gates, offers to publish spatie's migration when its tables are missing, and runs the migrations.
- `php artisan access-center:doctor` checks the spatie tables, teams mode, guard, people model, role details table, super and protected roles, gates, sessions, catalog, page route, layout and icons, and explains what to fix.
- `php artisan access-center:sync` creates the permissions the catalog defines but the database lacks (`--dry-run` lists them first). It never deletes or renames anything.
- The Matrix view: roles across, permissions down, in the catalog's groups, with each role's colour, icon (or first letter), people and permission count; super roles shown as holding every permission; sensitive permissions and unmet requirements marked; sticky headers and arrow-key movement between cells. The page's texts come from the `ui` part of the language file, with plural forms and numbers in the page's language.
- Staged editing in the page: click a matrix cell to give or take a permission, open a role to change its name, label, description, permissions, colour and icon or delete it, and add new roles (empty or starting from another role's permissions). Nothing is saved until the changes are applied; a bar counts them, with undo (also Ctrl or Cmd + Z) and discard. Only actions the viewer may take are offered.
- Review and Apply: the staged changes listed in words, with sensitive permissions called out, applied in one request. Errors keep the dialog open; when someone else changed access meanwhile, the page offers to keep the staged changes on top of theirs or to drop them. People who remove their own access are sent to `after_self_lockout`. The page warns before leaving with unapplied changes, also on `wire:navigate`.
- Notifiers for the page's messages: the package's own toast (browser event `access-center-notify`), MaryUI's toast, none, or your own `Zarbinco\AccessCenter\Contracts\Notifier`.
- Permission panel: open a permission from the matrix to see what it needs, which roles have it (with switches) and who holds it directly. When permission editing is switched on, it also creates, renames and deletes permissions; renames carry over to every role and person in the staged changes.
- The People view: everyone with a role or a direct permission, searchable by name or contact and filtered by role. A person's panel shows their roles as switches, direct permissions when that feature is on, and what they can do with where each permission comes from; "Remove all access" stages taking everything the viewer may take. Review also warns about sensitive permissions that come with a new role.
- "Add someone" finds people who have no access yet (by name, or by their whole email address when contact details are masked) and opens their panel; a role's panel adds people to the role and takes it from its members. Search results never spell out a masked contact detail, and each viewer may search `people.searches_per_minute` times a minute (30 by default).
- "Sign out everywhere" in the person panel, after a confirm: ends the person's sessions on every device at once (people who sign themselves out stay signed in on the current device) and reports how many ended through the notifier.
- The Map view: people, roles and permissions side by side. Pointing at or opening one lights what it is linked to and draws lines to it (dashed for direct permissions); super roles light every permission without a line to each. Narrow screens stack the columns without lines.
- Findings: a tile and a panel that point out roles missing permissions their permissions need (with a one-step fix), roles nobody has, roles that give nothing, direct permissions, permissions nobody is given, and more people with a super role than `findings.super_people_max`. They follow the staged changes. Apps add their own checks as `Zarbinco\AccessCenter\Contracts\FindingCheck` classes, in `findings.checks` or with `AccessCenter::findings()`; `AccessCenter::checkFindings()` runs them.
- Ctrl K (Cmd K on a Mac) search, also from a Search button: finds roles and permissions by label or name, people by name or contact, and actions the viewer may take (switch view, findings, new role, new permission, add someone, review, undo). Arrow keys move, Enter opens.
- The address can open a person or a role (`?person=5`, `?role=2`), so other pages of the app can link to them.
- Names and labels in right-to-left texts are isolated, so left-to-right names keep their place.
- `theme` may be `'class'`: dark when `<html>` has the class `dark`, as Flux and Tailwind's class-based dark mode set it.
- Documentation: a README that takes a new app from install to a working page, a guide to every configuration key (`docs/configuration.md`), a guide to plugging in your own catalog, people directory, role details store, notifier, findings, icons and gates, with the PHP API and events (`docs/extending.md`), a security policy and a contributing guide.

[Unreleased]: https://github.com/zarbinco/livewire-access-center/compare/v0.2.0...HEAD
[0.2.0]: https://github.com/zarbinco/livewire-access-center/compare/0.1.0...v0.2.0
[0.1.0]: https://github.com/zarbinco/livewire-access-center/releases/tag/0.1.0
