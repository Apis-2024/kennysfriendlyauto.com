<?php

declare(strict_types=1);

namespace App\Support;

/** Public presentation rules; original inventory records and source files stay intact. */
final class PublicVehicleContent
{
    public static function isRestricted(string $text): bool
    {
        $text = html_entity_decode(strip_tags($text).' '.$text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/\b(?:VIN|vehicle identification(?: number)?|car\s*fax|auto\s*check|accidents?|collisions?)\b|\b[A-HJ-NPR-Z0-9]{17}\b/iu', $text) === 1
            || preg_match('/\b(?:mileage|odometer|[\d,.]+\s*(?:miles?|mi\b))\b/iu', $text) === 1;
    }

    public static function clean(?string $copy): ?string
    {
        if ($copy === null || ! self::isRestricted($copy)) {
            return $copy;
        }

        // Split at block and sentence boundaries to keep unrelated specifications.
        $copy = preg_replace('~</(?:p|div|li|h[1-6]|tr)>|<br\s*/?>~i', "\n", $copy);
        $copy = html_entity_decode(strip_tags($copy), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $parts = preg_split('/\R+|(?<=[.!?])\s+/u', $copy) ?: [];
        $parts = array_values(array_filter(array_map('trim', $parts), static fn (string $part): bool => $part !== '' && ! self::isRestricted($part)));

        return $parts === [] ? null : implode("\n", $parts);
    }
}
