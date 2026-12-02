<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\CaptureMetaAttribution;
use App\Support\PrivacyConsent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

final class PrivacyConsentController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $choice = $request->validate([
            'analytics' => ['required', 'boolean'],
            'marketing' => ['required', 'boolean'],
            'attribution' => ['sometimes', 'array:utm_source,utm_medium,utm_campaign,utm_content,utm_term,fbclid'],
            'attribution.*' => ['nullable', 'string', 'max:255'],
        ]);

        $consent = [
            'necessary' => true,
            'analytics' => (bool) $choice['analytics'],
            'marketing' => (bool) $choice['marketing'] && $request->header('Sec-GPC') !== '1',
            'policy_version' => PrivacyConsent::VERSION,
            'updated_at' => now()->toIso8601String(),
        ];

        Cookie::queue(Cookie::make(
            PrivacyConsent::COOKIE,
            json_encode($consent, JSON_THROW_ON_ERROR),
            PrivacyConsent::MAX_AGE_MINUTES,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        ));

        Cookie::queue(Cookie::forget(PrivacyConsent::LEGACY_COOKIE));
        Cookie::queue(Cookie::forget('cookie_consent_status'));
        Cookie::queue(Cookie::forget('cookie_marketing_consent'));

        if ($consent['marketing']) {
            CaptureMetaAttribution::capture($request, $choice['attribution'] ?? []);
        }

        if (! $consent['marketing']) {
            foreach (['_fbp', '_fbc', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $name) {
                Cookie::queue(Cookie::forget($name));
            }
        }

        return response()->json(['preferences' => $consent]);
    }
}
