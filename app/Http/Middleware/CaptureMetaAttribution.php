<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\PrivacyConsent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

final class CaptureMetaAttribution
{
    private const KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->header('Sec-GPC') === '1') {
            foreach (['_fbp', '_fbc', ...self::KEYS] as $name) {
                Cookie::queue(Cookie::forget($name));
            }
        }
        if ($request->is('privacy/consent') || ! PrivacyConsent::allowsMarketing($request)) {
            return $response;
        }

        self::capture($request, $request->query());

        return $response;
    }

    public static function capture(Request $request, array $parameters): void
    {
        $hasAttribution = collect(self::KEYS)->contains(fn ($key) => filled($request->cookie($key)));
        if (! $hasAttribution) {
            foreach (self::KEYS as $key) {
                $value = $parameters[$key] ?? null;
                if (is_string($value) && $value !== '') {
                    Cookie::queue(Cookie::make($key, mb_substr($value, 0, 255), 43200, '/', null, $request->isSecure(), true, false, 'lax'));
                }
            }
        }
        $fbclid = $parameters['fbclid'] ?? null;
        if (is_string($fbclid) && preg_match('/\A[A-Za-z0-9_-]{1,255}\z/', $fbclid) && ! $request->cookie('_fbc')) {
            Cookie::queue(Cookie::make('_fbc', 'fb.1.'.(int) (microtime(true) * 1000).'.'.$fbclid, 129600, '/', null, $request->isSecure(), false, false, 'lax'));
        }
    }
}
