<?php

declare(strict_types=1);

namespace App\Support;

/** Preserve disclosures even when they mention a dealer, lender or emissions. */
final class PreparedVehicleDescription
{
    public static function clean(string $text): string
    {
        $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $text);
        $text = preg_replace('~</(?:p|div|li)>|<br\s*/?>~i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line);
            if (preg_match('/^(?:DOUG[’\']S TAKE|SELLER:?|SELLER TYPE:?|LOCATION:|AUCTION (?:ENDS|ENDED)|BID NOW)/i', $line)) {
                continue;
            }
            $parts = preg_split('/(?<=[.!?])\s+(?=[A-Z])/', $line);
            $kept = [];
            foreach ($parts as $part) {
                // Redact contact fragments, retaining the rest of a disclosure sentence.
                $part = preg_replace('~https?://\S+|www\.\S+|[\w.+-]+@[\w.-]+|(?:\+?1[ .-]?)?\(?\d{3}\)?[ .-]\d{3}[ .-]\d{4}|\b\d+\s+[A-Za-z0-9 .]+\s(?:Street|St\.|Road|Rd\.|Avenue|Ave\.|Blvd|Highway)\b~i', '[contact removed]', $part);
                $disclosure = preg_match('/\b(?:damage|flaws?|defect|accident|emissions|not pass|not available|title|lien|loan on|pay.?off|paid off|repaired|replaced|servic(?:e|ing)|recall|restriction|warranty|void)\b/i', $part);
                $promo = preg_match('/\b(?:auction|no reserve|winning bidder|placing a bid|cars\s*&\s*bids|carsandbids|bring a trailer|financing available|apply for|monthly payments?|visit us|call us|contact (?:us|the seller)|showroom|our dealership|dealer financing|\[contact removed\])\b/i', $part);
                if ($promo && ! $disclosure) {
                    continue;
                }
                // Remove auction instructions after technical or title disclosures.
                $part = preg_replace('/^Please note that\s*/i', '', $part);
                $part = str_ireplace(['prior to placing a bid', 'to the winning bidder'], ['', ''], $part);
                if (trim($part) !== '') {
                    $kept[] = trim($part);
                }
            }
            $lines[] = implode(' ', $kept);
        }

        return trim(preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));
    }

    public static function html(string $clean): string
    {
        $blocks = [];
        foreach (preg_split('/\n\s*\n/', $clean) as $paragraph) {
            $blocks[] = '<p>'.nl2br(e($paragraph), false).'</p>';
        }

        return VehicleDescriptionSanitizer::sanitize(implode("\n", $blocks));
    }
}
