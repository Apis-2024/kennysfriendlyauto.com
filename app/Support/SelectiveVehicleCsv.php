<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class SelectiveVehicleCsv
{
    public static function read(string $path, bool $comparisonFields = false): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('CSV is missing or unreadable.');
        }
        $text = file_get_contents($path);
        $text = preg_replace('/\A\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            throw new RuntimeException('CSV must contain valid UTF-8 text.');
        }
        // Validate quoting as well as column count; fgetcsv alone accepts unclosed quotes.
        $field = '(?:"(?:[^\"]|"")*"|[^",\r\n]*)';
        $pattern = '/\G'.$field.'(?:,'.$field.')*(?:\r\n|\n|\r|\z)/';
        $offset = 0;
        $header = null;
        $rows = [];
        $required = ['Original Vin', 'final price', 'stock', 'Name', 'Our VIN'];
        while ($offset < strlen($text)) {
            if (! preg_match($pattern, $text, $match, 0, $offset) || $match[0] === '') {
                throw new RuntimeException('Malformed CSV quoting.');
            }
            $offset += strlen($match[0]);
            $values = str_getcsv(rtrim($match[0], "\r\n"), ',', '"', '');
            if ($header === null) {
                $header = array_map(static fn ($value) => trim((string) $value), $values);
                foreach ($required as $column) {
                    if (count(array_keys($header, $column, true)) !== 1) {
                        throw new RuntimeException('Missing or duplicate CSV column: '.$column);
                    }
                }

                continue;
            }
            if ($values === [null]) {
                continue;
            }
            if (count($values) !== count($header)) {
                throw new RuntimeException('Malformed CSV column count.');
            }
            $row = [];
            foreach ($required as $column) {
                $row[$column] = trim((string) $values[array_search($column, $header, true)]);
            }
            if ($comparisonFields) {
                foreach (['exterior_color' => ['exterior color', 'color'], 'mileage' => ['mileage', 'mileage mi'],
                    'body_type' => ['body type', 'body style'], 'engine' => ['engine'], 'drivetrain' => ['drivetrain', 'drive']] as $field => $aliases) {
                    foreach ($header as $index => $column) {
                        if (in_array(strtolower(str_replace('_', ' ', $column)), $aliases, true)) {
                            if (isset($row[$field])) {
                                throw new RuntimeException('Duplicate comparison column: '.$field);
                            }
                            $row[$field] = trim((string) $values[$index]);
                        }
                    }
                }
            }
            // This input includes decorative rows in unnamed columns below the inventory.
            if (implode('', $row) !== '') {
                $row['Original Vin'] = strtoupper($row['Original Vin']);
                $rows[] = $row;
            }
        }
        if ($rows === []) {
            throw new RuntimeException('CSV contains no vehicle rows.');
        }

        return $rows;
    }

    public static function price(string $value): string
    {
        $value = preg_replace('/[\s\x{00A0}]+/u', '', $value);
        if (! preg_match('/\A\$?([0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)(?:\.([0-9]{1,2}))?\z/', $value, $matches)) {
            throw new RuntimeException('Missing or invalid final price.');
        }
        $whole = ltrim(str_replace(',', '', $matches[1]), '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = str_pad($matches[2] ?? '', 2, '0');
        if (strlen($whole) > 10 || ($whole === '0' && $fraction === '00')) {
            throw new RuntimeException('Final price must be positive and fit decimal(12,2).');
        }

        return $whole.'.'.$fraction;
    }
}
