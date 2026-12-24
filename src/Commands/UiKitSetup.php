<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Commands;

use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Contracts\Foundation\Application;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The install step that picks the page's UI kit. With 'mary' or
 * 'tailwind' it writes the choice to config/access-center.php and adds the
 * package's views to the @source lines of the app's Tailwind stylesheet,
 * so the app's build compiles their classes.
 *
 * @internal
 */
final class UiKitSetup
{
    /** The package folders that hold class names, from the app's base path. */
    public const array FOLDERS = [
        'vendor/zarbinco/livewire-access-center/resources/views',
        'vendor/zarbinco/livewire-access-center/resources/ui',
    ];

    /** Folders under resources/ that may hold the Tailwind entry stylesheet. */
    private const array STYLE_FOLDERS = ['css', 'sass', 'scss'];

    public static function run(Command $command, Application $app): void
    {
        $stylesheet = self::stylesheet($app->resourcePath());

        if ($stylesheet === null) {
            return;
        }

        $content = (string) file_get_contents($stylesheet);
        $kit = $command->choice('Which UI kit should the Access Center page use?', [
            'native' => 'native: the package\'s own CSS',
            'mary' => 'mary: daisyUI classes, like maryUI',
            'tailwind' => 'tailwind: Tailwind CSS utilities',
        ], self::suggest($content));

        if (! in_array($kit, ['mary', 'tailwind'], true)) {
            return;
        }

        self::useKit($app->configPath('access-center.php'), $kit);
        $name = self::relative($app->basePath(), $stylesheet);

        if (self::addSources($stylesheet, $app->basePath())) {
            $command->line("  Added the package's views to the @source lines of <info>{$name}</info>.");
        }

        $command->line('  Rebuild your assets with <info>npm run build</info>, and set <info>layout</info> in config/access-center.php to your app\'s layout.');
    }

    /**
     * The app's Tailwind entry stylesheet: resources/css/app.css when it
     * loads Tailwind, otherwise the first stylesheet under resources/css,
     * resources/sass or resources/scss that does. Null when there is none.
     */
    public static function stylesheet(string $resourcePath): ?string
    {
        foreach (self::candidates($resourcePath) as $file) {
            if (self::loadsTailwind((string) file_get_contents($file))) {
                return $file;
            }
        }

        return null;
    }

    public static function loadsTailwind(string $css): bool
    {
        return preg_match('/@(import|use|plugin|reference)\s+["\']tailwindcss["\'\/]/', $css) === 1;
    }

    /**
     * The kit that fits a stylesheet: 'mary' with daisyUI, 'tailwind' with
     * Tailwind CSS alone, 'native' otherwise.
     */
    public static function suggest(string $css): string
    {
        return match (true) {
            str_contains($css, 'daisyui') => 'mary',
            self::loadsTailwind($css) => 'tailwind',
            default => 'native',
        };
    }

    public static function useKit(string $config, string $kit): void
    {
        if (! is_file($config)) {
            return;
        }

        $content = (string) file_get_contents($config);
        $updated = preg_replace("/'ui' => '[a-z]+',/", "'ui' => '{$kit}',", $content, 1);

        if (is_string($updated) && $updated !== $content) {
            file_put_contents($config, $updated);
        }
    }

    /**
     * The @source lines for a stylesheet, with paths relative to its folder.
     *
     * @return list<string>
     */
    public static function sources(string $stylesheet, string $basePath): array
    {
        $stylesheet = str_replace('\\', '/', $stylesheet);

        return array_map(
            static fn (string $folder): string => "@source '".self::relative(dirname($stylesheet), rtrim($basePath, '/\\').'/'.$folder)."';",
            self::FOLDERS,
        );
    }

    /**
     * Add the @source lines after the stylesheet's last @source or @import
     * line. Returns false when they are there already.
     */
    public static function addSources(string $stylesheet, string $basePath): bool
    {
        $content = (string) file_get_contents($stylesheet);

        if (self::hasSources($content)) {
            return false;
        }

        $lines = explode("\n", $content);
        $after = -1;

        foreach ($lines as $index => $line) {
            if (preg_match('/^\s*@(source|import|use|plugin)\b/', $line) === 1) {
                $after = $index;
            }
        }

        array_splice($lines, $after + 1, 0, self::sources($stylesheet, $basePath));
        file_put_contents($stylesheet, implode("\n", $lines));

        return true;
    }

    public static function hasSources(string $css): bool
    {
        return str_contains($css, 'livewire-access-center/resources');
    }

    /**
     * The path to $to from the folder $from, with forward slashes.
     */
    public static function relative(string $from, string $to): string
    {
        $from = array_values(array_filter(explode('/', str_replace('\\', '/', $from)), static fn (string $part): bool => $part !== ''));
        $to = array_values(array_filter(explode('/', str_replace('\\', '/', $to)), static fn (string $part): bool => $part !== ''));
        $same = 0;

        while (isset($from[$same], $to[$same]) && strcasecmp($from[$same], $to[$same]) === 0) {
            $same++;
        }

        $path = array_merge(array_fill(0, count($from) - $same, '..'), array_slice($to, $same));

        return $path === [] ? '.' : implode('/', $path);
    }

    /**
     * Stylesheets that may be the entry, resources/css/app.css first.
     *
     * @return list<string>
     */
    private static function candidates(string $resourcePath): array
    {
        $files = [];

        foreach (self::STYLE_FOLDERS as $folder) {
            $root = $resourcePath.DIRECTORY_SEPARATOR.$folder;

            if (! is_dir($root)) {
                continue;
            }

            $found = [];
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file instanceof SplFileInfo && $file->isFile() && in_array(strtolower($file->getExtension()), ['css', 'scss', 'sass', 'pcss'], true)) {
                    $found[] = $file->getPathname();
                }
            }

            sort($found);
            $files = [...$files, ...$found];
        }

        $app = $resourcePath.DIRECTORY_SEPARATOR.'css'.DIRECTORY_SEPARATOR.'app.css';

        usort($files, static fn (string $a, string $b): int => ($b === $app) <=> ($a === $app));

        return $files;
    }
}
