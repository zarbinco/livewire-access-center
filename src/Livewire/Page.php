<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Support\Assets;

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

    public function render(): View
    {
        $view = view('access-center::livewire.page', [
            'views' => $this->enabledViews(),
            'readOnly' => Gate::denies(AccessCenter::ability('manage')),
            'stats' => $this->stats(),
            'rtl' => AccessCenter::isRtl(app()->getLocale()),
            'theme' => $this->theme(),
            'assets' => app(Assets::class),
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
     * @return array{roles: int, permissions: int, people: int}
     */
    private function stats(): array
    {
        $registrar = app(PermissionRegistrar::class);
        $guard = AccessCenter::guard();
        $role = $this->model($registrar->getRoleClass());
        $permission = $this->model($registrar->getPermissionClass());

        $roles = $role->newQuery()->toBase()->where('guard_name', $guard);
        $assignments = config('permission.table_names.model_has_roles');
        $modelKey = config('permission.column_names.model_morph_key');

        $people = DB::table(is_string($assignments) ? $assignments : 'model_has_roles')
            ->select('model_type', is_string($modelKey) ? $modelKey : 'model_id')
            ->whereIn($registrar->pivotRole, (clone $roles)->select($role->getKeyName()))
            ->distinct();

        return [
            'roles' => $roles->count(),
            'permissions' => $permission->newQuery()->toBase()->where('guard_name', $guard)->count(),
            'people' => DB::query()->fromSub($people, 'people')->count(),
        ];
    }

    private function model(string $class): Model
    {
        $model = app($class);

        if (! $model instanceof Model) {
            throw new LogicException("[{$class}] is not an Eloquent model.");
        }

        return $model;
    }

    private function theme(): string
    {
        $theme = config('access-center.theme');

        return in_array($theme, ['light', 'dark'], true) ? $theme : 'auto';
    }
}
