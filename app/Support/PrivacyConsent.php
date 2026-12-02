<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

final class PrivacyConsent
{
    public const COOKIE = 'ms_auto_privacy_preferences';

    public const LEGACY_COOKIE = 'msm_privacy_preferences';

    public const VERSION = '2';

    public const MAX_AGE_MINUTES = 60 * 24 * 180;

    public static function fromRequest(Request $request): ?array
    {
        $raw = $request->cookie(self::COOKIE);
        if (! is_string($raw)) {
            $raw = $request->cookie(self::LEGACY_COOKIE);
        }
        if (! is_string($raw)) {
            return null;
        }

        $consent = json_decode($raw, true);
        if (! is_array($consent)
            || ($consent['policy_version'] ?? null) !== self::VERSION
            || ($consent['necessary'] ?? null) !== true
            || ! is_bool($consent['analytics'] ?? null)
            || ! is_bool($consent['marketing'] ?? null)
            || ! is_string($consent['updated_at'] ?? null)) {
            return null;
        }

        try {
            $updatedAt = CarbonImmutable::parse($consent['updated_at']);
        } catch (\Throwable) {
            return null;
        }

        if ($updatedAt->isFuture() || $updatedAt->addMinutes(self::MAX_AGE_MINUTES)->isPast()) {
            return null;
        }

        if ($request->header('Sec-GPC') === '1') {
            $consent['marketing'] = false;
        }

        return $consent;
    }

    public static function allowsMarketing(Request $request): bool
    {
        return self::fromRequest($request)['marketing'] ?? false;
    }
}
