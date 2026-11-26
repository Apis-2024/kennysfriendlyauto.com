<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\VehicleImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class VehicleImageVariantsTest extends TestCase
{
    public function test_gallery_variants_resolve_from_both_public_images_and_storage(): void
    {
        $publicPath = sys_get_temp_dir().'/gallery-variants-'.bin2hex(random_bytes(8));
        $this->app->usePublicPath($publicPath);
        Storage::fake('public');

        try {
            foreach (['images/vehicles/car', 'vehicles/car'] as $directory) {
                foreach (['thumb', 'medium', 'large'] as $size) {
                    $path = $directory.'/'.$size.'/001.webp';
                    if (str_starts_with($directory, 'images/')) {
                        File::ensureDirectoryExists(dirname(public_path($path)));
                        File::put(public_path($path), 'image');
                    } else {
                        Storage::disk('public')->put($path, 'image');
                    }
                }

                $image = new VehicleImage(['path' => $directory.'/large/001.webp']);
                $this->assertStringEndsWith('/large/001.webp', $image->url);
                $this->assertStringEndsWith('/thumb/001.webp', $image->thumb_url);
                $this->assertStringEndsWith('/medium/001.webp', $image->medium_url);
            }
        } finally {
            File::deleteDirectory($publicPath);
        }
    }

    public function test_missing_variants_preserve_original_external_and_placeholder_fallbacks(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('vehicles/car/large/001.webp', 'image');

        foreach (['vehicles/car/large/001.webp', 'https://example.com/large/001.webp', 'vehicles/missing/large/001.webp', null] as $path) {
            $image = new VehicleImage(['path' => $path]);
            $this->assertSame($image->url, $image->thumb_url);
            $this->assertSame($image->url, $image->medium_url);
        }
    }
}
