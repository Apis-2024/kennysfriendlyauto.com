<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Vehicle;
use RuntimeException;

final class SelectiveVehicleNameMatcher
{
    public static function key(string $value): string
    {
        $value = mb_strtolower($value);
        // These are spelling aliases, never removal of performance/trim tokens such as R.
        $value = preg_replace('/\bmercedes[\s\p{Pd}]+(?:benz|amg)\b/u', 'mercedes', $value);
        $value = preg_replace('/\bchevy\b/u', 'chevrolet', $value);
        $value = preg_replace('/\b(?:all[\s\p{Pd}]+wheel[\s\p{Pd}]+drive)\b/u', 'awd', $value);
        $value = preg_replace('/\b(?:four|4)[\s\p{Pd}]+wheel[\s\p{Pd}]+drive\b/u', '4wd', $value);
        $value = preg_replace('/\b4\s*[x×]\s*4\b/u', '4wd', $value);
        $value = preg_replace('/\bf[\s\p{Pd}]*([1-5]50)\b/u', 'f$1', $value);
        $value = preg_replace('/\b(\d{4})[\s\p{Pd}]*hd\b/u', '$1 hd', $value);
        $value = preg_replace('/\boffroad\b/u', 'off road', $value);
        $value = preg_replace('/\br\s*\/\s*t\b/u', 'rt', $value);
        $value = preg_replace('/\b([viwh])[\s\p{Pd}]+(\d{1,2})\b/u', '$1$2', $value);
        $value = preg_replace_callback('/\b(?:super\s+crew|crew\s+cab|double\s+cab)\b/u', self::joinedCab(...), $value);
        $words = preg_split('/[^\pL\pN]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);
        sort($words);

        return implode(' ', $words);
    }

    private static function joinedCab(array $match): string
    {
        return str_replace(' ', '', $match[0]);
    }

    public static function assertConsistent(Vehicle $vehicle, array $row): void
    {
        $name = $row['Name'];
        if (self::key($vehicle->name) === '' || self::key($vehicle->name) !== self::key($name)) {
            throw new RuntimeException('Full normalized title does not match; approximate names are suggestions only.');
        }
        preg_match_all('/\b(?:19|20)\d{2}\b/', $name, $years);
        if (count($years[0]) !== 1 || (int) $years[0][0] !== $vehicle->year) {
            throw new RuntimeException('Title year conflicts with the database year or is missing/ambiguous.');
        }
        $titleTokens = explode(' ', self::key($name));
        $make = $vehicle->make?->name ?? '';
        $model = $vehicle->vehicleModel?->name ?? '';
        if (self::key($make) === 'dodge' && self::key($model) === 'ram') {
            $make = 'Ram';
        }
        // The existing catalogue uses G Wagen as the model for a specifically titled G63.
        if (in_array(self::key($model), ['g wagen', 'g wagon', 'class g'], true) && in_array('g63', $titleTokens, true)) {
            $model = 'G63';
        }
        foreach (['make' => $make, 'model' => $model] as $field => $value) {
            $tokens = explode(' ', self::key($value));
            if ($value === '' || array_diff($tokens, $titleTokens) !== []) {
                throw new RuntimeException('Database '.$field.' contradicts the matched title or is unavailable.');
            }
        }
        foreach ($vehicle->features ?? [] as $feature) {
            $label = is_array($feature) ? ($feature['label'] ?? '') : $feature;
            if (is_string($label) && preg_match('/\Atrim\s*:\s*(.+)\z/i', $label, $match)
                && ! in_array(strtolower(trim($match[1])), ['unknown', 'none', 'n/a'], true)
                && array_diff(explode(' ', self::key($match[1])), $titleTokens) !== []) {
                throw new RuntimeException('Database trim contradicts the matched title.');
            }
        }
        if (! isset($row['drivetrain'])) {
            foreach (['4wd', 'awd', 'fwd', 'rwd'] as $drive) {
                if (in_array($drive, $titleTokens, true)) {
                    $row['drivetrain'] = $drive;
                }
            }
        }
        if (! isset($row['body_type'])) {
            foreach (['coupe', 'sedan', 'convertible', 'truck', 'hatchback', 'wagon', 'van', 'suv'] as $body) {
                if (in_array($body, $titleTokens, true)) {
                    $row['body_type'] = $body;
                }
            }
        }
        // Compare explicit engine evidence in the title without guessing from the model family.
        foreach (['/\b(\d+\.\d+)\s*[- ]?\s*(?:liters?|litres?|l)\b/i', '/\b([viwh][\s-]?\d{1,2})\b/i'] as $pattern) {
            if (preg_match($pattern, $name, $csvEngine) && preg_match($pattern, (string) $vehicle->engine, $storedEngine)
                && self::key($csvEngine[1]) !== self::key($storedEngine[1])) {
                throw new RuntimeException('Explicit title engine specification contradicts the database engine.');
            }
        }
        foreach (['exterior_color', 'mileage', 'body_type', 'engine', 'drivetrain'] as $field) {
            $csv = $row[$field] ?? '';
            $stored = $vehicle->{$field};
            if ($csv === '' || $stored === null || $stored === '' || in_array(strtolower($csv), ['unknown', 'n/a', 'none'], true)
                || in_array(strtolower((string) $stored), ['unknown', 'n/a', 'none'], true)) {
                continue;
            }
            if (self::attribute($field, (string) $stored) !== self::attribute($field, $csv)) {
                throw new RuntimeException('Additional '.$field.' contradicts the matched database vehicle.');
            }
        }
    }

    private static function attribute(string $field, string $value): string
    {
        if ($field === 'mileage') {
            $value = preg_replace('/(?:miles|mi)\s*\z/i', '', $value);
            $value = str_replace([',', ' '], '', trim($value));
            if (! preg_match('/\A\d+\z/', $value)) {
                throw new RuntimeException('Mileage comparison requires a valid value in miles.');
            }

            return ltrim($value, '0') ?: '0';
        }
        if ($field === 'body_type') {
            $value = str_ireplace(['sport utility vehicle', 'sport utility', 'pickup truck', 'pickup'], ['suv', 'suv', 'truck', 'truck'], $value);
        }
        if ($field === 'engine') {
            $value = preg_replace('/\b(\d+(?:\.\d+)?)\s*(?:liters?|litres?|l)\b/i', '$1 liter', $value);
        }

        return self::key($value);
    }
}
