<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Support\PreparedVehicleDescription;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/** Reads prepared records only. Never reads CSV, writes files or skips invalid vehicles. */
final class PreparedInventoryReader
{
    private array $validatedImages = [];

    public function read(string $source): array
    {
        $root = realpath($source);
        if ($root === false || ! is_dir($root) || ! is_readable($root)) {
            throw new RuntimeException('Missing or unreadable import source.');
        }
        $directories = File::directories($root);
        sort($directories, SORT_NATURAL);
        $plans = $errors = $warnings = $vins = $stocks = $hashes = [];
        $photos = 0;
        foreach ($directories as $directory) {
            try {
                $this->within($directory, $root);
                $r = $this->json($directory.'/record.json', $root, $hashes);
                $manifest = $this->json($directory.'/manifest.json', $root, $hashes);
                $info = $this->contents($directory.'/info.txt', $root, $hashes);
                $description = $this->contents($directory.'/description.txt', $root, $hashes);
                $vin = strtoupper($this->text($r['vin'] ?? null, 'VIN'));
                if (! preg_match('/\A[A-HJ-NPR-Z0-9]{17}\z/', $vin) || isset($vins[$vin])) {
                    throw new RuntimeException('Invalid or duplicate VIN.');
                }
                $vins[$vin] = true;
                $stock = $this->text($this->alias($r, 'stock_number', 'stock'), 'stock_number');
                if (isset($stocks[strtoupper($stock)])) {
                    throw new RuntimeException('Duplicate stock_number.');
                }
                $stocks[strtoupper($stock)] = true;
                $price = $this->alias($r, 'price', 'price_usd');
                if (! is_scalar($price) || ! preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/', (string) $price) || (float) $price <= 0) {
                    throw new RuntimeException('Missing or invalid positive retail price.');
                }
                $year = filter_var($r['year'] ?? null, FILTER_VALIDATE_INT);
                if ($year === false || $year < 1900 || $year > (int) date('Y') + 1) {
                    throw new RuntimeException('Invalid year.');
                }
                $make = $this->text($r['make'] ?? null, 'make');
                $model = $this->text($r['model'] ?? null, 'model');
                // Known page-action artifact in the supplied preparation output.
                if (str_ends_with($model, 'Save')) {
                    $warnings[] = basename($directory).': removed trailing page action Save from model '.$model;
                    $model = $this->text(substr($model, 0, -4), 'model');
                }
                if (Str::slug($make) === '' || Str::slug($model) === '') {
                    throw new RuntimeException('Make/model cannot produce a taxonomy slug.');
                }
                $name = $this->text($r['name'] ?? $r['title'] ?? implode(' ', array_filter([$year, $make, $model, $r['trim'] ?? null])), 'name');
                $slug = Str::slug($name).'-'.strtolower($vin);
                if (strlen($slug) > 255) {
                    throw new RuntimeException('Vehicle slug exceeds schema capacity.');
                }
                $mileage = $r['mileage_mi'] ?? $r['mileage'] ?? null;
                if ($mileage !== null) {
                    $mileage = filter_var(str_replace(',', '', (string) $mileage), FILTER_VALIDATE_INT);
                    if ($mileage === false || $mileage < 0 || $mileage > 4294967295) {
                        throw new RuntimeException('Invalid mileage.');
                    }
                }
                foreach (['status' => 'available', 'is_active' => true, 'price_on_request' => false, 'published' => true] as $key => $expected) {
                    if (array_key_exists($key, $r) && $r[$key] !== $expected) {
                        throw new RuntimeException('Conflicting publication field: '.$key);
                    }
                }
                $features = [];
                // JSON is authoritative; info.txt supplies missing structured specifications only.
                $infoFields = [];
                foreach (preg_split('/\R/', $info) as $line) {
                    if (preg_match('/^([^:]+):\s*(.+)$/', $line, $match)) {
                        $infoFields[strtolower(trim($match[1]))] = trim($match[2]);
                    }
                }
                if (isset($infoFields['vin']) && strtoupper($infoFields['vin']) !== $vin) {
                    throw new RuntimeException('info.txt VIN conflict.');
                }
                $data = ['name' => $name, 'slug' => $slug, 'vin' => $vin, 'stock_number' => $stock, 'year' => $year,
                    'price' => number_format((float) $price, 2, '.', ''), 'mileage' => $mileage,
                    'status' => 'available', 'is_active' => true, 'is_featured' => false, 'price_on_request' => false,
                    'condition' => $r['condition'] ?? 'used'];
                if (! in_array($data['condition'], ['used', 'new', 'certified'], true)) {
                    throw new RuntimeException('Invalid vehicle condition.');
                }
                foreach (['engine' => 'engine', 'transmission' => 'transmission', 'drivetrain' => 'drivetrain', 'body_type' => 'body style',
                    'exterior_color' => 'exterior color', 'interior_color' => 'interior color', 'fuel_type' => 'fuel type'] as $key => $label) {
                    $value = $r[$key] ?? $infoFields[$label] ?? null;
                    $data[$key] = $value === null || $value === '' ? null : $this->text($value, $key);
                    if ($data[$key] !== null && in_array($key, ['transmission', 'drivetrain', 'body_type', 'fuel_type'], true)) {
                        $raw = $data[$key];
                        $data[$key] = $this->normalize($key, $raw);
                        if ($data[$key] !== $raw) {
                            $features[] = ['label' => ucwords(str_replace('_', ' ', $key)).': '.$raw];
                        }
                    }
                }
                foreach (['trim' => $r['trim'] ?? null, 'title status' => $infoFields['title status'] ?? null] as $key => $value) {
                    if (is_string($value) && trim($value) !== '') {
                        $features[] = ['label' => ucfirst($key).': '.PreparedVehicleDescription::clean($value)];
                    }
                }
                foreach (($r['features'] ?? []) as $feature) {
                    $label = PreparedVehicleDescription::clean(is_array($feature) ? ($feature['label'] ?? '') : (string) $feature);
                    if ($label !== '') {
                        $features[] = ['label' => $label];
                    }
                }
                $text = trim($description) !== '' ? $description : (string) ($r['description'] ?? '');
                foreach (($r['sections'] ?? []) as $section => $content) {
                    if (is_string($content) && ! str_contains($text, trim($content))) {
                        $text .= "\n\n".strtoupper(str_replace('_', ' ', $section))."\n\n".$content;
                    }
                }
                $clean = PreparedVehicleDescription::clean($text);
                if ($clean === '') {
                    throw new RuntimeException('Missing publishable description.');
                }
                $data['description'] = PreparedVehicleDescription::html($clean);
                $data['features'] = $features;
                $data['short_description'] = Str::limit(Str::squish($clean), 250);
                $data['seo_title'] = $name;
                $data['seo_description'] = $data['short_description'];
                foreach (['vin' => $vin, 'stock_number' => $stock, 'price_usd' => (string) $price] as $key => $expected) {
                    if (isset($manifest[$key]) && (string) $manifest[$key] !== $expected) {
                        throw new RuntimeException('Manifest identity conflict: '.$key);
                    }
                }
                $entries = $manifest['photos'] ?? [];
                if (! is_array($entries) || $entries === []) {
                    throw new RuntimeException('Empty photo manifest.');
                }
                usort($entries, static fn ($a, $b) => ($a['gallery_position'] ?? 0) <=> ($b['gallery_position'] ?? 0));
                $images = $seen = [];
                foreach ($entries as $index => $entry) {
                    $filename = $entry['output'] ?? basename($entry['variants']['large'] ?? '');
                    if (! preg_match('/\A[0-9]+\.webp\z/', $filename) || isset($seen[$filename])
                        || ($entry['gallery_position'] ?? null) !== $index + 1) {
                        throw new RuntimeException('Ambiguous photo identity or non-contiguous gallery order.');
                    }
                    $seen[$filename] = true;
                    $variants = [];
                    foreach (['thumb', 'medium', 'large'] as $variant) {
                        $relative = $variant.'/'.$filename;
                        if (($entry['variants'][$variant] ?? null) !== $relative) {
                            throw new RuntimeException('Variant filename mismatch.');
                        }
                        $path = $directory.'/'.$relative;
                        $this->within($path, $root);
                        $hash = hash_file('sha256', $path);
                        if (! isset($this->validatedImages[$hash])) {
                            $size = @getimagesize($path);
                            $decoded = $size !== false && $size[2] === IMAGETYPE_WEBP ? @imagecreatefromwebp($path) : false;
                            if ($size === false || $size[0] < 1 || $size[1] < 1 || $decoded === false) {
                                throw new RuntimeException('Invalid WebP: '.$relative);
                            }
                            unset($decoded);
                            $this->validatedImages[$hash] = true;
                        }
                        $hashes[substr($path, strlen($root) + 1)] = $hash;
                        $variants[$variant] = ['source' => $path, 'hash' => $hash];
                    }
                    $images[$filename] = $variants;
                }
                foreach (['thumb', 'medium', 'large'] as $variant) {
                    $actual = array_map('basename', glob($directory.'/'.$variant.'/*.webp') ?: []);
                    sort($actual);
                    $expected = array_keys($images);
                    sort($expected);
                    if ($actual !== $expected) {
                        throw new RuntimeException('Unmapped or missing WebP files in '.$variant);
                    }
                }
                $photos += count($images);
                $plans[] = compact('data', 'make', 'model', 'images');
            } catch (\Throwable $exception) {
                $errors[] = basename($directory).': '.$exception->getMessage();
            }
        }
        if ($directories === []) {
            $errors[] = 'No prepared vehicle directories found.';
        }
        ksort($hashes);

        return ['source' => $root, 'incoming' => count($directories), 'valid' => count($plans), 'invalid' => count($directories) - count($plans),
            'photos' => $photos, 'webp_files' => $photos * 3, 'errors' => $errors, 'warnings' => $warnings,
            'source_fingerprint' => hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR)), 'plans' => $plans];
    }

    private function normalize(string $key, string $value): string
    {
        $lower = strtolower($value);

        return match ($key) {
            'transmission' => str_contains($lower, 'automatic') ? 'automatic' : (str_contains($lower, 'manual') ? 'manual' : $lower),
            'body_type' => $lower === 'suv/crossover' ? 'suv' : $lower,
            // Keep ambiguous 4WD/AWD as supplied; do not invent a specific drive system.
            'drivetrain' => match ($lower) {
                'rear-wheel drive' => 'rwd', 'front-wheel drive' => 'fwd', '4x4' => '4wd', default => $lower
            },
            default => $lower,
        };
    }

    private function alias(array $r, string $primary, string $alias): mixed
    {
        $equivalentPrice = $primary === 'price' && isset($r[$primary], $r[$alias])
            && is_numeric($r[$primary]) && is_numeric($r[$alias]) && (float) $r[$primary] === (float) $r[$alias];
        if (isset($r[$primary], $r[$alias]) && ! $equivalentPrice && (string) $r[$primary] !== (string) $r[$alias]) {
            throw new RuntimeException('Conflicting aliases: '.$primary.' / '.$alias);
        }

        return $r[$primary] ?? $r[$alias] ?? null;
    }

    private function text(mixed $value, string $field): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 255) {
            throw new RuntimeException('Missing or invalid '.$field);
        }

        return trim($value);
    }

    private function within(string $path, string $root): void
    {
        $real = realpath($path);
        if ($real === false || ! is_readable($real) || ! str_starts_with($real, $root.'/') || is_link($path)) {
            throw new RuntimeException('Missing, unreadable or unsafe source: '.basename($path));
        }
    }

    private function contents(string $path, string $root, array &$hashes): string
    {
        $this->within($path, $root);
        $value = file_get_contents($path);
        if ($value === false || trim($value) === '') {
            throw new RuntimeException('Empty source: '.basename($path));
        }
        $hashes[substr($path, strlen($root) + 1)] = hash('sha256', $value);

        return $value;
    }

    private function json(string $path, string $root, array &$hashes): array
    {
        $data = json_decode($this->contents($path, $root, $hashes), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($data) || array_is_list($data)) {
            throw new RuntimeException('Expected JSON object: '.basename($path));
        }

        return $data;
    }
}
