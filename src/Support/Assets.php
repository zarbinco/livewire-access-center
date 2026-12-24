<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;

/**
 * The built CSS and JS in resources/dist, and the URLs they are served at.
 */
final class Assets
{
    /**
     * Files that may be served, with their content types.
     *
     * @var array<string, string>
     */
    public const array FILES = [
        'access-center.css' => 'text/css; charset=utf-8',
        'access-center.js' => 'text/javascript; charset=utf-8',
    ];

    /** @var array<string, string> */
    private array $versions = [];

    public function __construct(
        private readonly Repository $config,
        private readonly UrlGenerator $url,
    ) {}

    /**
     * The absolute path of a servable file, or null for any other name.
     */
    public function path(string $file): ?string
    {
        if (! array_key_exists($file, self::FILES)) {
            return null;
        }

        $path = dirname(__DIR__, 2).'/resources/dist/'.$file;

        return is_file($path) ? $path : null;
    }

    public function contentType(string $file): string
    {
        return self::FILES[$file] ?? 'application/octet-stream';
    }

    /**
     * A short hash of the file's content, used to bust browser caches.
     */
    public function version(string $file): string
    {
        if (isset($this->versions[$file])) {
            return $this->versions[$file];
        }

        $path = $this->path($file);
        $hash = $path === null ? false : hash_file('xxh128', $path);

        return $this->versions[$file] = $hash === false ? '0' : substr($hash, 0, 12);
    }

    public function url(string $file): string
    {
        $base = $this->config->get('access-center.assets_url');

        if (is_string($base) && $base !== '') {
            return rtrim($base, '/').'/'.$file.'?v='.$this->version($file);
        }

        return $this->url->route('access-center.asset', ['file' => $file, 'v' => $this->version($file)], false);
    }
}
