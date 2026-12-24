<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Support;

use Illuminate\Contracts\Config\Repository;

/**
 * The classes of the page's elements in the configured UI kit.
 *
 * The views name each element, such as "button" or "sheet-panel". Every
 * element keeps its "ac-" class as a hook for scripts and app styles. The
 * native kit styles those hooks with the package's own CSS; the tailwind
 * and mary kits add the classes listed for each name in resources/ui, which
 * the app's Tailwind build compiles.
 */
final class Ui
{
    public const array KITS = ['native', 'tailwind', 'mary'];

    /** @var array<string, array<string, string>> */
    private array $maps = [];

    public function __construct(private readonly Repository $config) {}

    /**
     * The configured kit: config('access-center.ui'), 'native' when unknown.
     */
    public function kit(): string
    {
        $kit = $this->config->get('access-center.ui');

        return is_string($kit) && in_array($kit, self::KITS, true) ? $kit : 'native';
    }

    /**
     * Whether the page uses the package's own stylesheet.
     */
    public function native(): bool
    {
        return $this->kit() === 'native';
    }

    /**
     * The classes for one or more element names, separated by spaces.
     */
    public function __invoke(string $names): string
    {
        return $this->classes($names);
    }

    public function classes(string $names): string
    {
        $names = preg_split('/\s+/', trim($names), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $hooks = array_map(static fn (string $name): string => 'ac-'.$name, $names);

        if ($this->native()) {
            return implode(' ', $hooks);
        }

        // An entry for exactly these names wins over the entries of each.
        $exact = count($names) > 1 ? $this->entry(implode(' ', $names)) : null;
        $kit = $exact ?? implode(' ', array_map(fn (string $name): string => $this->kitClasses($name), $names));

        return trim(implode(' ', $hooks).' '.preg_replace('/\s+/', ' ', trim($kit)));
    }

    /**
     * The classes of the page's root element.
     */
    public function root(): string
    {
        return trim('ac '.$this->kitClasses('root'));
    }

    /**
     * Element names whose look the UI kits replace. The package's CSS styles
     * them only with the native kit; every other name is laid out by the
     * package's CSS in every kit.
     */
    public const array CONTROLS = [
        'alert', 'badge', 'button', 'button-danger', 'button-icon', 'button-primary', 'button-small', 'chip',
        'chip-plain', 'count', 'icon-button', 'input', 'kbd', 'link-button', 'notice', 'stat', 'switch', 'tab',
        'tabs', 'tag', 'tag-kind', 'tag-new', 'tag-online', 'tag-sensitive', 'alert-error', 'alert-warning',
    ];

    /**
     * The kit's classes for one element name, after the app's own changes
     * in config('access-center.ui_classes').
     */
    public function kitClasses(string $name): string
    {
        return $this->entry($name) ?? '';
    }

    /**
     * The kit's entry for a name, or for several names joined by a space,
     * after the app's own changes; null when neither has one.
     */
    private function entry(string $key): ?string
    {
        $kit = $this->kit();

        if ($kit === 'native') {
            return null;
        }

        $custom = $this->config->get('access-center.ui_classes');

        if (is_array($custom) && is_string($custom[$key] ?? null)) {
            return trim($custom[$key]);
        }

        return $this->map($kit)[$key] ?? null;
    }

    /**
     * The element names and classes of a kit, as shipped.
     *
     * @return array<string, string>
     */
    public function map(string $kit): array
    {
        if (isset($this->maps[$kit])) {
            return $this->maps[$kit];
        }

        $path = dirname(__DIR__, 2).'/resources/ui/'.$kit.'.php';
        $map = in_array($kit, self::KITS, true) && $kit !== 'native' && is_file($path) ? require $path : [];

        return $this->maps[$kit] = is_array($map) ? array_filter($map, is_string(...)) : [];
    }
}
