<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Livewire;

use ArgumentCountError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;
use TypeError;
use Zarbinco\AccessCenter\AccessCenter as AccessCenterService;
use Zarbinco\AccessCenter\Data\Finding;
use Zarbinco\AccessCenter\Data\Person;
use Zarbinco\AccessCenter\Data\Snapshot;
use Zarbinco\AccessCenter\Exceptions\FeatureDisabledException;
use Zarbinco\AccessCenter\Exceptions\GuardrailException;
use Zarbinco\AccessCenter\Exceptions\StaleSnapshotException;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Support\Assets;
use Zarbinco\AccessCenter\Support\Ui;

/**
 * The Access Center page: <livewire:access-center::page />.
 */
final class Page extends Component
{
    /** @var list<string> */
    public const array VIEWS = ['map', 'matrix', 'people'];

    #[Url(as: 'view', except: '')]
    public string $view = '';

    /**
     * Runs on every request, so a person who loses access is refused at once.
     */
    public function boot(): void
    {
        Gate::authorize(AccessCenter::ability('view'));
    }

    public function mount(): void
    {
        $this->view = $this->resolveView($this->view);
    }

    public function updatedView(string $view): void
    {
        $this->view = $this->resolveView($view);
    }

    /**
     * Apply the changes staged in the page. The page keeps drawing itself,
     * so this returns what it needs instead of rendering again.
     *
     * @param  array<array-key, mixed>  $changes  A change set, as documented in ChangeSet.
     * @return array{ok: bool, errors: list<string>, stale: bool, snapshot: array<string, mixed>|null, created: array<string, int|string>, redirect: string|null, findings?: array{superPeopleMax: int, app: list<array<string, mixed>>}}
     */
    #[Renderless]
    public function apply(array $changes): array
    {
        $actor = Auth::user();
        $failed = static fn (string $message, bool $stale = false, ?array $snapshot = null): array => [
            'ok' => false, 'errors' => [$message], 'stale' => $stale, 'snapshot' => $snapshot, 'created' => [], 'redirect' => null,
        ];

        try {
            $result = app(AccessCenterService::class)->apply($changes, $actor);
        } catch (ValidationException $exception) {
            return [...$failed(''), 'errors' => array_values(array_unique(array_filter(Arr::flatten($exception->errors()), is_string(...))))];
        } catch (StaleSnapshotException $exception) {
            return $failed($exception->getMessage(), true, $this->snapshotFor());
        } catch (GuardrailException $exception) {
            return $failed($exception->getMessage());
        } catch (FeatureDisabledException) {
            return $failed(__('access-center::messages.errors.feature_disabled'));
        } catch (AuthorizationException) {
            return $failed(__('access-center::messages.errors.not_allowed'));
        }

        if (! $result->isEmpty()) {
            AccessCenter::notifier()->notify($this, 'success', __('access-center::messages.applied'));
        }

        if ($result->actorLostAccess) {
            $target = config('access-center.after_self_lockout');
            $target = is_string($target) && $target !== '' ? $target : '/';
            $this->redirect($target);

            return ['ok' => true, 'errors' => [], 'stale' => false, 'snapshot' => null, 'created' => $result->createdRoles, 'redirect' => $target];
        }

        $snapshot = AccessCenter::snapshot();

        return ['ok' => true, 'errors' => [], 'stale' => false, 'snapshot' => $this->snapshotFor($snapshot), 'created' => $result->createdRoles, 'redirect' => null, 'findings' => $this->findingsFor($snapshot)];
    }

    /**
     * End every session of a person on every device. This happens at once;
     * it is not one of the staged changes.
     *
     * @return array{ok: bool, error: string|null}
     */
    #[Renderless]
    public function signOutEverywhere(int|string $person): array
    {
        try {
            $ended = app(AccessCenterService::class)->signOutEverywhere($person, Auth::user());
        } catch (ValidationException $exception) {
            $message = Arr::first(Arr::flatten($exception->errors()));

            return ['ok' => false, 'error' => is_string($message) ? $message : __('access-center::messages.errors.unknown_person')];
        } catch (FeatureDisabledException) {
            return ['ok' => false, 'error' => __('access-center::messages.errors.feature_disabled')];
        } catch (AuthorizationException) {
            return ['ok' => false, 'error' => __('access-center::messages.errors.not_allowed')];
        }

        $name = AccessCenter::peopleDirectory()->find([$person])[$person]->name ?? '';

        AccessCenter::notifier()->notify($this, 'success', trans_choice('access-center::messages.signed_out', $ended, ['name' => $name, 'count' => $ended]));

        return ['ok' => true, 'error' => null];
    }

    /**
     * People who match a search term, to give someone their first role or
     * permission. Only for people who may add someone, and limited to
     * people.searches_per_minute searches a minute for each viewer.
     *
     * @return array{people: list<array{id: int|string, name: string, contact: string|null, avatar: string|null, url: string|null}>, limited: bool}
     */
    #[Renderless]
    public function searchPeople(string $term): array
    {
        if (! AccessCenter::features()->enabled('people.add') || Gate::denies(AccessCenter::ability('manage'))) {
            return ['people' => [], 'limited' => false];
        }

        $key = 'access-center:people-search:'.(Auth::id() ?? request()->ip());
        $perMinute = config('access-center.people.searches_per_minute', 30);
        $perMinute = is_numeric($perMinute) ? max(1, (int) $perMinute) : 30;

        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            return ['people' => [], 'limited' => true];
        }

        RateLimiter::hit($key, 60);

        return [
            'people' => array_map(
                static fn (Person $person): array => $person->toArray(),
                AccessCenter::peopleDirectory()->search(mb_substr($term, 0, 100), 8),
            ),
            'limited' => false,
        ];
    }

    public function render(): View
    {
        $snapshot = AccessCenter::snapshot();
        $readOnly = Gate::denies(AccessCenter::ability('manage'));

        $view = view('access-center::livewire.page', [
            'views' => $this->enabledViews(),
            'readOnly' => $readOnly,
            'stats' => $this->stats($snapshot),
            'findings' => AccessCenter::features()->enabled('findings'),
            'palette' => AccessCenter::features()->enabled('command_palette'),
            'rtl' => AccessCenter::isRtl(app()->getLocale()),
            'theme' => $this->theme(),
            'font' => AccessCenter::font(),
            'ui' => app(Ui::class),
            'assets' => app(Assets::class),
            'client' => $this->client($snapshot, $readOnly),
        ]);

        $layout = config('access-center.layout');

        if (is_array($layout) && is_string($layout['extends'] ?? null)) {
            $section = $layout['section'] ?? 'content';

            return $view->extends($layout['extends'])->section(is_string($section) ? $section : 'content');
        }

        return $view
            ->layout(is_string($layout) && $layout !== '' ? $layout : 'access-center::layouts.app')
            ->title(__('access-center::messages.title'));
    }

    /**
     * @return list<string>
     */
    private function enabledViews(): array
    {
        return array_values(array_filter(
            self::VIEWS,
            static fn (string $view): bool => AccessCenter::features()->enabled('views.'.$view),
        ));
    }

    private function resolveView(string $view): string
    {
        $views = $this->enabledViews();

        return in_array($view, $views, true) ? $view : ($views[0] ?? '');
    }

    /**
     * What the page's script needs: the snapshot, which features are on,
     * which actions the viewer may take, the texts, icons and colours.
     *
     * @return array<string, mixed>
     */
    private function client(Snapshot $snapshot, bool $readOnly): array
    {
        $icons = AccessCenter::icons();
        $names = array_values(array_unique([
            ...$icons->roleChoices(),
            ...array_filter(array_column($snapshot->roles, 'icon'), is_string(...)),
        ]));
        $svgs = [];

        foreach ($names as $name) {
            $svg = $icons->svg($name);

            if ($svg !== '') {
                $svgs[$name] = $svg;
            }
        }

        $copy = __('access-center::messages.ui');
        $colors = config('access-center.roles.colors');

        return [
            'snapshot' => $this->snapshotFor($snapshot),
            'locale' => str_replace('_', '-', app()->getLocale()),
            'rtl' => AccessCenter::isRtl(app()->getLocale()),
            'features' => AccessCenter::features()->all(),
            'can' => $readOnly ? [] : $this->abilities(),
            'readOnly' => $readOnly,
            'copy' => is_array($copy) ? $copy : [],
            'icons' => $svgs,
            'iconChoices' => $icons->roleChoices(),
            'colors' => is_array($colors) ? array_values(array_filter($colors, is_string(...))) : [],
            'groups' => AccessCenter::permissionGroups(),
            'reserved' => AccessCenter::protectedRoles(),
            'findings' => $this->findingsFor($snapshot),
            'views' => array_map(static fn (string $view): array => ['key' => $view, 'label' => __('access-center::messages.views.'.$view)], $this->enabledViews()),
        ];
    }

    /**
     * The app's own findings and the limits of the built-in ones.
     *
     * @return array{superPeopleMax: int, app: list<array<string, mixed>>}
     */
    private function findingsFor(?Snapshot $snapshot = null): array
    {
        $max = config('access-center.findings.super_people_max', 3);

        return [
            'superPeopleMax' => is_numeric($max) ? max(0, (int) $max) : 3,
            'app' => array_map(
                static fn (Finding $finding): array => $finding->toArray(),
                AccessCenter::checkFindings($snapshot),
            ),
        ];
    }

    /**
     * The snapshot as the page's script reads it.
     *
     * @return array<string, mixed>
     */
    private function snapshotFor(?Snapshot $snapshot = null): array
    {
        return [...($snapshot ?? AccessCenter::snapshot())->toArray(), 'actor' => Auth::id()];
    }

    /**
     * Which actions the viewer may take, to hide what they cannot do. The
     * server checks each action again, with its subject, when it is applied.
     *
     * @return array<string, bool>
     */
    private function abilities(): array
    {
        $can = [];

        foreach (array_keys(AccessCenter::features()->all()) as $action) {
            if (str_starts_with($action, 'views.') || in_array($action, ['findings', 'command_palette', 'sessions.online'], true)) {
                continue;
            }

            try {
                $can[$action] = Gate::allows(AccessCenter::ability($action));
            } catch (Throwable $exception) {
                // A gate that needs its subject is decided when the change is applied.
                if (! $exception instanceof ArgumentCountError && ! $exception instanceof TypeError) {
                    throw $exception;
                }

                $can[$action] = true;
            }
        }

        return $can;
    }

    /**
     * @return array{roles: int, permissions: int, people: int}
     */
    private function stats(Snapshot $snapshot): array
    {
        return [
            'roles' => count($snapshot->roles),
            'permissions' => count($snapshot->permissions),
            'people' => count($snapshot->people),
        ];
    }

    private function theme(): string
    {
        $theme = config('access-center.theme');

        return in_array($theme, ['light', 'dark', 'class'], true) ? $theme : 'auto';
    }
}
