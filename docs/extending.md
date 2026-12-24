# Extending

The package asks your app a few questions through small interfaces. Each has a default that works
without any code; replace one when your app needs something else.

| Plug-in point | Default | Replace it when |
| --- | --- | --- |
| [Permission catalog](#permission-catalog) | Names from the database, grouped by the first part of the name | Labels, groups and requirements live in the config, an enum or elsewhere |
| [People directory](#people-directory) | The guard's user model, with name and masked email | People have avatars, phone numbers or profile pages |
| [Role details store](#role-details-store) | The package's `access_center_roles` table | Labels, colours and icons should live in a settings package or on the roles table |
| [Notifier](#notifier) | The package's own toast | Your panel uses another toast system |
| [Findings](#findings-of-your-own) | Built-in findings only | Your app has rules of its own |
| [Icons](#icons) | About 50 Heroicons | You want icons of your own |
| [Gates](#gates-for-single-actions) | One `manage` gate | Different people may do different actions |

Register a replacement in the config, or in a service provider such as the published
`AccessCenterServiceProvider`:

```php
use Zarbinco\AccessCenter\Facades\AccessCenter;

AccessCenter::catalog(App\Enums\PermissionName::class);
AccessCenter::people(App\AccessCenter\StaffDirectory::class);
AccessCenter::roleDetails(App\AccessCenter\SettingsRoleDetails::class);
AccessCenter::findings([App\AccessCenter\DriversNeedVerifiedId::class]);
```

## Permission catalog

### From an enum

A string-backed enum whose cases name your permissions can describe them too. Implement
`DescribesPermission` and use the `HasPermissionDetails` trait for defaults, then override what you need:

```php
use Zarbinco\AccessCenter\Concerns\HasPermissionDetails;
use Zarbinco\AccessCenter\Contracts\DescribesPermission;

enum PermissionName: string implements DescribesPermission
{
    use HasPermissionDetails;

    case PostsView = 'posts.view';
    case PostsPublish = 'posts.publish';

    public function label(): string
    {
        return __('permissions.'.$this->value);
    }

    public function requires(): array
    {
        return match ($this) {
            self::PostsPublish => [self::PostsView],
            default => [],
        };
    }

    public function sensitive(): bool
    {
        return $this === self::PostsPublish;
    }
}
```

Set `'catalog' => App\Enums\PermissionName::class` or call `AccessCenter::catalog(...)`.
`php artisan access-center:sync` creates every case the database lacks. It never deletes or renames anything.

### Your own catalog

```php
use Zarbinco\AccessCenter\Contracts\PermissionCatalog;
use Zarbinco\AccessCenter\Data\PermissionDefinition;

final class DatabaseDescriptions implements PermissionCatalog
{
    public function describe(array $names): array
    {
        $rows = PermissionText::whereIn('name', $names)->get()->keyBy('name');

        return collect($names)->mapWithKeys(fn (string $name) => [$name => $rows->has($name)
            ? new PermissionDefinition($name, $rows[$name]->label, $rows[$name]->group, $rows[$name]->description)
            : PermissionDefinition::fromName($name)])->all();
    }

    public function defined(): array
    {
        return []; // names your code defines, for access-center:sync
    }
}
```

`PermissionDefinition` takes `name`, `label`, `group`, `description`, `requires` (names, or lists of names
of which one is enough) and `sensitive`.

## People directory

```php
use Zarbinco\AccessCenter\Contracts\PeopleDirectory;
use Zarbinco\AccessCenter\Data\Person;

final class StaffDirectory implements PeopleDirectory
{
    public function model(): string
    {
        return User::class;
    }

    public function find(array $ids): array
    {
        return User::whereKey($ids)->get()
            ->mapWithKeys(fn (User $user) => [$user->id => $this->person($user)])
            ->all();
    }

    public function search(string $term, int $limit = 8): array
    {
        return User::where('name', 'like', '%'.$term.'%')->limit($limit)->get()
            ->map(fn (User $user) => $this->person($user))
            ->all();
    }

    private function person(User $user): Person
    {
        return new Person(
            id: $user->id,
            name: $user->name,
            contact: $user->phone,       // shown as given: mask it yourself if needed
            avatar: $user->avatar_url,   // http(s) or a path on your site
            url: route('admin.users.show', $user),
        );
    }
}
```

Set it as `people.directory` or with `AccessCenter::people(...)`. `search()` is used by "Add someone". Keep it from revealing what the page hides: the default directory finds a
masked contact only by the whole of it.

## Role details store

The roles table holds only a name, so labels, descriptions, colours and icons are kept apart. To keep them
somewhere else, implement `RoleDetailsStore` with `get(array $roleIds)`, `put(array $details)` and
`forget(array $roleIds)`, working with `Zarbinco\AccessCenter\Data\RoleDetails` (`label`, `description`,
`color`, `icon`). Set it as `role_details.store` or with `AccessCenter::roleDetails(...)`.

## Notifier

```php
use Livewire\Component;
use Zarbinco\AccessCenter\Contracts\Notifier;

final class FluxNotifier implements Notifier
{
    public function notify(Component $page, string $type, string $message): void
    {
        $page->js('window.Flux?.toast('.json_encode(['text' => $message, 'variant' => $type]).')');
    }
}
```

Set `'notifier' => App\AccessCenter\FluxNotifier::class`. Only success messages, such as "Changes applied.",
go through the notifier; errors stay in the dialog where they happened.

## Findings of your own

```php
use Zarbinco\AccessCenter\Contracts\FindingCheck;
use Zarbinco\AccessCenter\Data\Finding;
use Zarbinco\AccessCenter\Data\Snapshot;

final class DriversNeedVerifiedId implements FindingCheck
{
    public function findings(Snapshot $snapshot): iterable
    {
        $drivers = $snapshot->roleNamed('driver');

        if ($drivers === null) {
            return;
        }

        foreach (User::whereKey($drivers['members'])->whereNull('id_verified_at')->get() as $user) {
            yield Finding::warning("unverified-driver:{$user->id}", __(':name drives without a verified ID.', ['name' => $user->name]))
                ->forPerson($user->id);
        }
    }
}
```

List the class in `findings.checks` or register it with `AccessCenter::findings([...])`. Checks run on the
saved state when the page opens and after changes are applied; the built-in findings follow the staged
changes in the page. A finding can point at one role (`forRole`), person (`forPerson`) or permission
(`forPermission`), which the page then opens. `AccessCenter::checkFindings()` runs your checks from PHP.

## Icons

```php
'icons' => [
    'forklift' => resource_path('svg/forklift.svg'),
    'truck-fast' => 'blade:fas-truck-fast', // needs blade-icons
],
'roles' => ['icons' => null], // or a list of names to offer
```

Icon files are placed in the page as they are, so use SVG files you trust. People who choose a role's icon can only pick a name from `roles.icons` (the built-in role icons when it is `null`) or from your extra icons; any other name is refused.

## Gates for single actions

Every action checks the gate named for its feature key under `abilities`, or `manage` when none is named.
The gate receives the thing the action is about:

| Action | Gate arguments |
| --- | --- |
| `roles.create`, `permissions.create` | none |
| `roles.update`, `roles.delete`, `roles.permissions`, `roles.appearance` | the role |
| `permissions.update`, `permissions.delete` | the permission |
| `people.add` | the person |
| `people.assign` | the person, the role |
| `people.direct_permissions` | the person, the permission |
| `sessions.sign_out` | the person |

```php
// config/access-center.php
'abilities' => [
    'view' => 'access-center.view',
    'manage' => 'access-center.manage',
    'people.assign' => 'access-center.assign',
],

// a service provider
Gate::define('access-center.assign', fn (User $user, User $person, Role $role): bool =>
    $user->hasRole('support') && ! in_array($role->name, ['super-admin', 'finance'], true));
```

The page shows actions whose gate needs arguments as allowed and checks them again, with their arguments,
when changes are applied.

## PHP API and events

```php
use Zarbinco\AccessCenter\Facades\AccessCenter;

AccessCenter::snapshot($viewer = null);           // roles, permissions, people, fingerprint
AccessCenter::changes()                           // a change set builder
    ->basedOn($fingerprint)
    ->createRole('auditor', ['reports.view'], label: 'Auditors', description: null, color: '#0f766e', icon: 'chart-bar')
    ->updateRole($role, name: null, permissions: null, label: '', description: null, color: null, icon: null) // '' clears
    ->deleteRole($role)
    ->createPermission('reports.export')
    ->renamePermission('reports.export', 'reports.download')
    ->deletePermission('reports.download')
    ->assignRole($person, 'auditor', 'editor')
    ->removeRole($person, 'editor')
    ->givePermission($person, 'reports.view')
    ->revokePermission($person, 'reports.view')
    ->apply($actor = null);                       // ChangeResult
AccessCenter::apply($changeSetArray, $actor);     // the same, from an array (see Changes\ChangeSet)
AccessCenter::signOutEverywhere($person, $actor); // number of sessions ended
```

Roles, permissions and people may be given as models, ids or names (roles and permissions) or enum cases
(permissions). A change set is applied in one transaction with its rows locked; it throws
`ValidationException`, `StaleSnapshotException`, `GuardrailException`, `FeatureDisabledException` or
`AuthorizationException` and saves nothing when any part fails.

Events:

- `Zarbinco\AccessCenter\Events\AccessChanged`: `actor`, `guard`, and `changes`, a list of `AppliedChange`
  (`action`, `subject`, `id`, `name`, `details`). Actions are `role.created`, `role.renamed`, `role.updated`,
  `role.permissions_changed`, `role.deleted`, `permission.created`, `permission.renamed`, `permission.deleted`,
  `person.roles_changed` and `person.permissions_changed`.
- `Zarbinco\AccessCenter\Events\SessionsEnded`: `actor`, `person`, `sessions`.

```php
Event::listen(AccessChanged::class, function (AccessChanged $event): void {
    foreach ($event->changes as $change) {
        activity()->causedBy($event->actor)->withProperties($change->toArray())->log($change->action);
    }
});
```
