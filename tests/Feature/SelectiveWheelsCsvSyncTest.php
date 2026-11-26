<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Vehicle;
use App\Services\SelectiveWheelsVehicleImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SelectiveWheelsCsvSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private const NAME = '2024 Ford F-150 Raptor R';

    private const VIN = '1FTFW1RJ3RFA86232';

    private const OTHER_VIN = '1FTFW1RJ9RFB38480';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/selective-csv-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->root.'/prepared');
        Storage::fake('public');
        $this->withoutVite();
        if (DB::connection()->getDriverName() === 'pgsql') {
            config(['selective_import.production' => [
                'database' => DB::connection()->getDatabaseName(), 'username' => DB::connection()->getConfig('username'),
                'addresses' => ['127.0.0.1'], 'port' => (int) DB::connection()->getConfig('port'),
            ]]);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function prepared(string $folder = 'one', string $name = self::NAME, string $vin = self::VIN): string
    {
        $dir = $this->root.'/prepared/'.$folder;
        File::ensureDirectoryExists($dir);
        File::put($dir.'/record.json', json_encode(['title' => $name, 'vin' => $vin, 'make' => 'Ford', 'model' => 'F-150', 'year' => 2024,
            'price_usd' => 'invalid ignored price', 'stock' => 'ignored-stock', 'description' => 'Technical description.', 'mileage_mi' => '1234']));
        $variants = [];
        foreach (['thumb', 'medium', 'large'] as $variant) {
            File::ensureDirectoryExists($dir.'/'.$variant);
            $image = imagecreatetruecolor(2, 2);
            imagewebp($image, $dir.'/'.$variant.'/001.webp');
            imagedestroy($image);
            $variants[$variant] = $variant.'/001.webp';
        }
        File::put($dir.'/manifest.json', json_encode(['vin' => $vin, 'photos' => [['source' => '001.jpg', 'variants' => $variants]]]));

        return $dir;
    }

    private function csv(array $rows = [[]]): string
    {
        $path = $this->root.'/input.csv';
        $stream = fopen($path, 'wb');
        fputcsv($stream, ['Original Vin', 'final price', 'stock', 'Name', 'Our VIN', 'Orig Price', 'Final'], ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_replace([self::OTHER_VIN, '$67,499', 'HM00001', self::NAME, '', '$1', '$2'], $row), ',', '"', '');
        }
        fclose($stream);

        return $path;
    }

    private function sync(bool $dry = false, ?array $approved = null): array
    {
        return app(SelectiveWheelsVehicleImporter::class)->run($this->root.'/prepared', $dry, csv: $this->root.'/input.csv', approvedChanges: $approved);
    }

    private function commandOptions(): array
    {
        return ['--source' => $this->root.'/prepared', '--csv' => $this->root.'/input.csv', '--report' => $this->root.'/report.json'];
    }

    public function test_create_by_name_with_different_vin_price_stock_publication_gallery_and_replay(): void
    {
        $this->prepared();
        $this->csv();
        $report = $this->sync();
        $this->assertSame([], $report['errors']);
        $this->assertSame(1, $report['created']);
        $this->assertSame(1, $report['activated']);
        $vehicle = Vehicle::sole();
        $this->assertSame(self::OTHER_VIN, $vehicle->vin);
        $this->assertSame('67499.00', $vehicle->price);
        $this->assertSame('HM00001', $vehicle->stock_number);
        $this->assertTrue($vehicle->is_active);
        $this->assertSame('available', $vehicle->status);
        $this->assertFalse($vehicle->is_featured);
        $this->assertFalse($vehicle->price_on_request);
        $this->assertNotNull($vehicle->published_at);
        $this->get('/inventory')->assertOk()->assertInertia(fn ($page) => $page->has('vehicles.data', 1));
        $this->get('/inventory/'.$vehicle->slug)->assertOk()->assertInertia(fn ($page) => $page->missing('vehicle.vin')->has('vehicle.images', 1));
        $attributes = $vehicle->getAttributes();
        $images = $vehicle->images->toArray();
        $files = Storage::disk('public')->allFiles();
        $second = $this->sync();
        $this->assertSame(0, $second['created']);
        $this->assertSame(0, $second['updated']);
        $this->assertSame(0, $second['activated']);
        $this->assertSame($attributes, $vehicle->fresh()->getAttributes());
        $this->assertSame($images, $vehicle->fresh()->images->toArray());
        $this->assertSame($files, Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('vehicles', 1);
    }

    public function test_existing_name_match_uses_our_vin_and_only_updates_allowed_fields(): void
    {
        $this->prepared();
        $this->csv([[0 => self::VIN]]);
        $this->sync();
        $vehicle = Vehicle::sole();
        $vehicle->update(['description' => 'Admin description', 'is_featured' => true, 'status' => 'draft', 'is_active' => false, 'price_on_request' => true]);
        $before = $vehicle->fresh()->getAttributes();
        $images = $vehicle->images->toArray();
        $files = Storage::disk('public')->allFiles();
        $this->csv([[0 => self::VIN, 1 => '$43,499.05', 2 => 'HM00002', 4 => self::OTHER_VIN]]);
        $report = $this->sync();
        $this->assertSame(1, $report['updated']);
        $this->assertSame(1, $report['activated']);
        $this->assertNotEmpty($report['warnings']);
        $after = $vehicle->fresh()->getAttributes();
        foreach (['vin', 'price', 'stock_number', 'status', 'is_active', 'published_at', 'price_on_request', 'updated_at'] as $key) {
            unset($before[$key], $after[$key]);
        }
        $this->assertSame($before, $after);
        $this->assertSame(self::OTHER_VIN, $vehicle->fresh()->vin);
        $this->assertSame('43499.05', $vehicle->fresh()->price);
        $this->assertSame($images, $vehicle->fresh()->images->toArray());
        $this->assertSame($files, Storage::disk('public')->allFiles());
        $this->assertSame(self::VIN, $report['changes'][0]['before']['vin']);
        $this->assertTrue($report['changes'][0]['applied']);
    }

    public function test_dry_run_and_confirmation_decline_do_not_write(): void
    {
        $this->prepared();
        $this->csv();
        $this->artisan('inventory:import-selective', $this->commandOptions() + ['--dry-run' => true])->assertSuccessful();
        $this->assertFileExists($this->root.'/report.json');
        $this->assertDatabaseCount('vehicles', 0);
        File::delete($this->root.'/report.json');
        $this->artisan('inventory:import-selective', $this->commandOptions())->expectsConfirmation('Apply this CSV synchronization and publish the listed vehicles?', 'no')->assertFailed();
        $this->assertDatabaseCount('vehicle_makes', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_command_persists_recovery_plan_and_applied_report(): void
    {
        $this->prepared();
        $this->csv();
        $this->artisan('inventory:import-selective', $this->commandOptions())->expectsConfirmation('Apply this CSV synchronization and publish the listed vehicles?', 'yes')->assertSuccessful();
        $plan = json_decode(File::get($this->root.'/report.json.plan.json'), true);
        $result = json_decode(File::get($this->root.'/report.json'), true);
        $this->assertFalse($plan['changes'][0]['applied']);
        $this->assertTrue($result['changes'][0]['applied']);
        $this->assertSame(1, $result['created']);
    }

    public function test_duplicate_names_vins_and_stocks_block_entire_csv_before_writes(): void
    {
        $this->prepared();
        $this->prepared('second', '2025 Ford F-150 Raptor', '1FTFW1RG7SFA59271');
        foreach ([[], [3 => '2025 Ford F-150 Raptor', 2 => 'HM2'], [3 => '2025 Ford F-150 Raptor', 0 => '1FTFW1RG7SFA59271']] as $duplicate) {
            $this->csv([[], $duplicate]);
            $report = $this->sync();
            $this->assertSame(2, $report['conflicts']);
            $this->assertSame('FAILED', $report['result']);
            $this->assertDatabaseCount('vehicles', 0);
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_conflicting_database_stock_or_normalized_vin_is_protected(): void
    {
        $this->prepared();
        $this->csv();
        $this->sync();
        $vehicle = Vehicle::sole();
        $vehicle->update(['name' => 'Different vehicle', 'vin' => ' '.strtolower(self::OTHER_VIN).' ']);
        $before = $vehicle->fresh()->getAttributes();
        foreach ([[2 => 'NEW-STOCK'], [0 => self::VIN]] as $conflict) {
            $this->csv([$conflict]);
            $this->assertSame(1, $this->sync()['conflicts']);
            $this->assertSame($before, $vehicle->fresh()->getAttributes());
            $this->assertDatabaseCount('vehicles', 1);
        }
    }

    public function test_sold_archived_pending_and_deleted_statuses_are_not_reactivated(): void
    {
        $this->prepared();
        $this->csv();
        $this->sync();
        $vehicle = Vehicle::sole();
        foreach (['sold', 'archived', 'pending', 'deleted'] as $status) {
            $vehicle->update(['status' => $status]);
            $before = $vehicle->fresh()->getAttributes();
            $this->assertSame(1, $this->sync()['conflicts']);
            $this->assertSame($before, $vehicle->fresh()->getAttributes());
        }
    }

    public function test_invalid_price_missing_stock_and_invalid_selected_vin_are_blocking(): void
    {
        $this->prepared();
        foreach ([[1 => ''], [1 => '$12,34'], [1 => '$0'], [1 => '-1'], [1 => '1e5'], [1 => '100.123'], [2 => ''], [4 => 'invalid']] as $row) {
            $this->csv([$row]);
            $this->assertSame(1, $this->sync()['conflicts']);
            $this->assertDatabaseCount('vehicles', 0);
        }
    }

    public function test_ambiguous_prepared_or_database_names_are_not_guessed(): void
    {
        $this->prepared();
        $this->prepared('duplicate', self::NAME, self::OTHER_VIN);
        $this->csv();
        $this->assertSame(1, $this->sync()['conflicts']);
        File::deleteDirectory($this->root.'/prepared/duplicate');
        $this->sync();
        $vehicle = Vehicle::sole();
        $vehicle->replicate()->fill(['vin' => self::VIN, 'stock_number' => 'OTHER', 'slug' => 'duplicate'])->save();
        $this->assertSame(1, $this->sync()['conflicts']);
        $this->assertDatabaseCount('vehicles', 2);
    }

    public function test_unmatched_years_trims_and_vehicles_outside_csv_are_unchanged(): void
    {
        $this->prepared();
        $this->csv();
        $this->sync();
        $before = Vehicle::sole()->getAttributes();
        foreach (['2023 Ford F-150 Raptor R', '2024 Ford F-150 Raptor'] as $name) {
            $this->csv([[3 => $name]]);
            $this->assertSame(1, $this->sync()['conflicts']);
            $this->assertSame($before, Vehicle::sole()->getAttributes());
        }
    }

    public function test_successful_sync_leaves_another_vehicle_and_its_images_unchanged(): void
    {
        $this->prepared();
        $this->prepared('other', '2025 Ford F-150 Raptor', '1FTFW1RG7SFA59271');
        $this->csv([[], [0 => '1FTFW1RG7SFA59271', 2 => 'OTHER', 3 => '2025 Ford F-150 Raptor']]);
        $this->assertSame(2, $this->sync()['created']);
        $other = Vehicle::where('stock_number', 'OTHER')->sole();
        $before = $other->getAttributes();
        $images = $other->images->toArray();
        $files = Storage::disk('public')->allFiles();
        $this->csv([[1 => '$40,000']]);
        $this->assertSame(1, $this->sync()['updated']);
        $this->assertSame($before, $other->fresh()->getAttributes());
        $this->assertSame($images, $other->fresh()->images->toArray());
        $this->assertSame($files, Storage::disk('public')->allFiles());
    }

    public function test_names_ignore_case_punctuation_and_word_order_but_preserve_all_tokens(): void
    {
        $this->prepared(name: '2024 Ford Raptor R F 150');
        $this->csv([[3 => '2024 FORD F-150 Raptor R']]);
        $this->assertSame(1, $this->sync()['created']);
    }

    public function test_missing_existing_image_blocks_publication_without_replacing_gallery(): void
    {
        $this->prepared();
        $this->csv();
        $this->sync();
        $vehicle = Vehicle::sole();
        Storage::disk('public')->delete(str_replace('/large/', '/thumb/', $vehicle->main_image));
        $before = $vehicle->getAttributes();
        $this->assertSame(1, $this->sync()['conflicts']);
        $this->assertSame($before, $vehicle->fresh()->getAttributes());
        $this->assertDatabaseCount('vehicle_images', 1);
    }

    public function test_changed_approved_plan_cannot_be_applied(): void
    {
        $this->prepared();
        $this->csv();
        $plan = $this->sync(true)['changes'];
        $this->csv([[1 => '$99,999']]);
        $this->assertSame('FAILED', $this->sync(approved: $plan)['result']);
        $this->assertDatabaseCount('vehicles', 0);
    }

    public function test_production_needs_explicit_authorization_and_verified_postgres(): void
    {
        $this->prepared();
        $this->csv();
        $this->app->instance('env', 'production');
        try {
            $this->artisan('inventory:import-selective', $this->commandOptions())->assertFailed();
            if (DB::connection()->getDriverName() === 'pgsql') {
                $options = $this->commandOptions() + ['--allow-production' => true];
                $this->artisan('inventory:import-selective', $options)->expectsConfirmation('Import the validated vehicles into this production database?', 'no')->assertFailed();
                $this->assertDatabaseCount('vehicles', 0);
                File::delete($this->root.'/report.json');
                $this->artisan('inventory:import-selective', $options + ['--no-interaction' => true])->assertFailed();
                File::delete($this->root.'/report.json');
                $this->artisan('inventory:import-selective', $options)->expectsConfirmation('Import the validated vehicles into this production database?', 'yes')->assertSuccessful();
                $this->assertTrue(Vehicle::sole()->is_active);
                $this->artisan('inventory:import-selective', array_replace($options, ['--report' => $this->root.'/replay.json', '--yes' => true, '--no-interaction' => true]))->assertSuccessful();
                $this->assertDatabaseCount('vehicles', 1);
                $this->assertDatabaseCount('vehicle_images', 1);
            } else {
                $this->artisan('inventory:import-selective', $this->commandOptions() + ['--allow-production' => true, '--yes' => true])->assertFailed();
                $this->assertDatabaseCount('vehicles', 0);
            }
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
