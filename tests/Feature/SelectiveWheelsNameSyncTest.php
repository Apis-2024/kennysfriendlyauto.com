<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Lead;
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

final class SelectiveWheelsNameSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private const NAME = '2024 Ford F-150 Raptor R';

    private const OLD_VIN = '1FTFW1RJ3RFA86232';

    private const TARGET_VIN = '1FTFW1RJ9RFB38480';

    private const OTHER_VIN = '1FTFW1RG1PFB65058';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/selective-name-'.bin2hex(random_bytes(8));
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
        $model = VehicleModel::firstOrCreate(['vehicle_make_id' => $make->id, 'slug' => 'f-150'], ['name' => 'F-150 Raptor']);
        $vehicle = Vehicle::create(array_replace([
            'vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'vin' => self::OLD_VIN,
            'name' => self::NAME, 'slug' => 'original-url-'.strtolower(self::OLD_VIN).'-'.Vehicle::count(), 'year' => 2024,
            'price' => '12345.67', 'price_on_request' => true, 'stock_number' => null,
            'description' => '<p>Original technical description</p>', 'mileage' => 1234, 'engine' => '5.0L V8',
            'body_type' => 'truck', 'drivetrain' => '4wd', 'exterior_color' => 'Black',
            'features' => [['label' => 'Trim: Raptor R']], 'status' => 'draft', 'is_active' => false, 'is_featured' => true,
        ], $overrides));
        foreach (['thumb', 'medium', 'large'] as $variant) {
            $path = 'vehicles/name-test/'.$vehicle->id.'/'.$variant.'/001.webp';
            Storage::disk('public')->makeDirectory(dirname($path));
            $image = imagecreatetruecolor(2, 2);
            imagewebp($image, Storage::disk('public')->path($path));
            imagedestroy($image);
        }
        $path = 'vehicles/name-test/'.$vehicle->id.'/large/001.webp';
        $vehicle->images()->create(['path' => $path, 'alt' => 'Original image', 'is_main' => true, 'sort_order' => 2]);
        $vehicle->update(['main_image' => $path]);

        return $vehicle->fresh();
    }

    private function csv(array $rows = [[]]): void
    {
        $rows = array_map(static fn ($row) => array_replace(['Original Vin' => self::TARGET_VIN, 'final price' => '$79,999',
            'stock' => 'HM00424', 'Name' => self::NAME, 'Our VIN' => self::OTHER_VIN], $row), $rows);
        $columns = array_keys(array_merge(...$rows));
        $stream = fopen($this->root.'/input.csv', 'wb');
        fputcsv($stream, $columns, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map(static fn ($key) => $row[$key] ?? '', $columns), ',', '"', '');
        }
        fclose($stream);
    }

    private function sync(bool $dry = false, ?array $approved = null): array
    {
        return app(SelectiveWheelsVehicleImporter::class)->run($this->root.'/nonexistent-source', $dry,
            csv: $this->root.'/input.csv', approvedChanges: $approved, syncCsvFields: true, matchByName: true);
    }

    private function commandOptions(): array
    {
        return ['--csv' => $this->root.'/input.csv', '--sync-csv-fields' => true, '--match-by-name' => true, '--report' => $this->root.'/report.json'];
    }

    private function imageHashes(): array
    {
        $hashes = [];
        foreach (Storage::disk('public')->allFiles() as $path) {
            $hashes[$path] = hash_file('sha256', Storage::disk('public')->path($path));
        }

        return $hashes;
    }

    public function test_exact_name_replaces_original_vin_price_stock_and_publication_preserving_other_data_and_urls(): void
    {
        $vehicle = $this->vehicle();
        $before = $vehicle->getAttributes();
        $images = $vehicle->images->toArray();
        $hashes = $this->imageHashes();
        $lead = Lead::create(['vehicle_id' => $vehicle->id, 'type' => Lead::TYPE_VEHICLE_INQUIRY,
            'first_name' => 'Historical test', 'phone' => '15555550100', 'payload' => ['vin' => self::OLD_VIN]]);
        $this->csv();
        $report = $this->sync();
        $this->assertSame('SUCCESS', $report['result']);
        $this->assertSame(1, $report['matched_by_name']);
        $this->assertSame(0, $report['matched_by_vin']);
        $this->assertSame(1, $report['updated']);
        $this->assertSame(1, $report['activated']);
        $this->assertSame(self::TARGET_VIN, $vehicle->fresh()->vin);
        $this->assertSame('79999.00', $vehicle->fresh()->price);
        $this->assertSame('HM00424', $vehicle->fresh()->stock_number);
        $this->assertTrue($vehicle->fresh()->is_active);
        $this->assertFalse($vehicle->fresh()->price_on_request);
        $after = $vehicle->fresh()->getAttributes();
        foreach (['vin', 'price', 'price_on_request', 'stock_number', 'is_active', 'status', 'published_at', 'updated_at'] as $field) {
            unset($before[$field], $after[$field]);
        }
        $this->assertSame($before, $after);
        $this->assertSame($images, $vehicle->fresh()->images->toArray());
        $this->assertSame($hashes, $this->imageHashes());
        $this->assertSame(self::OLD_VIN, $lead->fresh()->payload['vin']);
        $this->assertSame(self::TARGET_VIN, $lead->fresh()->vehicle->vin);
        $this->get('/inventory/'.$vehicle->slug)->assertOk()->assertInertia(fn ($page) => $page
            ->missing('vehicle.vin')->where('vehicle.raw_price', '79999.00')->has('vehicle.images', 1));
    }

    public function test_aliases_and_available_comparison_fields_confirm_an_equivalent_full_title(): void
    {
        $this->vehicle();
        $this->csv([['Name' => '  2024 FORD F150 Raptor R ', 'Exterior Color' => 'black', 'Mileage' => '1,234 mi',
            'Body Type' => 'Pickup truck', 'Engine' => '5.0 liters V8', 'Drivetrain' => '4x4']]);
        $report = $this->sync();
        $this->assertSame('SUCCESS', $report['result']);
        $this->assertSame(1, $report['updated']);
    }

    public function test_raptor_is_never_matched_to_raptor_r_even_when_the_vin_matches(): void
    {
        $vehicle = $this->vehicle();
        $this->csv([['Name' => '2024 Ford F150 Raptor', 'Original Vin' => self::OLD_VIN]]);
        $report = $this->sync();
        $this->assertSame(0, $report['matched_by_name']);
        $this->assertSame(0, $report['matched_by_vin']);
        $this->assertSame(1, $report['not_matched']);
        $this->assertSame('FAILED', $report['result']);
        $this->assertSame($vehicle->getAttributes(), $vehicle->fresh()->getAttributes());
    }

    public function test_same_year_models_with_distinct_trims_are_separate_unique_matches(): void
    {
        $raptorR = $this->vehicle();
        $raptor = $this->vehicle(['name' => '2024 Ford F-150 Raptor', 'vin' => self::OTHER_VIN, 'features' => [['label' => 'Trim: Raptor']]]);
        $this->csv([[], ['Name' => '2024 Ford F150 Raptor', 'Original Vin' => '1FTFW1RG4RFA34340', 'stock' => 'HM00420']]);
        $report = $this->sync();
        $this->assertSame(2, $report['matched_by_name']);
        $this->assertSame(2, $report['updated']);
        $this->assertSame(self::TARGET_VIN, $raptorR->fresh()->vin);
        $this->assertSame('1FTFW1RG4RFA34340', $raptor->fresh()->vin);
    }

    public function test_duplicate_database_or_csv_names_are_ambiguous_and_list_candidates(): void
    {
        $first = $this->vehicle();
        $second = $this->vehicle(['vin' => self::OTHER_VIN]);
        $this->csv();
        $report = $this->sync();
        $this->assertSame(2, $report['ambiguous']);
        $this->assertCount(2, $report['changes'][0]['candidates']['database']);
        $this->assertSame(0, $report['updated']);
        $this->assertSame(self::OLD_VIN, $first->fresh()->vin);
        $second->update(['name' => 'Unrelated title']);
        $this->csv([[], ['Name' => '2024 Ford F150 Raptor R', 'Original Vin' => self::OTHER_VIN, 'stock' => 'HM2']]);
        $report = $this->sync();
        $this->assertSame(1, $report['ambiguous']);
        $ambiguous = collect($report['changes'])->firstWhere('action', 'AMBIGUOUS');
        $this->assertCount(2, $ambiguous['candidates']['csv']);
        $this->assertSame('FAILED', $report['result']);
    }

    public function test_target_vin_owned_by_another_vehicle_blocks_the_entire_batch(): void
    {
        $vehicle = $this->vehicle();
        $this->vehicle(['vin' => ' '.strtolower(self::TARGET_VIN).' ', 'name' => 'Other vehicle']);
        $this->csv();
        $report = $this->sync();
        $this->assertSame(1, $report['vin_conflicts']);
        $this->assertSame('FAILED', $report['result']);
        $this->assertSame($vehicle->getAttributes(), $vehicle->fresh()->getAttributes());
    }

    public function test_stock_conflicts_and_duplicate_csv_target_vins_are_blocking(): void
    {
        $vehicle = $this->vehicle();
        $other = $this->vehicle(['vin' => self::OTHER_VIN, 'name' => 'Other vehicle', 'stock_number' => ' hm00424 ']);
        $this->csv();
        $this->assertSame(1, $this->sync()['conflicts']);
        $other->update(['name' => '2024 Ford F-150 Raptor', 'stock_number' => null, 'features' => [['label' => 'Trim: Raptor']]]);
        $this->csv([[], ['Name' => $other->name, 'stock' => 'HM2']]);
        $report = $this->sync();
        $this->assertSame(2, $report['vin_conflicts']);
        $this->assertSame(0, $report['updated']);
        $this->assertSame(self::OLD_VIN, $vehicle->fresh()->vin);
    }

    public function test_conflicting_optional_color_mileage_body_engine_and_drive_are_never_applied(): void
    {
        $vehicle = $this->vehicle();
        foreach ([['Color' => 'Red'], ['Mileage' => '12,345'], ['Body Type' => 'SUV'], ['Engine' => '3.5L V6'], ['Drivetrain' => 'AWD']] as $fields) {
            $this->csv([$fields]);
            $report = $this->sync();
            $this->assertSame(1, $report['conflicts']);
            $this->assertSame('FAILED', $report['result']);
            $this->assertSame($vehicle->getAttributes(), $vehicle->fresh()->getAttributes());
        }
    }

    public function test_title_must_agree_with_database_year_model_and_stored_trim(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        $vehicle->update(['year' => 2023]);
        $this->assertSame(1, $this->sync()['conflicts']);
        $vehicle->update(['year' => 2024, 'features' => [['label' => 'Trim: Platinum']]]);
        $this->assertSame(1, $this->sync()['conflicts']);
        $vehicle->update(['features' => [['label' => 'Trim: Raptor R']]]);
        $vehicle->vehicleModel->update(['name' => 'Tacoma']);
        $this->assertSame(1, $this->sync()['conflicts']);
        $this->assertSame(self::OLD_VIN, $vehicle->fresh()->vin);
    }

    public function test_explicit_engine_and_drivetrain_in_title_cannot_contradict_database(): void
    {
        $vehicle = $this->vehicle(['name' => self::NAME.' 4x4', 'drivetrain' => 'awd']);
        $this->csv([['Name' => $vehicle->name]]);
        $this->assertSame(1, $this->sync()['conflicts']);
        $vehicle->update(['name' => self::NAME.' 5.0-Liter V8', 'drivetrain' => '4wd', 'engine' => '3.5L V6']);
        $this->csv([['Name' => $vehicle->name]]);
        $this->assertSame(1, $this->sync()['conflicts']);
    }

    public function test_replay_is_a_no_op_without_duplicate_vehicles_images_or_timestamps(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        $this->sync();
        $before = $vehicle->fresh()->getAttributes();
        $hashes = $this->imageHashes();
        $report = $this->sync();
        $this->assertSame('SUCCESS', $report['result']);
        $this->assertSame(0, $report['updated']);
        $this->assertSame(1, $report['already_up_to_date']);
        $this->assertSame(0, $report['activated']);
        $this->assertSame($before, $vehicle->fresh()->getAttributes());
        $this->assertSame($hashes, $this->imageHashes());
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertDatabaseCount('vehicle_images', 1);
    }

    public function test_unmatched_database_and_csv_rows_are_reported_without_blocking_confirmed_matches(): void
    {
        $this->vehicle();
        $outside = $this->vehicle(['vin' => self::OTHER_VIN, 'name' => '2023 Ford F-150 Raptor R']);
        $before = $outside->getAttributes();
        $this->csv([[], ['Name' => '2025 Ford F-150 Raptor R', 'Original Vin' => '1FTFW1RG7SFA59271', 'stock' => 'HM2']]);
        $report = $this->sync();
        $this->assertSame('PARTIAL', $report['result']);
        $this->assertSame(1, $report['updated']);
        $this->assertSame(1, $report['not_matched']);
        $this->assertCount(1, $report['unmatched_csv_rows']);
        $this->assertSame($before, $outside->fresh()->getAttributes());
        $this->assertDatabaseCount('vehicles', 2);
    }

    public function test_dry_run_prints_basis_old_new_values_and_fingerprint_without_writes(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        $hashes = $this->imageHashes();
        $this->artisan('inventory:import-selective', $this->commandOptions() + ['--dry-run' => true])
            ->expectsOutputToContain('Matched by name: 1')->expectsOutputToContain('Matched by VIN: 0 (name mode)')
            ->expectsOutputToContain('Current: '.self::OLD_VIN)->expectsOutputToContain('New: '.self::TARGET_VIN)
            ->expectsOutputToContain('Basis: Unique exact normalized full title')->expectsOutputToContain('Plan fingerprint:')
            ->expectsOutputToContain('Action: UPDATE')->assertSuccessful();
        $this->assertSame($vehicle->getAttributes(), $vehicle->fresh()->getAttributes());
        $this->assertSame($hashes, $this->imageHashes());
        $this->assertFileDoesNotExist($this->root.'/report.json');
        $this->assertFileDoesNotExist($this->root.'/report.json.plan.json');
    }

    public function test_cross_run_fingerprint_and_approved_plan_detect_attribute_or_csv_changes(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        $plan = $this->sync(true);
        $vehicle->update(['mileage' => 1235]);
        $this->artisan('inventory:import-selective', $this->commandOptions() + ['--expect-plan' => $plan['plan_fingerprint']])
            ->expectsOutputToContain('Plan fingerprint changed since dry-run')->assertFailed();
        $this->assertSame(self::OLD_VIN, $vehicle->fresh()->vin);
        $plan = $this->sync(true);
        $this->csv([['final price' => '$99,999']]);
        $this->assertSame('FAILED', $this->sync(approved: $plan['changes'])['result']);
        $this->assertSame(self::OLD_VIN, $vehicle->fresh()->vin);
    }

    public function test_sold_archived_and_deleted_vehicles_are_not_reactivated(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        foreach (['sold', 'archived', 'deleted'] as $status) {
            $vehicle->update(['status' => $status]);
            $this->assertSame(1, $this->sync()['conflicts']);
            $this->assertSame(self::OLD_VIN, $vehicle->fresh()->vin);
            $this->assertSame($status, $vehicle->fresh()->status);
        }
    }

    public function test_name_mode_rolls_back_an_executed_sql_update_when_a_dependent_step_fails(): void
    {
        $vehicle = $this->vehicle();
        $before = $vehicle->getAttributes();
        $hashes = $this->imageHashes();
        $this->csv();
        $updated = false;
        Vehicle::updated(static function () use (&$updated): void {
            $updated = true;
            throw new RuntimeException('Failure after SQL update in isolated test');
        });
        try {
            $report = $this->sync();
        } finally {
            Vehicle::flushEventListeners();
        }
        $this->assertTrue($updated);
        $this->assertSame('FAILED', $report['result']);
        $this->assertSame(1, $report['failed']);
        $this->assertSame(0, $report['updated']);
        $this->assertSame($before, $vehicle->fresh()->getAttributes());
        $this->assertSame($hashes, $this->imageHashes());
    }

    public function test_confirmed_apply_saves_recovery_before_vin_change_and_accepts_a_matching_fingerprint(): void
    {
        $vehicle = $this->vehicle();
        $this->csv();
        $plan = $this->sync(true);
        Vehicle::updating(function () use ($vehicle): void {
            $recovery = json_decode(File::get($this->root.'/report.json.plan.json'), true);
            $this->assertSame($vehicle->id, $recovery['changes'][0]['vehicle_id']);
            $this->assertSame(self::OLD_VIN, $recovery['changes'][0]['before']['vin']);
            $this->assertSame(self::TARGET_VIN, $recovery['changes'][0]['after']['vin']);
        });
        try {
            $this->artisan('inventory:import-selective', $this->commandOptions() + ['--expect-plan' => $plan['plan_fingerprint']])
                ->expectsConfirmation('Apply this CSV synchronization and publish the listed vehicles?', 'yes')->assertSuccessful();
        } finally {
            Vehicle::flushEventListeners();
        }
        $this->assertSame(self::TARGET_VIN, $vehicle->fresh()->vin);
        $this->assertFileExists($this->root.'/report.json');
    }

    public function test_mode_requires_sync_flag_and_production_authorization_database_and_confirmation(): void
    {
        $this->vehicle();
        $this->csv();
        $this->artisan('inventory:import-selective', ['--match-by-name' => true])->expectsOutputToContain('requires --sync-csv-fields')->assertFailed();
        $this->app->instance('env', 'production');
        try {
            $options = $this->commandOptions();
            $this->artisan('inventory:import-selective', $options)->assertFailed();
            $options['--allow-production'] = true;
            if (DB::connection()->getDriverName() !== 'pgsql') {
                $this->artisan('inventory:import-selective', $options + ['--yes' => true])->assertFailed();
                $this->assertSame(self::OLD_VIN, Vehicle::sole()->vin);

                return;
            }
            config(['selective_import.production.database' => 'wrong_database']);
            $this->artisan('inventory:import-selective', $options + ['--yes' => true])->assertFailed();
            config(['selective_import.production.database' => DB::connection()->getDatabaseName()]);
            $this->artisan('inventory:import-selective', $options)->expectsConfirmation('Import the validated vehicles into this production database?', 'no')->assertFailed();
            $this->assertSame(self::OLD_VIN, Vehicle::sole()->vin);
            File::delete($this->root.'/report.json');
            $this->artisan('inventory:import-selective', $options + ['--no-interaction' => true])->assertFailed();
            File::delete($this->root.'/report.json');
            $this->artisan('inventory:import-selective', $options)->expectsConfirmation('Import the validated vehicles into this production database?', 'yes')->assertSuccessful();
            $this->assertSame(self::TARGET_VIN, Vehicle::sole()->vin);
            $plan = json_decode(File::get($this->root.'/report.json.plan.json'), true);
            $this->assertSame(self::OLD_VIN, $plan['changes'][0]['before']['vin']);
            $this->assertSame(self::TARGET_VIN, $plan['changes'][0]['after']['vin']);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
