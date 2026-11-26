<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\SelectiveWheelsVehicleImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

final class SelectiveWheelsExistingVinSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private const VIN = '1FTFW1RJ3RFA86232';

    private const OTHER_VIN = '1FTFW1RJ9RFB38480';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/selective-existing-vin-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->root);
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

    private function vehicle(array $overrides = []): Vehicle
    {
        $make = VehicleMake::firstOrCreate(['slug' => 'ford'], ['name' => 'Ford']);
        $model = VehicleModel::firstOrCreate(['vehicle_make_id' => $make->id, 'slug' => 'f-150'], ['name' => 'F-150']);
        $vehicle = Vehicle::create(array_replace([
            'vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'vin' => self::VIN,
            'name' => 'Admin edited title', 'slug' => 'admin-slug-'.Vehicle::count(), 'year' => 2024,
            'price' => '12345.67', 'price_on_request' => true, 'stock_number' => null,
            'description' => '<p>Unchanged technical description</p>', 'mileage' => 1234, 'engine' => 'Original engine',
            'features' => [['label' => 'Factory option']], 'status' => 'draft', 'is_active' => false, 'is_featured' => true,
        ], $overrides));
        foreach (['thumb', 'medium', 'large'] as $variant) {
            $path = 'vehicles/existing-vin-test/'.$vehicle->id.'/'.$variant.'/001.webp';
            Storage::disk('public')->makeDirectory(dirname($path));
            $image = imagecreatetruecolor(2, 2);
            imagewebp($image, Storage::disk('public')->path($path));
            imagedestroy($image);
        }
        $path = 'vehicles/existing-vin-test/'.$vehicle->id.'/large/001.webp';
        $vehicle->images()->create(['path' => $path, 'alt' => 'Original alt', 'is_main' => true, 'sort_order' => 3]);
        $vehicle->update(['main_image' => $path]);

        return $vehicle->fresh();
    }

    private function csv(array $rows = [[]]): string
    {
        $stream = fopen($this->root.'/input.csv', 'wb');
        fputcsv($stream, ['Original Vin', 'final price', 'stock', 'Name', 'Our VIN'], ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_replace([self::VIN, '$67,499.05', 'HM00001', 'Different CSV title', self::OTHER_VIN], $row), ',', '"', '');
        }
        fclose($stream);

        return $this->root.'/input.csv';
    }

    private function sync(bool $dryRun = false, ?array $approved = null): array
    {
        return app(SelectiveWheelsVehicleImporter::class)->run($this->root.'/nonexistent-source', $dryRun,
            csv: $this->root.'/input.csv', approvedChanges: $approved, syncCsvFields: true);
    }

    private function commandOptions(): array
    {
        return ['--csv' => $this->root.'/input.csv', '--sync-csv-fields' => true,
            '--source' => $this->root.'/nonexistent-source', '--report' => $this->root.'/report.json'];
    }

    private function imageHashes(): array
    {
        $hashes = [];
        foreach (Storage::disk('public')->allFiles() as $file) {
            $hashes[$file] = hash_file('sha256', Storage::disk('public')->path($file));
        }

        return $hashes;
    }

    public function test_updates_only_allowed_fields_by_original_vin_and_is_public(): void
    {
        $vehicle = $this->vehicle(['vin' => ' '.strtolower(self::VIN).' ']);
        $before = $vehicle->getAttributes();
        $images = $vehicle->images->toArray();
        $hashes = $this->imageHashes();
        $this->csv([[0 => ' '.strtolower(self::VIN).' ']]);
        $report = $this->sync();
        $this->assertSame('SUCCESS', $report['result']);
        $this->assertSame(1, $report['matched_existing']);
        $this->assertSame(1, $report['updated']);
        $this->assertSame(1, $report['activated']);
        $this->assertSame(0, $report['already_up_to_date']);
        $this->assertSame('67499.05', $vehicle->fresh()->price);
        $this->assertSame('HM00001', $vehicle->fresh()->stock_number);
        $this->assertTrue($vehicle->fresh()->is_active);
        $this->assertSame('available', $vehicle->fresh()->status);
        $this->assertFalse($vehicle->fresh()->price_on_request);
        $after = $vehicle->fresh()->getAttributes();
        foreach (['price', 'price_on_request', 'stock_number', 'is_active', 'status', 'published_at', 'updated_at'] as $field) {
            unset($before[$field], $after[$field]);
        }
        $this->assertSame($before, $after);
        $this->assertSame($images, $vehicle->fresh()->images->toArray());
        $this->assertSame($hashes, $this->imageHashes());
        $this->assertArrayNotHasKey('vin', $report['changes'][0]['after']);
        $this->assertNotEmpty($report['warnings']);
        $this->get('/inventory')->assertOk()->assertInertia(fn ($page) => $page->has('vehicles.data', 1));
        $this->get('/inventory/'.$vehicle->slug)->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicle.raw_price', '67499.05')->missing('vehicle.vin')->has('vehicle.images', 1));
    }

    public function test_replay_is_unchanged_including_timestamps_and_images(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        $this->sync();
        $before = $vehicle->fresh()->getAttributes();
        $hashes = $this->imageHashes();
        $report = $this->sync();
        $this->assertSame('SUCCESS', $report['result']);
        $this->assertSame(0, $report['updated']);
        $this->assertSame(0, $report['activated']);
        $this->assertSame(1, $report['already_up_to_date']);
        $this->assertSame('UNCHANGED', $report['changes'][0]['action']);
        $this->assertSame($before, $vehicle->fresh()->getAttributes());
        $this->assertSame($hashes, $this->imageHashes());
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertDatabaseCount('vehicle_images', 1);
    }

    public function test_command_dry_run_prints_plan_and_does_not_write_even_report_files(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        $before = $vehicle->getAttributes();
        $hashes = $this->imageHashes();
        $files = File::allFiles($this->root);
        $this->artisan('inventory:import-selective', $this->commandOptions() + ['--dry-run' => true])
            ->expectsOutputToContain('VIN: '.self::VIN)
            ->expectsOutputToContain('Current price: 12345.67 → CSV final price: 67499.05')
            ->expectsOutputToContain('CSV stock: HM00001')->expectsOutputToContain('available / active / published')
            ->expectsOutputToContain('Action: UPDATE')->expectsOutputToContain('Result: DRY_RUN')->assertSuccessful();
        $this->assertSame($before, $vehicle->fresh()->getAttributes());
        $this->assertSame($hashes, $this->imageHashes());
        $this->assertCount(count($files), File::allFiles($this->root));
        $this->assertFileDoesNotExist($this->root.'/report.json');
        $this->assertFileDoesNotExist($this->root.'/report.json.plan.json');
    }

    public function test_conflicting_stock_number_refuses_update(): void
    {
        $vehicle = $this->vehicle();
        $this->vehicle(['vin' => self::OTHER_VIN, 'stock_number' => ' hm00001 ']);
        $this->csv();
        $before = $vehicle->getAttributes();
        $report = $this->sync();
        $this->assertSame(1, $report['conflicts']);
        $this->assertSame('CONFLICT', $report['changes'][0]['action']);
        $this->assertSame('FAILED', $report['result']);
        $this->assertSame($before, $vehicle->fresh()->getAttributes());
    }

    public function test_missing_original_vin_never_falls_back_to_name_or_our_vin_and_never_creates(): void
    {
        $vehicle = $this->vehicle();
        $this->csv([[0 => self::OTHER_VIN, 3 => $vehicle->name, 4 => self::VIN]]);
        $before = $vehicle->getAttributes();
        $report = $this->sync();
        $this->assertSame(1, $report['not_found']);
        $this->assertSame(0, $report['matched_existing']);
        $this->assertSame('NOT FOUND', $report['changes'][0]['action']);
        $this->assertSame('FAILED', $report['result']);
        $this->assertSame($before, $vehicle->fresh()->getAttributes());
        $this->assertDatabaseCount('vehicles', 1);
    }

    public function test_sold_archived_pending_and_deleted_statuses_are_protected(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        foreach (['sold', 'archived', 'pending', 'deleted'] as $status) {
            $vehicle->update(['status' => $status]);
            $before = $vehicle->fresh()->getAttributes();
            $this->assertSame(1, $this->sync()['conflicts']);
            $this->assertSame($before, $vehicle->fresh()->getAttributes());
        }
    }

    public function test_duplicate_csv_vins_and_stocks_and_ambiguous_database_vins_are_conflicts(): void
    {
        $vehicle = $this->vehicle();
        $this->csv([[], [0 => strtolower(self::VIN), 2 => 'DIFFERENT']]);
        $this->assertSame(2, $this->sync()['conflicts']);
        $this->vehicle(['vin' => self::OTHER_VIN]);
        $this->csv([[], [0 => self::OTHER_VIN]]);
        $this->assertSame(2, $this->sync()['conflicts']);
        $this->vehicle(['vin' => ' '.strtolower(self::VIN).' ']);
        $this->csv();
        $report = $this->sync();
        $this->assertSame(1, $report['conflicts']);
        $this->assertStringContainsString('Ambiguous', $report['changes'][0]['reason']);
        $this->assertSame('12345.67', $vehicle->fresh()->price);
    }

    public function test_invalid_price_stock_or_vin_cannot_write(): void
    {
        $vehicle = $this->vehicle();
        $before = $vehicle->getAttributes();
        foreach ([[1 => ''], [1 => '$12,34'], [1 => '1e5'], [1 => '$0'], [2 => ''], [0 => 'INVALID']] as $row) {
            $this->csv([$row]);
            $this->assertSame(1, $this->sync()['conflicts']);
            $this->assertSame($before, $vehicle->fresh()->getAttributes());
        }
    }

    public function test_malformed_csv_is_refused_before_any_database_or_report_writes(): void
    {
        $vehicle = $this->vehicle();
        $before = $vehicle->getAttributes();
        File::put($this->root.'/input.csv', "Original Vin,final price,stock,Name,Our VIN\n\"unclosed");
        $this->artisan('inventory:import-selective', $this->commandOptions())->expectsOutputToContain('Malformed CSV')->assertFailed();
        $this->assertSame($before, $vehicle->fresh()->getAttributes());
        $this->assertFileDoesNotExist($this->root.'/report.json');
    }

    public function test_same_names_are_allowed_when_original_vins_are_unique_and_other_vehicles_are_untouched(): void
    {
        $first = $this->vehicle();
        $second = $this->vehicle(['vin' => self::OTHER_VIN]);
        $outside = $this->vehicle(['vin' => '1FTFW1RG7SFA59271']);
        $before = $outside->getAttributes();
        $images = $outside->images->toArray();
        $hashes = $this->imageHashes();
        $this->csv([[], [0 => self::OTHER_VIN, 2 => 'HM00002']]);
        $report = $this->sync();
        $this->assertSame(2, $report['updated']);
        $this->assertSame('SUCCESS', $report['result']);
        $this->assertSame('HM00001', $first->fresh()->stock_number);
        $this->assertSame('HM00002', $second->fresh()->stock_number);
        $this->assertSame($before, $outside->fresh()->getAttributes());
        $this->assertSame($images, $outside->fresh()->images->toArray());
        $this->assertSame($hashes, $this->imageHashes());
    }

    public function test_missing_row_blocks_the_entire_batch_including_valid_matches(): void
    {
        $vehicle = $this->vehicle();
        $before = $vehicle->getAttributes();
        $this->csv([[], [0 => self::OTHER_VIN, 2 => 'HM00002']]);
        $report = $this->sync();
        $this->assertSame(1, $report['matched_existing']);
        $this->assertSame(1, $report['not_found']);
        $this->assertSame(0, $report['updated']);
        $this->assertSame('FAILED', $report['result']);
        $this->assertSame($before, $vehicle->fresh()->getAttributes());
    }

    public function test_changed_approved_plan_is_refused(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        $plan = $this->sync(true)['changes'];
        $before = $vehicle->getAttributes();
        $this->csv([[1 => '$99,999']]);
        $this->assertSame('FAILED', $this->sync(approved: $plan)['result']);
        $this->assertSame($before, $vehicle->fresh()->getAttributes());
    }

    public function test_runtime_failure_rolls_back_affected_record_and_is_not_success(): void
    {
        $first = $this->vehicle();
        $second = $this->vehicle(['vin' => self::OTHER_VIN]);
        $before = $second->getAttributes();
        $this->csv([[], [0 => self::OTHER_VIN, 2 => 'HM00002']]);
        Vehicle::updating(static function (Vehicle $vehicle) use ($second): void {
            if ($vehicle->id === $second->id) {
                throw new RuntimeException('Isolated test failure');
            }
        });
        try {
            $report = $this->sync();
        } finally {
            Vehicle::flushEventListeners();
        }
        $this->assertSame('PARTIAL', $report['result']);
        $this->assertSame(1, $report['updated']);
        $this->assertSame(1, $report['failed']);
        $this->assertSame($before, $second->fresh()->getAttributes());
        $this->assertSame('67499.05', $first->fresh()->price);
    }

    public function test_recovery_plan_is_saved_before_writes_and_contains_no_vin_updates(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        Vehicle::updating(function () use ($vehicle): void {
            $plan = json_decode(File::get($this->root.'/report.json.plan.json'), true);
            $this->assertSame($vehicle->id, $plan['changes'][0]['vehicle_id']);
            $this->assertSame('12345.67', $plan['changes'][0]['before']['price']);
            $this->assertFalse($plan['changes'][0]['applied']);
            $this->assertArrayNotHasKey('vin', $plan['changes'][0]['after']);
        });
        try {
            $this->artisan('inventory:import-selective', $this->commandOptions())
                ->expectsConfirmation('Apply this CSV synchronization and publish the listed vehicles?', 'yes')->assertSuccessful();
        } finally {
            Vehicle::flushEventListeners();
        }
        $result = json_decode(File::get($this->root.'/report.json'), true);
        $this->assertSame(1, $result['updated']);
        $this->assertTrue($result['changes'][0]['applied']);
    }

    public function test_cancelled_or_changed_save_cannot_report_success(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        $before = $vehicle->getAttributes();
        foreach (['cancel', 'change-price'] as $behavior) {
            Vehicle::updating(static function (Vehicle $vehicle) use ($behavior): ?bool {
                if ($behavior === 'cancel') {
                    return false;
                }
                $vehicle->price = '1.00';

                return null;
            });
            try {
                $report = $this->sync();
            } finally {
                Vehicle::flushEventListeners();
            }
            $this->assertSame('FAILED', $report['result']);
            $this->assertSame(1, $report['failed']);
            $this->assertSame(0, $report['updated']);
            $this->assertSame($before, $vehicle->fresh()->getAttributes());
        }
    }

    public function test_production_requires_authorization_verified_database_and_explicit_confirmation(): void
    {
        $this->vehicle();
        $this->csv();
        $this->app->instance('env', 'production');
        try {
            $options = $this->commandOptions();
            $this->artisan('inventory:import-selective', $options)->assertFailed();
            $options['--allow-production'] = true;
            if (DB::connection()->getDriverName() !== 'pgsql') {
                $this->artisan('inventory:import-selective', $options + ['--yes' => true])->assertFailed();
                $this->assertSame('draft', Vehicle::sole()->status);

                return;
            }
            config(['selective_import.production.database' => 'wrong_test_database']);
            $this->artisan('inventory:import-selective', $options + ['--yes' => true])->assertFailed();
            config(['selective_import.production.database' => DB::connection()->getDatabaseName()]);
            $this->artisan('inventory:import-selective', $options)
                ->expectsConfirmation('Import the validated vehicles into this production database?', 'no')->assertFailed();
            $this->assertSame('draft', Vehicle::sole()->status);
            File::delete($this->root.'/report.json');
            $this->artisan('inventory:import-selective', $options + ['--no-interaction' => true])->assertFailed();
            $this->assertSame('draft', Vehicle::sole()->status);
            File::delete($this->root.'/report.json');
            $this->artisan('inventory:import-selective', $options)
                ->expectsConfirmation('Import the validated vehicles into this production database?', 'yes')->assertSuccessful();
            $this->assertSame('available', Vehicle::sole()->status);
            $this->assertSame(self::VIN, Vehicle::sole()->vin);
            $this->artisan('inventory:import-selective', array_replace($options, ['--report' => $this->root.'/replay.json', '--yes' => true, '--no-interaction' => true]))
                ->expectsOutputToContain('Already up-to-date: 1')->assertSuccessful();
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
