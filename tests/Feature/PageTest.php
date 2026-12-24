<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Workbench\App\Models\User;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Livewire\Page;

it('sends guests to the sign-in page', function (): void {
    $this->get('/access')->assertRedirect('/login');
});

it('refuses people who are not allowed to view it', function (): void {
    $this->actingAs(samplePerson('editor@example.com'))->get('/access')->assertForbidden();
    $this->actingAs(samplePerson('newcomer@example.com'))->get('/access')->assertForbidden();
});

it('opens for members of a super role', function (): void {
    $this->actingAs(samplePerson('admin@example.com'))
        ->get('/access')
        ->assertOk()
        ->assertSeeLivewire(Page::class)
        ->assertSee('<title>Access Center</title>', escape: false)
        ->assertSeeText('Roles, permissions and the people who hold them.')
        ->assertSeeTextInOrder(['Map', 'Matrix', 'People'])
        ->assertDontSeeText('Read only');
});

it('shows a read-only page to people who may view but not manage', function (): void {
    Gate::define('access-center.view', fn (User $user): bool => $user->hasRole(['super-admin', 'support']));

    $this->actingAs(samplePerson('support@example.com'))
        ->get('/access')
        ->assertOk()
        ->assertSeeText('Read only')
        ->assertSeeText('You can look around, but you cannot change anything here.');
});

it('counts roles, permissions and people in the managed guard only', function (): void {
    $admin = samplePerson('admin@example.com');
    Role::findOrCreate('api-client', 'api');

    Livewire::actingAs($admin)
        ->test(Page::class)
        ->assertViewHas('stats', ['roles' => 6, 'permissions' => 11, 'people' => 4]);
});

it('shows only the views that are turned on', function (): void {
    AccessCenter::features()->disable('views.map');

    Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->assertViewHas('views', ['matrix', 'people'])
        ->assertSet('view', 'matrix')
        ->assertDontSeeHtml('id="ac-tab-map"');
});

it('says so when every view is turned off', function (): void {
    AccessCenter::features()->disable('views.map', 'views.matrix', 'views.people');

    Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->assertSet('view', '')
        ->assertSeeText('Every view of this page is turned off in the configuration.')
        ->assertDontSeeHtml('role="tablist"');
});

it('opens the view named in the address and ignores unknown or disabled ones', function (): void {
    $admin = samplePerson('admin@example.com');

    Livewire::withQueryParams(['view' => 'people'])->actingAs($admin)->test(Page::class)->assertSet('view', 'people');
    Livewire::withQueryParams(['view' => 'graph'])->actingAs($admin)->test(Page::class)->assertSet('view', 'map');

    AccessCenter::features()->disable('views.people');
    Livewire::withQueryParams(['view' => 'people'])->actingAs($admin)->test(Page::class)->assertSet('view', 'map');
});

it('switches views', function (): void {
    Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->set('view', 'matrix')
        ->assertSet('view', 'matrix')
        ->assertSeeHtml('aria-labelledby="ac-tab-matrix"')
        ->set('view', 'nope')
        ->assertSet('view', 'map');
});

it('checks access again on every request', function (): void {
    $admin = samplePerson('admin@example.com');
    $page = Livewire::actingAs($admin)->test(Page::class);

    $admin->removeRole('super-admin');

    $page->set('view', 'matrix')->assertForbidden();
});

it('can be placed inside another page', function (): void {
    $this->actingAs(samplePerson('admin@example.com'));

    expect(Blade::render('<livewire:access-center::page />'))
        ->toContain('class="ac"')
        ->toContain('Access Center');
});

it('renders inside an app layout component', function (): void {
    config(['access-center.layout' => 'component-layout']);

    $this->actingAs(samplePerson('admin@example.com'))
        ->get('/access')
        ->assertOk()
        ->assertSee('<div id="app-component-layout">', escape: false)
        ->assertDontSee('ac-skip-link');
});

it('renders inside a classic layout that yields a section', function (): void {
    config(['access-center.layout' => ['extends' => 'classic-layout', 'section' => 'main']]);

    $this->actingAs(samplePerson('admin@example.com'))
        ->get('/access')
        ->assertOk()
        ->assertSee('<div id="app-classic-layout">', escape: false)
        ->assertSee('class="ac"', escape: false);
});

it('shows right-to-left languages right to left', function (): void {
    app()->setLocale('fa');

    $this->actingAs(samplePerson('admin@example.com'))
        ->get('/access')
        ->assertOk()
        ->assertSee('<html lang="fa" dir="rtl">', escape: false)
        ->assertSee('dir="rtl"', escape: false)
        ->assertSeeText('مرکز دسترسی');
});

it('follows the theme setting', function (): void {
    config(['access-center.theme' => 'dark']);
    $admin = samplePerson('admin@example.com');

    Livewire::actingAs($admin)->test(Page::class)->assertSeeHtml('data-ac-theme="dark"');

    config(['access-center.theme' => 'class']);
    Livewire::actingAs($admin)->test(Page::class)->assertSeeHtml('data-ac-theme="class"');

    config(['access-center.theme' => 'purple']);
    Livewire::actingAs($admin)->test(Page::class)->assertSeeHtml('data-ac-theme="auto"');
});

it('follows the font setting', function (): void {
    $admin = samplePerson('admin@example.com');

    Livewire::actingAs($admin)->test(Page::class)
        ->assertDontSeeHtml('data-ac-font')
        ->assertDontSeeHtml('--ac-font:');

    config(['access-center.font' => 'inherit']);
    Livewire::actingAs($admin)->test(Page::class)->assertSeeHtml('data-ac-font="inherit"');

    config(['access-center.font' => '"Vazirmatn", Tahoma, sans-serif']);
    Livewire::actingAs($admin)->test(Page::class)->assertSeeHtml('style="--ac-font: &quot;Vazirmatn&quot;, Tahoma, sans-serif"');
});

it('ignores a font setting that is not a plain font-family list', function (string $font): void {
    config(['access-center.font' => $font]);

    expect(AccessCenter::font())->toBeNull();

    Livewire::actingAs(samplePerson('admin@example.com'))->test(Page::class)->assertDontSeeHtml('--ac-font:');
})->with([
    'a second declaration' => ['Inter; color: red'],
    'a closing quote and tag' => ['Inter" onmouseover="alert(1)'],
    'a url' => ['url(https://example.com/font.woff2)'],
    'braces' => ['Inter } body { display: none'],
]);

it('registers the page at the configured path and gate', function (): void {
    config(['access-center.path' => '/admin/access/', 'access-center.abilities.view' => 'open-access-center']);
    Gate::define('open-access-center', fn (User $user): bool => $user->email === 'writer@example.com');
    registerPackageRoutes();

    $this->actingAs(samplePerson('writer@example.com'))->get('/admin/access')->assertOk()->assertSeeText('Read only');
    $this->actingAs(samplePerson('admin@example.com'))->get('/admin/access')->assertForbidden();
});

it('registers no page route when the path is null', function (): void {
    config(['access-center.path' => null]);
    $before = collect(app('router')->getRoutes()->getRoutes())->map->uri()->all();

    registerPackageRoutes();

    $added = collect(app('router')->getRoutes()->getRoutes())->map->uri()->diff($before)->values()->all();

    expect($added)->toBe(['access-center/assets/{file}']);
});
