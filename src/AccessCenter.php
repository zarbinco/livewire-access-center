<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter;

use BackedEnum;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Zarbinco\AccessCenter\Catalogs\ConfigCatalog;
use Zarbinco\AccessCenter\Catalogs\DatabaseCatalog;
use Zarbinco\AccessCenter\Catalogs\EnumCatalog;
use Zarbinco\AccessCenter\Changes\ChangeService;
use Zarbinco\AccessCenter\Changes\ChangeSet;
use Zarbinco\AccessCenter\Contracts\FindingCheck;
use Zarbinco\AccessCenter\Contracts\Notifier;
use Zarbinco\AccessCenter\Contracts\PeopleDirectory;
use Zarbinco\AccessCenter\Contracts\PermissionCatalog;
use Zarbinco\AccessCenter\Contracts\RoleDetailsStore;
use Zarbinco\AccessCenter\Data\ChangeResult;
use Zarbinco\AccessCenter\Data\Finding;
use Zarbinco\AccessCenter\Data\Snapshot;
use Zarbinco\AccessCenter\Exceptions\FeatureDisabledException;
use Zarbinco\AccessCenter\Exceptions\GuardrailException;
use Zarbinco\AccessCenter\Exceptions\InvalidConfigurationException;
use Zarbinco\AccessCenter\Exceptions\StaleSnapshotException;
use Zarbinco\AccessCenter\Notifiers\MaryNotifier;
use Zarbinco\AccessCenter\Notifiers\SilentNotifier;
use Zarbinco\AccessCenter\Notifiers\ToastNotifier;
use Zarbinco\AccessCenter\People\EloquentPeopleDirectory;
use Zarbinco\AccessCenter\Roles\DatabaseRoleDetailsStore;
use Zarbinco\AccessCenter\Roles\LabelColumnRoleDetailsStore;
use Zarbinco\AccessCenter\Snapshot\SnapshotReader;
use Zarbinco\AccessCenter\Support\Features;
use Zarbinco\AccessCenter\Support\Icons;
use Zarbinco\AccessCenter\Support\PermissionTables;

/**
 * Entry point of the package, also reachable through the AccessCenter facade.
 */
final class AccessCenter
{
    private PermissionCatalog|string|null $catalog = null;

    private PeopleDirectory|string|null $people = null;

    private RoleDetailsStore|string|null $roleDetails = null;

    /** @var list<FindingCheck|string> */
    private array $findingChecks = [];

    public function __construct(
        private readonly Container $container,
        private readonly Repository $config,
        private readonly Features $features,
    ) {}

    public function features(): Features
    {
        return $this->features;
    }

    public function icons(): Icons
    {
        return $this->container->make(Icons::class);
    }

    /**
     * Use this catalog for permission labels, groups and descriptions: a
     * PermissionCatalog, its class name, or a string-backed enum class.
     */
    public function catalog(PermissionCatalog|string $catalog): self
    {
        $this->catalog = $catalog;

        return $this;
    }

    /**
     * Use this directory to find and show people: a PeopleDirectory or its class name.
     */
    public function people(PeopleDirectory|string $directory): self
    {
        $this->people = $directory;

        return $this;
    }

    /**
     * Keep role labels, descriptions, colours and icons in this store: a RoleDetailsStore or its class name.
     */
    public function roleDetails(RoleDetailsStore|string $store): self
    {
        $this->roleDetails = $store;

        return $this;
    }

    /**
     * Add checks of your own to the page's findings: FindingCheck instances
     * or their class names.
     *
     * @param  list<FindingCheck|string>  $checks
     */
    public function findings(array $checks): self
    {
        $this->findingChecks = [...$this->findingChecks, ...$checks];

        return $this;
    }

    /**
     * Run the app's own finding checks, from findings.checks in the config
     * and findings(), on a snapshot: the saved state when none is given.
     * The built-in findings are worked out in the page, on the staged state.
     *
     * @return list<Finding>
     */
    public function checkFindings(?Snapshot $snapshot = null): array
    {
        if (! $this->features->enabled('findings')) {
            return [];
        }

        $configured = $this->config->get('access-center.findings.checks', []);
        $checks = [...(is_array($configured) ? array_values($configured) : []), ...$this->findingChecks];

        if ($checks === []) {
            return [];
        }

        $snapshot ??= $this->snapshot();
        $findings = [];

        foreach ($checks as $check) {
            foreach ($this->make($check, FindingCheck::class, 'findings.checks')->findings($snapshot) as $finding) {
                $findings[$finding->key] = $finding;
            }
        }

        return array_values($findings);
    }

    /**
     * Read the roles, permissions and people of the managed guard. With a
     * viewer, the view ability is checked first.
     *
     * @throws AuthorizationException
     */
    public function snapshot(?Authenticatable $viewer = null): Snapshot
    {
        if ($viewer !== null) {
            $ability = $this->ability('view');
            $this->container->make(Gate::class)->forUser($viewer)->authorize($ability);
        }

        return $this->container->make(SnapshotReader::class)->read();
    }

    /**
     * Start a change set in PHP, for scripts and tests:
     *
     *     AccessCenter::changes()->createRole('auditor', ['reports.view'])->assignRole($user, 'auditor')->apply($admin);
     */
    public function changes(): ChangeSet
    {
        return $this->container->make(ChangeService::class)->changes();
    }

    /**
     * Apply a change set, as the given person or as the signed-in user.
     * Every change checks its feature and its gate, and the guardrails
     * always apply. Nothing is saved unless everything succeeds.
     *
     * @param  array<array-key, mixed>|ChangeSet  $changes
     *
     * @throws AuthorizationException when the actor may not do one of the changes
     * @throws FeatureDisabledException when a change needs a feature that is turned off
     * @throws ValidationException when the change set is malformed or names something unknown
     * @throws StaleSnapshotException when the fingerprint no longer matches
     * @throws GuardrailException when a change breaks a rule that always applies
     */
    public function apply(array|ChangeSet $changes, ?Authenticatable $actor = null): ChangeResult
    {
        return $this->container->make(ChangeService::class)->apply(
            $changes instanceof ChangeSet ? $changes->toArray() : $changes,
            $actor,
        );
    }

    /**
     * End every session of a person and replace their remember-me token.
     * Needs the database session driver.
     *
     * @return int The number of sessions ended.
     */
    public function signOutEverywhere(Model|int|string $person, ?Authenticatable $actor = null): int
    {
        return $this->container->make(ChangeService::class)->signOutEverywhere($person, $actor);
    }

    public function permissionCatalog(): PermissionCatalog
    {
        $catalog = $this->catalog ?? $this->config->get('access-center.catalog');

        return match (true) {
            $catalog instanceof PermissionCatalog => $catalog,
            $catalog === null, $catalog === 'database' => new DatabaseCatalog($this->container->make(ConfigCatalog::class)),
            $catalog === 'config' => $this->container->make(ConfigCatalog::class),
            is_string($catalog) && is_subclass_of($catalog, BackedEnum::class) => new EnumCatalog($catalog),
            default => $this->make($catalog, PermissionCatalog::class, 'catalog'),
        };
    }

    public function peopleDirectory(): PeopleDirectory
    {
        $directory = $this->people ?? $this->config->get('access-center.people.directory');

        return $directory === null
            ? $this->container->make(EloquentPeopleDirectory::class)
            : $this->make($directory, PeopleDirectory::class, 'people.directory');
    }

    public function roleDetailsStore(): RoleDetailsStore
    {
        $store = $this->roleDetails ?? $this->config->get('access-center.role_details.store');

        $store = $store === null
            ? $this->container->make(DatabaseRoleDetailsStore::class)
            : $this->make($store, RoleDetailsStore::class, 'role_details.store');

        $column = $this->labelColumn('roles');

        return $column === null
            ? $store
            : new LabelColumnRoleDetailsStore($store, $this->container->make(PermissionTables::class)->role(), $column);
    }

    /**
     * Names of permission groups from config('access-center.groups'), in
     * the order given there. Names may be translation keys.
     *
     * @return list<array{key: string, label: string}>
     */
    public function permissionGroups(): array
    {
        $groups = $this->config->get('access-center.groups');
        $named = [];

        foreach (is_array($groups) ? $groups : [] as $key => $label) {
            if (! is_string($label) || $label === '' || (string) $key === '') {
                continue;
            }

            $translated = $this->container->make('translator')->get($label);
            $named[] = ['key' => (string) $key, 'label' => is_string($translated) ? $translated : $label];
        }

        return $named;
    }

    /**
     * The column of the roles or permissions table that holds labels, from
     * config('access-center.label_columns'), or null when there is none.
     *
     * @param  'roles'|'permissions'  $table
     */
    public function labelColumn(string $table): ?string
    {
        $column = $this->config->get('access-center.label_columns.'.$table);

        return is_string($column) && $column !== '' ? $column : null;
    }

    /**
     * Shows the page's messages: config('access-center.notifier') is 'toast',
     * 'mary', null or 'none', or the class of your own Notifier.
     */
    public function notifier(): Notifier
    {
        $notifier = $this->config->get('access-center.notifier', 'toast');

        return match ($notifier) {
            'toast' => $this->container->make(ToastNotifier::class),
            'mary' => $this->container->make(MaryNotifier::class),
            null, 'none' => $this->container->make(SilentNotifier::class),
            default => $this->make($notifier, Notifier::class, 'notifier'),
        };
    }

    /**
     * The guard whose roles and permissions the page manages.
     */
    public function guard(): string
    {
        $guard = $this->config->get('access-center.guard') ?? $this->config->get('auth.defaults.guard');

        return is_string($guard) && $guard !== '' ? $guard : 'web';
    }

    /**
     * The gate that decides whether someone may do an action.
     *
     * 'view' opens the page. Any other action uses its own gate when the
     * config names one, and the 'manage' gate otherwise.
     *
     * The config gives a gate name, or a list of gate or permission names
     * of which one is enough. For a list, the package defines a gate named
     * "access-center.any.<action>" that members of a super role pass, and
     * returns its name.
     */
    public function ability(string $action = 'manage'): string
    {
        $abilities = (array) $this->config->get('access-center.abilities', []);

        // The key may be written as 'roles.delete' => …, or nested when set
        // with config(['access-center.abilities.roles.delete' => …]).
        $ability = Arr::get($abilities, $action);

        if (is_string($ability) && $ability !== '') {
            return $ability;
        }

        if (self::isAbilityList($ability)) {
            return $this->anyOfGate($action);
        }

        if ($action === 'view') {
            return 'access-center.view';
        }

        $manage = $abilities['manage'] ?? null;

        return match (true) {
            is_string($manage) && $manage !== '' => $manage,
            self::isAbilityList($manage) => $this->anyOfGate('manage'),
            default => 'access-center.manage',
        };
    }

    /**
     * The gate or permission names of which one is enough for an action,
     * when the config gives a list for it; otherwise null.
     *
     * @return list<string>|null
     */
    public function abilityList(string $action): ?array
    {
        $ability = Arr::get((array) $this->config->get('access-center.abilities', []), $action);

        return self::isAbilityList($ability) ? $ability : null;
    }

    /**
     * @phpstan-assert-if-true list<non-empty-string> $value
     */
    private static function isAbilityList(mixed $value): bool
    {
        if (! is_array($value) || $value === [] || ! array_is_list($value)) {
            return false;
        }

        foreach ($value as $name) {
            if (! is_string($name) || $name === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Define, once, the gate used for an action whose config is a list, and
     * return its name. It reads the list when it is checked, so a changed
     * config takes effect, and refuses everyone while there is no list.
     *
     * @internal The package defines these gates when the app boots.
     */
    public function anyOfGate(string $action, ?Gate $gate = null): string
    {
        $name = 'access-center.any.'.$action;
        $gate ??= $this->container->make(Gate::class);

        if (! $gate->has($name)) {
            $gate->define($name, function (Authenticatable $user, mixed ...$arguments) use ($action, $gate): bool {
                $abilities = $this->abilityList($action) ?? [];

                return $abilities !== [] && ($this->holdsSuperRole($user) || $gate->forUser($user)->any($abilities, $arguments));
            });
        }

        return $name;
    }

    /**
     * Names of the roles that always keep every permission.
     *
     * @return list<string>
     */
    public function superRoles(): array
    {
        return $this->stringList('access-center.roles.super');
    }

    /**
     * Names of the roles that cannot be renamed or deleted, super roles included.
     *
     * @return list<string>
     */
    public function protectedRoles(): array
    {
        return array_values(array_unique([...$this->superRoles(), ...$this->stringList('access-center.roles.protected')]));
    }

    public function isSuperRole(string $role): bool
    {
        return in_array($role, $this->superRoles(), true);
    }

    /**
     * Whether the user holds one of the super roles in the managed guard.
     */
    public function holdsSuperRole(Authenticatable $user): bool
    {
        $superRoles = $this->superRoles();

        if ($superRoles === [] || ! method_exists($user, 'hasRole')) {
            return false;
        }

        return (bool) $user->hasRole($superRoles, $this->guard());
    }

    public function isProtectedRole(string $role): bool
    {
        return in_array($role, $this->protectedRoles(), true);
    }

    /**
     * The page's font from config('access-center.font'): null for the
     * package's own font stack, 'inherit' for the layout's font, or a CSS
     * font-family list. A value that is not a plain font-family list is
     * ignored, so it cannot break out of the style attribute.
     */
    public function font(): ?string
    {
        $font = $this->config->get('access-center.font');

        if (! is_string($font) || trim($font) === '') {
            return null;
        }

        $font = trim($font);

        if (strtolower($font) === 'inherit') {
            return 'inherit';
        }

        return self::isFontFamily($font) ? $font : null;
    }

    /**
     * Whether a value is a plain CSS font-family list: names, quotes,
     * commas and spaces only.
     */
    public static function isFontFamily(string $value): bool
    {
        return mb_strlen($value) <= 300 && preg_match('/\A[\p{L}\p{N}\s,\'"._-]+\z/u', $value) === 1;
    }

    /**
     * The page path, or null when the app registers no page route.
     */
    public function path(): ?string
    {
        $path = $this->config->get('access-center.path');

        return is_string($path) && trim($path, '/') !== '' ? trim($path, '/') : null;
    }

    public function isRtl(?string $locale = null): bool
    {
        $locale ??= (string) $this->config->get('app.locale', 'en');
        $language = strtolower(explode('_', str_replace('-', '_', $locale))[0]);

        return in_array($language, $this->stringList('access-center.rtl_locales'), true);
    }

    /**
     * Format a count for the current locale. Uses intl when it is installed,
     * so the package does not require the extension.
     */
    public function formatNumber(int $number): string
    {
        if (extension_loaded('intl')) {
            $formatted = Number::format($number);

            if (is_string($formatted)) {
                return $formatted;
            }
        }

        return number_format($number);
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $contract
     * @return T
     */
    private function make(mixed $value, string $contract, string $key): object
    {
        if ($value instanceof $contract) {
            return $value;
        }

        if (is_string($value) && is_subclass_of($value, $contract)) {
            $instance = $this->container->make($value);

            if ($instance instanceof $contract) {
                return $instance;
            }
        }

        $given = is_string($value) ? $value : get_debug_type($value);

        throw new InvalidConfigurationException("The Access Center setting [{$key}] must name a class that implements {$contract}; [{$given}] was given.");
    }

    /**
     * @return list<string>
     */
    private function stringList(string $key): array
    {
        $values = $this->config->get($key, []);

        return array_values(array_filter(
            is_array($values) ? $values : [$values],
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        ));
    }
}
