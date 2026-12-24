<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Zarbinco\AccessCenter\Commands\UiKitSetup;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/ac-ui-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->root.'/resources');
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

function stylesheetAt(string $root, string $path, string $content): string
{
    File::ensureDirectoryExists(dirname($root.'/'.$path));
    File::put($root.'/'.$path, $content);

    return $root.'/'.$path;
}

it('finds resources/css/app.css when it loads Tailwind', function (): void {
    stylesheetAt($this->root, 'resources/css/admin.css', "@import 'tailwindcss';\n");
    $app = stylesheetAt($this->root, 'resources/css/app.css', "@import \"tailwindcss\";\n");

    expect(UiKitSetup::stylesheet($this->root.'/resources'))->toBe($app);
});

it('finds a Sass entry that uses Tailwind, as some starter kits do', function (): void {
    stylesheetAt($this->root, 'resources/css/app.css', "body { margin: 0; }\n");
    stylesheetAt($this->root, 'resources/sass/admin/app.scss', "@use '../global/app';\n");
    $global = stylesheetAt($this->root, 'resources/sass/global/app.scss', "@use './setting/font';\n@use 'tailwindcss';\n@plugin \"daisyui\";\n");

    expect(UiKitSetup::stylesheet($this->root.'/resources'))->toBe($global);
});

it('finds nothing without Tailwind CSS v4', function (): void {
    stylesheetAt($this->root, 'resources/css/app.css', "@tailwind base;\n@tailwind utilities;\n");

    expect(UiKitSetup::stylesheet($this->root.'/resources'))->toBeNull()
        ->and(UiKitSetup::stylesheet($this->root.'/missing'))->toBeNull();
});

it('suggests a kit from the stylesheet', function (string $css, string $kit): void {
    expect(UiKitSetup::suggest($css))->toBe($kit);
})->with([
    'daisyUI' => ["@import 'tailwindcss';\n@plugin \"daisyui\";", 'mary'],
    'Tailwind' => ["@import 'tailwindcss';\n@import '../../vendor/livewire/flux/dist/flux.css';", 'tailwind'],
    'Tailwind parts' => ["@import 'tailwindcss/theme' layer(theme);", 'tailwind'],
    'plain CSS' => ['body { margin: 0; }', 'native'],
]);

it('writes @source paths relative to the stylesheet', function (): void {
    expect(UiKitSetup::sources('/app/resources/css/app.css', '/app'))->toBe([
        "@source '../../vendor/zarbinco/livewire-access-center/resources/views';",
        "@source '../../vendor/zarbinco/livewire-access-center/resources/ui';",
    ])->and(UiKitSetup::sources('C:\\laragon\\www\\site\\resources\\sass\\global\\app.scss', 'C:\\laragon\\www\\site'))->toBe([
        "@source '../../../vendor/zarbinco/livewire-access-center/resources/views';",
        "@source '../../../vendor/zarbinco/livewire-access-center/resources/ui';",
    ])->and(UiKitSetup::relative('/app', '/app'))->toBe('.');
});

it('adds the @source lines after the last import, once', function (): void {
    $css = stylesheetAt($this->root, 'resources/css/app.css', "@import 'tailwindcss';\n@source '../views';\n\n@theme {\n    --font-sans: Inter;\n}\n");

    expect(UiKitSetup::addSources($css, $this->root))->toBeTrue()
        ->and(UiKitSetup::addSources($css, $this->root))->toBeFalse()
        ->and(File::get($css))->toBe("@import 'tailwindcss';\n@source '../views';\n"
            ."@source '../../vendor/zarbinco/livewire-access-center/resources/views';\n"
            ."@source '../../vendor/zarbinco/livewire-access-center/resources/ui';\n"
            ."\n@theme {\n    --font-sans: Inter;\n}\n");
});

it('changes only the ui setting of the config', function (): void {
    $config = stylesheetAt($this->root, 'config/access-center.php', "<?php\n\nreturn [\n    'theme' => 'auto',\n\n    'ui' => 'native',\n\n    'ui_classes' => [],\n];\n");

    UiKitSetup::useKit($config, 'mary');

    expect(File::get($config))->toBe("<?php\n\nreturn [\n    'theme' => 'auto',\n\n    'ui' => 'mary',\n\n    'ui_classes' => [],\n];\n");
});
