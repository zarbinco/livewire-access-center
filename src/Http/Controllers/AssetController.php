<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Zarbinco\AccessCenter\Support\Assets;

/**
 * Serves the package's built CSS and JS, so apps need no publish step.
 */
final class AssetController
{
    public function __invoke(Request $request, Assets $assets, string $file): BinaryFileResponse
    {
        $path = $assets->path($file);

        abort_if($path === null, 404);

        $response = new BinaryFileResponse($path, 200, [
            'Content-Type' => $assets->contentType($file),
            'X-Content-Type-Options' => 'nosniff',
        ], true, null, false, true);

        if ($request->query('v') === $assets->version($file)) {
            $response->headers->set('Cache-Control', 'public, max-age=31536000, immutable');
        } else {
            $response->headers->set('Cache-Control', 'public, no-cache');
        }

        $response->isNotModified($request);

        return $response;
    }
}
