<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureCatalogPreviewAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('inventory.preview.enabled'), 404);

        if (app()->environment('local') && in_array($request->ip(), ['127.0.0.1', '::1'], true)) {
            $request->attributes->set('catalog_preview', true);

            return $next($request);
        }

        $configuredToken = trim((string) config('inventory.preview.token'));
        abort_unless(strlen($configuredToken) >= 32, 404);

        $providedToken = trim($request->string('preview_token')->toString());
        if ($providedToken !== '' && hash_equals($configuredToken, $providedToken)) {
            $request->session()->put('catalog_preview_authorized', true);

            return redirect()->to($request->fullUrlWithoutQuery('preview_token'));
        }

        abort_unless($request->session()->get('catalog_preview_authorized') === true, 404);

        $request->attributes->set('catalog_preview', true);

        return $next($request);
    }
}
