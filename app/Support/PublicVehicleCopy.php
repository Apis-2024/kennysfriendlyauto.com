<?php

declare(strict_types=1);

namespace App\Support;

final class PublicVehicleCopy
{
    public static function restricted(?string $text): bool
    {
        return $text !== null && preg_match('/\b(?:VIN|Car\s*fax|accident\w*|collision\w*|odometer|mileage)\b|\b[A-HJ-NPR-Z0-9]{17}\b/i', html_entity_decode(strip_tags($text))) === 1;
    }

    public static function clean(?string $text): ?string
    {
        if ($text === null || ! self::restricted($text)) {
            return $text;
        }
        // Drop restricted HTML blocks or plain-text statements; never rewrite facts.
        $text = preg_replace_callback('~<(p|li|tr|div|h[1-6])\b[^>]*>.*?</\1>~is', static fn (array $match): string => self::restricted($match[0]) ? '' : $match[0], $text);
        $parts = preg_split('/(?<=[.!?])\s+|\r?\n/', $text);

        return trim(implode("\n", array_filter($parts, static fn (string $part): bool => ! self::restricted($part))));
    }
}
