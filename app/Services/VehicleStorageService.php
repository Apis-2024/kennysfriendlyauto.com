<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Vehicle;
use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class VehicleStorageService
{
    public function __construct(private readonly Filesystem $files) {}

    /** @return array{references: int, copied: int, public_images: int, placeholders: int} */
    public function verify(bool $repair = false): array
    {
        $target = storage_path('app/public');
        $link = public_path('storage');
        if (config('filesystems.disks.public.driver') !== 'local'
            || rtrim((string) config('filesystems.disks.public.root'), '/') !== rtrim($target, '/')) {
            throw new RuntimeException('The public disk must use the local storage/app/public directory.');
        }
        if (! is_link($link) && file_exists($link)) {
            throw new RuntimeException('public/storage is a real file or directory. Preserve its contents and resolve the conflict manually.');
        }
        if (! is_dir($target)) {
            if (! $repair || ! $this->files->makeDirectory($target, 0775, true, true)) {
                throw new RuntimeException('storage/app/public is missing. Run inventory:storage-check --repair with the deployment account.');
            }
        }
        if (is_link($link)) {
            if (realpath($link) !== realpath($target)) {
                throw new RuntimeException('public/storage points to the wrong target. No existing link or files were removed.');
            }
        } elseif (! $repair || ! symlink($target, $link)) {
            throw new RuntimeException('public/storage is missing. Run inventory:storage-check --repair to create the link.');
        }
        if (! is_readable($target) || ! is_writable($target)) {
            throw new RuntimeException('storage/app/public must be readable and writable by the deployment account; grant the PHP-FPM group access without chmod 777.');
        }

        $report = ['references' => 0, 'copied' => 0, 'public_images' => 0, 'placeholders' => 0];
        $errors = [];
        Vehicle::query()->with('images')->orderBy('id')->chunkById(100, function ($vehicles) use ($repair, $target, $link, &$report, &$errors): void {
            foreach ($vehicles as $vehicle) {
                $references = [['path' => $vehicle->main_image, 'label' => 'main_image']];
                foreach ($vehicle->images as $image) {
                    $references[] = ['path' => $image->path, 'label' => 'gallery #'.$image->id];
                }
                foreach ($references as $reference) {
                    $path = $reference['path'];
                    if ($path === null || $path === '') {
                        $report['placeholders']++;

                        continue;
                    }
                    $report['references']++;
                    try {
                        $this->verifyImage($path, $repair, $target, $link, $report);
                    } catch (RuntimeException $exception) {
                        $errors[] = 'Vehicle #'.$vehicle->id.' '.$reference['label'].': '.$exception->getMessage();
                    }
                }
            }
        });
        if ($errors !== []) {
            throw new RuntimeException(implode("\n", $errors));
        }

        return $report;
    }

    private function verifyImage(string $path, bool $repair, string $target, string $link, array &$report): void
    {
        if (str_contains($path, '\\') || str_contains($path, "\0") || str_starts_with($path, '/')
            || preg_match('~(^|/)\.{1,2}(/|$)|[%?#:\x00-\x1f\x7f]~', $path)) {
            throw new RuntimeException('Unsupported image path; use a local public or storage-relative image.');
        }
        // Prepared public images already have a supported, stable /images/ URL.
        // Keep that mapping instead of copying thousands of unused variants.
        if (str_starts_with($path, 'images/')) {
            if (! is_file(public_path($path)) || ! is_readable(public_path($path))) {
                throw new RuntimeException('Missing or unreadable public image: '.$path);
            }
            $this->assertWithin(public_path($path), public_path());
            $report['public_images']++;

            return;
        }

        $destination = $target.'/'.$path;
        $this->assertWithin($destination, $target);
        if (! is_file($destination) && $repair && str_starts_with($path, 'vehicles/')) {
            foreach ([public_path($path), public_path('images/'.$path)] as $source) {
                if (! is_file($source) || ! is_readable($source)) {
                    continue;
                }
                $this->assertWithin($source, public_path());
                $this->files->ensureDirectoryExists(dirname($destination), 0775);
                // Stage beside the destination, then publish atomically without
                // replacing an upload that arrived while we were copying.
                $temporary = dirname($destination).'/.vehicle-copy-'.bin2hex(random_bytes(16));
                $output = @fopen($temporary, 'x+b');
                if ($output === false) {
                    throw new RuntimeException('Cannot stage missing image: '.$path);
                }
                $input = fopen($source, 'rb');
                try {
                    if ($input === false || stream_copy_to_stream($input, $output) !== filesize($source)) {
                        throw new RuntimeException('Image copy was incomplete: '.$path);
                    }
                    fflush($output);
                    fclose($output);
                    $output = null;
                    if (! chmod($temporary, 0664)) {
                        throw new RuntimeException('Cannot set staged image permissions: '.$path);
                    }
                    if (@link($temporary, $destination)) {
                        $report['copied']++;
                    } elseif (! is_file($destination)) {
                        throw new RuntimeException('Cannot publish missing image without replacing a destination: '.$path);
                    }
                } finally {
                    if (is_resource($input)) {
                        fclose($input);
                    }
                    if (is_resource($output)) {
                        fclose($output);
                    }
                    // Never unlink the destination: another process may own it.
                    unlink($temporary);
                }
                break;
            }
        }
        if (! is_file($destination) || ! is_readable($destination)) {
            throw new RuntimeException('Missing or unreadable storage image: '.$path.' (checked public/vehicles and public/images/vehicles for matching source paths).');
        }
        $this->assertWithin($destination, $target);
        if (realpath($link.'/'.$path) !== realpath($destination)) {
            throw new RuntimeException('Public storage URL does not resolve to the expected image: '.$path);
        }
    }

    private function assertWithin(string $path, string $root): void
    {
        // Check the closest existing ancestor before making any directories or files.
        // An existing vehicles/ symlink must never redirect copying outside the root.
        $ancestor = $path;
        while (! file_exists($ancestor) && ! is_link($ancestor)) {
            $ancestor = dirname($ancestor);
        }
        $resolved = realpath($ancestor);
        $resolvedRoot = realpath($root);
        if ($resolved === false || $resolvedRoot === false
            || ($resolved !== $resolvedRoot && ! str_starts_with($resolved, $resolvedRoot.DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('Image path resolves outside its public storage root. No file was copied.');
        }
    }
}
