<?php

declare(strict_types=1);

namespace App\Support;

final class ImportedVehicleDescription
{
    public static function clean(string $text): string
    {
        $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $text);
        $text = preg_replace('/<\/(?:p|div|li)>|<br\s*\/?>/i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\xc2\xa0"], ["\n", "\n", ' '], $text);
        $seen = [];
        $paragraphs = [];
        foreach (preg_split('/\n+|(?<=[.!?])\s+(?=[A-Z])/', $text) as $part) {
            $part = trim(preg_replace('/\s+/u', ' ', $part));
            // Reject complete promotional/contact sentences, never replace manufacturer names.
            if ($part === '' || preg_match('/https?:|www\.|[\w.+-]+@[\w.-]+|(?:\+?1[ .-]?)?\(?\d{3}\)?[ .-]\d{3}[ .-]\d{4}|\b(?:financ\w*|credit|loan|lender|monthly payments?|dealership|dealer|motors inc|auto sales|call us|contact us|visit us|our showroom|business hours|open (?:monday|daily)|\d+\s+[^,.]+\s(?:street|road|avenue|blvd|highway))\b/i', $part)) {
                continue;
            }
            $key = mb_strtolower($part);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $paragraphs[] = $part;
            }
        }

        return implode("\n\n", $paragraphs);
    }

    public static function html(string $text): string
    {
        $clean = self::clean($text);

        return VehicleDescriptionSanitizer::sanitize(implode('', array_map(
            static fn (string $paragraph): string => '<p>'.e($paragraph).'</p>',
            $clean === '' ? [] : explode("\n\n", $clean),
        )));
    }
}
