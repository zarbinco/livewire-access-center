<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Support;

use Illuminate\Contracts\Config\Repository;

/**
 * The icons the page can show: Heroicons (MIT) that ship with the package,
 * plus icons the app adds in config('access-center.icons') as an SVG file
 * path or, when the app uses blade-icons, as 'blade:<icon name>'.
 */
final class Icons
{
    /**
     * Built-in icons offered for roles, unless the config lists others.
     *
     * @var list<string>
     */
    public const array ROLE_ICONS = [
        'shield-check', 'shield-exclamation', 'key', 'lock-closed', 'user', 'users', 'user-group', 'user-circle',
        'identification', 'briefcase', 'building-office', 'building-storefront', 'home', 'cog-6-tooth',
        'wrench-screwdriver', 'chart-bar', 'chart-pie', 'document-text', 'newspaper', 'pencil-square',
        'chat-bubble-left-right', 'megaphone', 'envelope', 'phone', 'truck', 'shopping-cart', 'shopping-bag',
        'credit-card', 'banknotes', 'receipt-percent', 'archive-box', 'cube', 'clipboard-document-check',
        'calendar-days', 'clock', 'star', 'sparkles', 'bolt', 'eye', 'globe-alt', 'academic-cap', 'beaker',
        'code-bracket', 'server-stack', 'lifebuoy', 'heart', 'flag', 'bell', 'camera', 'map-pin',
    ];

    /** @var array<string, string> */
    private array $rendered = [];

    public function __construct(private readonly Repository $config) {}

    /**
     * Names of the icons people can choose for a role.
     *
     * @return list<string>
     */
    public function roleChoices(): array
    {
        $configured = $this->config->get('access-center.roles.icons');
        $names = is_array($configured) ? array_values(array_filter($configured, is_string(...))) : self::ROLE_ICONS;

        return array_values(array_unique(array_filter(
            [...$names, ...array_keys($this->extra())],
            fn (string $name): bool => $this->has($name),
        )));
    }

    public function has(string $name): bool
    {
        return $this->source($name) !== null;
    }

    /**
     * The icon as inline SVG markup, or an empty string for an unknown name.
     */
    public function svg(string $name): string
    {
        if (isset($this->rendered[$name])) {
            return $this->rendered[$name];
        }

        $source = $this->source($name);
        $svg = '';

        if ($source !== null && str_starts_with($source, 'blade:')) {
            $svg = function_exists('svg') ? svg(substr($source, 6))->toHtml() : '';
        } elseif ($source !== null) {
            $svg = trim((string) file_get_contents($source));
        }

        return $this->rendered[$name] = $svg;
    }

    /**
     * Where an icon comes from: a file path, 'blade:<name>', or null.
     */
    private function source(string $name): ?string
    {
        $extra = $this->extra()[$name] ?? null;

        if ($extra !== null) {
            return str_starts_with($extra, 'blade:') || is_file($extra) ? $extra : null;
        }

        if (preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $name) !== 1) {
            return null;
        }

        $path = dirname(__DIR__, 2).'/resources/icons/'.$name.'.svg';

        return is_file($path) ? $path : null;
    }

    /**
     * @return array<string, string>
     */
    private function extra(): array
    {
        $icons = $this->config->get('access-center.icons', []);

        return is_array($icons) ? array_filter($icons, static fn (mixed $source, mixed $name): bool => is_string($name) && is_string($source), ARRAY_FILTER_USE_BOTH) : [];
    }
}
