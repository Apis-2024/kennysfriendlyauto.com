<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\SelectiveWheelsVehicleImporter;
use App\Support\ImportedVehicleDescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SelectiveWheelsImportTest extends TestCase
{
    use RefreshDatabase;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = sys_get_temp_dir().'/selective-import-test-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->source);
        Storage::fake('public');
        if (DB::connection()->getDriverName() === 'pgsql') {
            $connection = DB::connection();
            config(['selective_import.production' => [
                'database' => $connection->getDatabaseName(), 'username' => $connection->getConfig('username'),
                'addresses' => ['127.0.0.1'], 'port' => (int) $connection->getConfig('port'),
            ]]);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->source);
        parent::tearDown();
    }

    private function fixture(string $folder = 'one', array $overrides = []): string
    {
        $dir = $this->source.'/'.$folder;
        File::ensureDirectoryExists($dir);
        $record = array_replace(['year' => 2024, 'make' => 'Ford', 'model' => 'F-150', 'trim' => 'Raptor', 'vin' => '1FTFW1RG0RFA12345',
            'price_usd' => '$42,500.50', 'mileage_mi' => '12,345', 'transmission' => '8-Speed Shiftable Automatic', 'drivetrain' => 'Awd', 'body_type' => 'Truck', 'fuel_type' => 'Unknown',
            'description' => 'Twin-turbo V6 engine. Twin-turbo V6 engine. Dealer financing available. Visit us at Old Auto Sales. Call us at 555-123-4567. Heated seats.',
            'installed_equipment' => ['INTERIOR' => ['Heated seats', 'Heated seats'], 'FACTORY OPTIONS' => ['Tow package']],
            'site_exclusions' => ['mileage' => ['001.jpg']],
            'site_photos' => [['file' => '001.jpg', 'source_photo' => '002.jpg'], ['file' => '002.jpg', 'source_photo' => '001.jpg'], ['file' => '003.jpg', 'source_photo' => '003.jpg']],
            'videos' => [['file' => 'bad.mp4']]], $overrides);
        File::put($dir.'/record.json', json_encode($record));
        $photos = [];
        foreach (['002.jpg', '001.jpg', '003.jpg'] as $index => $original) {
            $output = sprintf('%03d.webp', $index + 1);
            $variants = [];
            foreach (['thumb', 'medium', 'large'] as $variant) {
                File::ensureDirectoryExists($dir.'/'.$variant);
                $variants[$variant] = $variant.'/'.$output;
                $image = imagecreatetruecolor(2, 2);
                imagewebp($image, $dir.'/'.$variants[$variant]);
                imagedestroy($image);
            }
            $photos[] = ['source' => $original, 'site_photo' => sprintf('%03d.jpg', $index + 1), 'variants' => $variants];
        }
        File::put($dir.'/manifest.json', json_encode(['vin' => $record['vin'], 'photos' => $photos]));
        File::put($dir.'/bad.mp4', 'not a video');

        return $dir;
    }

    private function runImport(bool $dry = false, ?string $vin = null): array
    {
        return app(SelectiveWheelsVehicleImporter::class)->run($this->source, $dry, $vin);
    }

    public function test_full_import_variants_order_exclusions_normalization_and_idempotence(): void
    {
        $dir = $this->fixture();
        $before = hash_file('sha256', $dir.'/large/001.webp');
        $report = $this->runImport();
        $this->assertSame([], $report['errors']);
        $this->assertSame(1, $report['created']);
        $this->assertSame(2, $report['photos']);
        $vehicle = Vehicle::sole();
        $this->assertSame('42500.50', $vehicle->price);
        $this->assertSame(12345, $vehicle->mileage);
        $this->assertSame('automatic', $vehicle->transmission);
        $this->assertSame('awd', $vehicle->drivetrain);
        $this->assertSame('truck', $vehicle->body_type);
        $this->assertNull($vehicle->fuel_type);
        $this->assertSame('draft', $vehicle->status);
        $this->assertFalse($vehicle->is_active);
        $this->assertNull($vehicle->published_at);
        $this->assertStringContainsString('Twin-turbo V6', $vehicle->description);
        $this->assertStringNotContainsString('financing', $vehicle->description);
        $this->assertStringNotContainsString('Old Auto', $vehicle->description);
        $this->assertCount(5, $vehicle->features);
        $this->assertTrue($vehicle->images->first()->is_main);
        $this->assertSame([0, 1], $vehicle->images->pluck('sort_order')->all());
        foreach (['thumb', 'medium', 'large'] as $variant) {
            $path = str_replace('/large/', '/'.$variant.'/', $vehicle->main_image);
            Storage::disk('public')->assertExists($path);
            $this->assertSame(file_get_contents($dir.'/'.$variant.'/001.webp'), Storage::disk('public')->get($path));
        }
        $this->assertStringContainsString('/storage/', $vehicle->main_image_url);
        $this->assertStringContainsString('/thumb/', $vehicle->main_image_thumb_url);
        $this->assertStringContainsString('/medium/', $vehicle->main_image_medium_url);
        $this->assertSame($before, hash_file('sha256', $dir.'/large/001.webp'));
        $vehicle->update(['name' => 'Manual edit', 'is_featured' => true]);
        $files = Storage::disk('public')->allFiles();
        $this->assertSame(1, $this->runImport()['skipped']);
        $this->assertSame('Manual edit', $vehicle->fresh()->name);
        $this->assertTrue($vehicle->fresh()->is_featured);
        $this->assertSame($files, Storage::disk('public')->allFiles());
        $this->assertCount(6, $files);
    }

    public function test_dry_run_missing_optional_fields_and_source_codes(): void
    {
        $this->fixture(overrides: ['price_usd' => null, 'mileage_mi' => null, 'transmission' => 1, 'fuel_type' => null]);
        $report = $this->runImport(true);
        $this->assertSame(1, $report['valid']);
        $this->assertDatabaseCount('vehicles', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->runImport();
        $vehicle = Vehicle::sole();
        $this->assertNull($vehicle->price);
        $this->assertTrue($vehicle->price_on_request);
        $this->assertNull($vehicle->mileage);
        $this->assertNull($vehicle->transmission);
    }

    public function test_invalid_vin_json_and_partial_failures_do_not_affect_other_vehicles(): void
    {
        $this->fixture('bad-vin', ['vin' => 'INVALID']);
        $bad = $this->fixture('bad-json');
        File::put($bad.'/record.json', '{');
        $this->fixture('valid');
        $report = $this->runImport();
        $this->assertCount(2, $report['errors']);
        $this->assertSame(1, $report['created']);
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertSame(1, $this->runImport()['skipped']);
        $this->assertDatabaseCount('vehicles', 1);
    }

    public function test_reuses_make_model_and_preserves_unrelated_vehicle(): void
    {
        $this->fixture();
        $this->runImport();
        $existing = Vehicle::sole();
        $existing->update(['status' => 'sold', 'stock_number' => 'manual']);
        $this->fixture('two', ['vin' => '1FTFW1RG0RFA12346', 'make' => 'FORD']);
        $this->assertSame(1, $this->runImport()['created']);
        $this->assertSame(1, VehicleMake::count());
        $this->assertSame(1, VehicleModel::count());
        $this->assertSame('sold', $existing->fresh()->status);
        $this->assertSame('manual', $existing->fresh()->stock_number);
    }

    public function test_missing_images_skip_photo_and_no_photos_reject_vehicle(): void
    {
        $dir = $this->fixture();
        File::delete($dir.'/medium/001.webp');
        $this->assertSame(1, $this->runImport(true)['photos']);
        File::delete($dir.'/thumb/003.webp');
        $report = $this->runImport();
        $this->assertCount(1, $report['errors']);
        $this->assertDatabaseCount('vehicles', 0);
    }

    public function test_ambiguous_mapping_fails_closed_and_no_videos_are_copied(): void
    {
        $dir = $this->fixture();
        $manifest = json_decode(File::get($dir.'/manifest.json'), true);
        $manifest['photos'][0]['source'] = '003.jpg';
        File::put($dir.'/manifest.json', json_encode($manifest));
        $this->assertCount(1, $this->runImport()['errors']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_file_failure_rolls_back_vehicle_references_and_cleans_only_its_namespace(): void
    {
        $this->fixture();
        Storage::disk('public')->put('unrelated.webp', 'keep');
        VehicleImage::creating(static function (): void {
            throw new \RuntimeException('Injected failure');
        });
        try {
            $this->assertCount(1, $this->runImport()['errors']);
            $this->assertDatabaseCount('vehicles', 0);
            $this->assertDatabaseCount('vehicle_makes', 0);
            $this->assertSame(['unrelated.webp'], Storage::disk('public')->allFiles());
        } finally {
            VehicleImage::flushEventListeners();
        }
    }

    public function test_description_preserves_technical_content_and_removes_promotions_and_unsafe_html(): void
    {
        $text = '<p>Audi Q8 with Prestige package.</p><p>Audi Q8 with Prestige package.</p><p>Easy credit and financing.</p><script>alert(1)</script><p>Email sales@example.com.</p>';
        $clean = ImportedVehicleDescription::html($text);
        $this->assertSame(1, substr_count($clean, 'Audi Q8'));
        $this->assertStringNotContainsString('credit', $clean);
        $this->assertStringNotContainsString('script', $clean);
        $this->assertStringNotContainsString('example.com', $clean);
    }

    public function test_command_single_vin_dry_run_and_public_inventory_details(): void
    {
        $this->withoutVite();
        $this->fixture();
        $this->artisan('inventory:import-selective', ['--source' => $this->source, '--dry-run' => true, '--vin' => '1FTFW1RG0RFA12345'])->assertSuccessful();
        $this->assertSame(1, $this->runImport(vin: '1FTFW1RG0RFA12345')['created']);
        $vehicle = Vehicle::sole();
        $this->get('/inventory/'.$vehicle->slug)->assertNotFound();
        $vehicle->update(['is_active' => true, 'status' => 'available', 'published_at' => now()]);
        $this->get('/inventory?transmission=automatic&drivetrain=awd')->assertOk()->assertInertia(fn ($page) => $page->component('Inventory/Index')->has('vehicles.data', 1));
        $this->get('/inventory/'.$vehicle->slug)->assertOk()->assertInertia(fn ($page) => $page->component('Inventory/Show')->has('vehicle.images', 2)->where('vehicle.main_image', $vehicle->main_image_url));
    }

    public function test_manifest_exclusions_and_missing_mapping_entry_are_safe(): void
    {
        $dir = $this->fixture();
        $manifest = json_decode(File::get($dir.'/manifest.json'), true);
        $manifest['site_exclusions'] = ['documents' => ['003.jpg']];
        array_pop($manifest['photos']);
        File::put($dir.'/manifest.json', json_encode($manifest));
        $report = $this->runImport();
        $this->assertSame([], $report['errors']);
        $this->assertSame(1, $report['photos']);
        $this->assertNotEmpty($report['warnings']);
    }

    public function test_stock_conflict_and_invalid_numbers_fail_without_modifying_existing_data(): void
    {
        $this->fixture(overrides: ['stock' => 'A1']);
        $this->runImport();
        $this->fixture('conflict', ['vin' => '1FTFW1RG0RFA12346', 'stock' => 'A1']);
        $this->fixture('bad-price', ['vin' => '1FTFW1RG0RFA12347', 'price_usd' => -10]);
        $this->assertCount(2, $this->runImport()['errors']);
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertSame('A1', Vehicle::sole()->stock_number);
    }

    public function test_production_writes_are_refused_but_dry_run_is_read_only(): void
    {
        $this->fixture();
        $this->app->instance('env', 'production');
        try {
            if (DB::connection()->getDriverName() === 'sqlite') {
                $this->artisan('inventory:import-selective', ['--source' => $this->source, '--dry-run' => true])->assertFailed();
            } else {
                $this->assertSame(1, $this->runImport(true)['valid']);
            }
            $this->artisan('inventory:import-selective', ['--source' => $this->source])->assertFailed();
            $this->assertDatabaseCount('vehicles', 0);
            $this->assertSame([], Storage::disk('public')->allFiles());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_yes_cannot_bypass_permission_and_report_never_overwrites_a_file(): void
    {
        $this->fixture();
        $this->artisan('inventory:import-selective', ['--source' => $this->source, '--yes' => true])->assertFailed();
        $path = $this->source.'/report.json';
        File::put($path, 'keep');
        $this->artisan('inventory:import-selective', ['--source' => $this->source, '--report' => $path])->assertFailed();
        $this->assertSame('keep', File::get($path));
        $this->assertDatabaseCount('vehicles', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_command_preflight_blocks_all_writes_and_reports_invalid_data(): void
    {
        $this->fixture('good');
        $dir = $this->fixture('bad');
        File::put($dir.'/record.json', '{');
        $path = $this->source.'/report.json';
        $this->artisan('inventory:import-selective', ['--source' => $this->source, '--report' => $path])->assertFailed();
        $report = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('FAILED', $report['result']);
        $this->assertSame(2, $report['discovered']);
        $this->assertSame(1, $report['skipped_invalid']);
        $this->assertStringContainsString('bad:', $report['errors'][0]);
        $this->assertDatabaseCount('vehicles', 0);
        $this->assertDatabaseCount('vehicle_makes', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_dry_run_issues_no_ddl_or_dml_and_reports_image_counts(): void
    {
        $this->fixture();
        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $path = $this->source.'/dry-report.json';
        $this->artisan('inventory:import-selective', ['--source' => $this->source, '--dry-run' => true, '--vehicle' => '1FTFW1RG0RFA12345', '--report' => $path])->assertSuccessful();
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete|create|alter|drop|truncate)\b/i', $query);
        }
        $report = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(0, $report['images_copied']);
        $this->assertSame(1, $report['images_excluded']);
        $this->assertSame(2, $report['photos']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_production_seeder_still_refuses_force(): void
    {
        $this->fixture();
        $this->app->instance('env', 'production');
        try {
            $this->artisan('db:seed', ['--class' => 'SelectiveWheelsVehiclesSeeder', '--force' => true])->assertFailed();
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Production seeding is forbidden', $exception->getMessage());
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('vehicles', 0);
    }

    public function test_production_requires_verified_database_even_with_yes(): void
    {
        $this->fixture();
        config(['selective_import.production.database' => 'wrong_database']);
        $this->app->instance('env', 'production');
        try {
            $this->artisan('inventory:import-selective', ['--source' => $this->source, '--allow-production' => true, '--yes' => true])->assertFailed();
            $this->artisan('inventory:import-selective', ['--source' => $this->source, '--dry-run' => true])->assertFailed();
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('vehicles', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_writes_issue_no_ddl_and_never_copy_video_or_leave_staging(): void
    {
        $this->fixture();
        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $report = $this->runImport();
        $this->assertSame('SUCCESS', $report['result']);
        $this->assertSame(6, $report['images_copied']);
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(create|alter|drop|truncate)\b/i', $query);
        }
        foreach (Storage::disk('public')->allFiles() as $file) {
            $this->assertStringEndsWith('.webp', $file);
            $this->assertStringNotContainsString('.staging', $file);
        }
        $this->assertSame(1, $this->runImport()['skipped_existing']);
        $this->assertSame('VIN already exists; unchanged', $this->runImport()['skipped_records'][0]['reason']);
    }

    public function test_unwritable_destination_fails_before_dictionary_or_file_writes(): void
    {
        $this->fixture();
        $root = Storage::disk('public')->path('');
        chmod($root, 0500);
        clearstatcache();
        try {
            $this->artisan('inventory:import-selective', ['--source' => $this->source])->assertFailed();
        } finally {
            chmod($root, 0755);
            clearstatcache();
        }
        $this->assertDatabaseCount('vehicles', 0);
        $this->assertDatabaseCount('vehicle_makes', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    private function requirePostgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Run against the isolated PostgreSQL test database for production acceptance.');
        }
    }

    public function test_production_confirmation_declined_and_noninteractive_without_yes_do_not_write(): void
    {
        $this->requirePostgres();
        $this->fixture();
        $this->app->instance('env', 'production');
        try {
            $this->artisan('inventory:import-selective', ['--source' => $this->source, '--allow-production' => true])
                ->expectsConfirmation('Import the validated vehicles into this production database?', 'no')->assertFailed();
            $this->artisan('inventory:import-selective', ['--source' => $this->source, '--allow-production' => true, '--no-interaction' => true])->assertFailed();
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('vehicles', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_authorized_production_postgres_import_and_replay_preserve_all_existing_attributes(): void
    {
        $this->requirePostgres();
        $this->fixture();
        $this->app->instance('env', 'production');
        try {
            $options = ['--source' => $this->source, '--allow-production' => true];
            $this->artisan('inventory:import-selective', $options)->expectsConfirmation('Import the validated vehicles into this production database?', 'yes')->assertSuccessful();
            $vehicle = Vehicle::sole();
            $this->assertSame('draft', $vehicle->status);
            $this->assertFalse($vehicle->is_active);
            $this->assertFalse($vehicle->is_featured);
            $vehicle->update(['price' => 99999, 'description' => 'Admin description', 'status' => 'sold', 'is_featured' => true]);
            $attributes = $vehicle->fresh()->getAttributes();
            $images = $vehicle->images->toArray();
            $files = Storage::disk('public')->allFiles();
            $this->artisan('inventory:import-selective', $options + ['--yes' => true])->assertSuccessful();
            $this->assertSame($attributes, $vehicle->fresh()->getAttributes());
            $this->assertSame($images, $vehicle->fresh()->images->toArray());
            $this->assertSame($files, Storage::disk('public')->allFiles());
            $this->assertCount(6, $files);
            $this->assertDatabaseCount('vehicles', 1);
            $this->assertSame([], Storage::disk('public')->directories('vehicles/selective-import/'.$vehicle->vin.'.staging'));
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_production_missing_variant_blocks_the_entire_catalogue(): void
    {
        $this->requirePostgres();
        $this->fixture('good');
        $dir = $this->fixture('missing', ['vin' => '1FTFW1RG0RFA12346']);
        File::delete($dir.'/medium/001.webp');
        $this->app->instance('env', 'production');
        try {
            $this->artisan('inventory:import-selective', ['--source' => $this->source, '--allow-production' => true, '--yes' => true])->assertFailed();
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('vehicles', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_image_urls_use_public_disk_even_when_default_disk_is_private(): void
    {
        $this->fixture();
        $this->runImport();
        config(['filesystems.disks.public.root' => Storage::disk('public')->path(''), 'filesystems.default' => 'local', 'filesystems.disks.public.url' => 'https://images.example.test/storage']);
        Storage::forgetDisk('public');
        $vehicle = Vehicle::sole();
        $this->assertStringStartsWith('https://images.example.test/storage/', $vehicle->main_image_url);
        $this->assertStringStartsWith('https://images.example.test/storage/', $vehicle->main_image_medium_url);
        $this->assertStringStartsWith('https://images.example.test/storage/', $vehicle->images->first()->url);
    }
}
