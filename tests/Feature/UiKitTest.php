<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Zarbinco\AccessCenter\Livewire\Page;
use Zarbinco\AccessCenter\Support\Ui;

/**
 * Every $ui('…') call in the package's views, with its names.
 *
 * @return list<string>
 */
function uiNamesInViews(): array
{
    $names = [];

    foreach (File::allFiles(dirname(__DIR__, 2).'/resources/views') as $file) {
        preg_match_all("/\\\$ui\\('([^']+)'\\)/", $file->getContents(), $matches);
        $names = [...$names, ...$matches[1]];
    }

    return array_values(array_unique($names));
}

it('keeps only the hook classes with the native kit', function (): void {
    $ui = app(Ui::class);

    expect($ui->kit())->toBe('native')
        ->and($ui('button button-primary'))->toBe('ac-button ac-button-primary')
        ->and($ui->root())->toBe('ac');

    Livewire::actingAs(samplePerson('admin@example.com'))->test(Page::class)
        ->assertSeeHtml('data-ac-ui="native"')
        ->assertSeeHtml('class="ac-button ac-button-primary"');
});

it('adds daisyUI classes with the mary kit', function (): void {
    config(['access-center.ui' => 'mary']);
    $ui = app(Ui::class);

    expect($ui('button button-primary'))->toBe('ac-button ac-button-primary btn btn-sm btn-primary')
        ->and($ui('input input-select'))->toBe('ac-input ac-input-select select select-sm')
        ->and($ui('sheet-panel'))->toBe('ac-sheet-panel');

    Livewire::actingAs(samplePerson('admin@example.com'))->test(Page::class)
        ->assertSeeHtml('data-ac-ui="mary"')
        ->assertSeeHtml('class="ac-tabs tabs tabs-box tabs-sm"')
        ->assertSeeHtml('class="ac-switch toggle toggle-sm');
});

it('joins the classes of each name unless the kit lists the exact names', function (): void {
    config(['access-center.ui' => 'tailwind']);
    $ui = app(Ui::class);

    expect($ui('input input-textarea'))->toBe('ac-input ac-input-textarea '.$ui->map('tailwind')['input'].' resize-y')
        ->and($ui('button button-danger'))->toBe('ac-button ac-button-danger '.$ui->map('tailwind')['button button-danger']);
});

it('lets the app replace the classes of an element', function (): void {
    config(['access-center.ui' => 'mary', 'access-center.ui_classes' => ['button button-primary' => 'btn btn-accent', 'count' => '']]);
    $ui = app(Ui::class);

    expect($ui('button button-primary'))->toBe('ac-button ac-button-primary btn btn-accent')
        ->and($ui('count'))->toBe('ac-count')
        ->and($ui('button'))->toBe('ac-button btn btn-sm');
});

it('uses the native kit for an unknown setting', function (mixed $kit): void {
    config(['access-center.ui' => $kit]);

    expect(app(Ui::class)->kit())->toBe('native');
})->with(['bootstrap', null, 5]);

it('gives every control in the views classes in each kit', function (string $kit): void {
    config(['access-center.ui' => $kit]);
    $ui = app(Ui::class);
    $missing = [];

    foreach (uiNamesInViews() as $names) {
        if (array_intersect(explode(' ', $names), Ui::CONTROLS) !== [] && $ui($names) === implode(' ', array_map(fn (string $name): string => 'ac-'.$name, explode(' ', $names)))) {
            $missing[] = $names;
        }
    }

    expect($missing)->toBe([]);
})->with(['mary', 'tailwind']);

it('names only elements the views use in its kits', function (string $kit): void {
    $used = array_merge(uiNamesInViews(), ...array_map(fn (string $names): array => explode(' ', $names), uiNamesInViews()));

    expect(array_diff(array_keys(app(Ui::class)->map($kit)), $used))->toBe([]);
})->with(['mary', 'tailwind']);

it('styles controls with its own CSS only in the native kit', function (): void {
    $css = File::get(dirname(__DIR__, 2).'/resources/css/access-center.css');
    preg_match_all('/"native"\]\)\s+(?:textarea)?\.ac-([a-z-]+)/', $css, $matches);

    expect($matches[1])->not->toBeEmpty()
        ->and(array_values(array_diff(array_unique($matches[1]), Ui::CONTROLS)))->toBe([]);
});
