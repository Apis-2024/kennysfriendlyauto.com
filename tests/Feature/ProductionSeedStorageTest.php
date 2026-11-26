<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\VehicleStorageService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\VehicleSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

final class ProductionSeedStorageTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    private string $originalPublic;

    private string $originalStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandbox = sys_get_temp_dir().'/sw-storage-test-'.bin2hex(random_bytes(8));
        $this->originalPublic = public_path();
        $this->originalStorage = storage_path();
        File::ensureDirectoryExists($this->sandbox.'/public');
        $this->app->usePublicPath($this->sandbox.'/public');
        $this->app->useStoragePath($this->sandbox.'/storage');
        config(['filesystems.disks.public.root' => storage_path('app/public')]);
        Storage::forgetDisk('public');
    }

    protected function tearDown(): void
    {
        $this->app->usePublicPath($this->originalPublic);
        $this->app->useStoragePath($this->originalStorage);
        File::deleteDirectory($this->sandbox);
        parent::tearDown();
    }

    public function test_missing_link_and_target_are_created_and_correct_existing_link_is_unchanged(): void
    {
        $this->artisan('inventory:storage-check')->expectsOutputToContain('missing')->assertFailed();
        $this->artisan('inventory:storage-check', ['--repair' => true])->assertSuccessful();
        $this->assertTrue(is_link(public_path('storage')));
        $this->assertSame(realpath(storage_path('app/public')), realpath(public_path('storage')));
        $inode = lstat(public_path('storage'))['ino'];
        $this->artisan('inventory:storage-check', ['--repair' => true])->assertSuccessful();
        $this->assertSame($inode, lstat(public_path('storage'))['ino']);
    }

    public function test_real_directory_conflict_preserves_its_data(): void
    {
        File::ensureDirectoryExists(public_path('storage'));
        File::put(public_path('storage/customer-upload.webp'), 'original upload');
        $this->artisan('inventory:storage-check', ['--repair' => true])->expectsOutputToContain('real file or directory')->assertFailed();
        $this->assertSame('original upload', File::get(public_path('storage/customer-upload.webp')));
    }

    public function test_wrong_link_is_not_replaced_or_its_files_deleted(): void
    {
        File::ensureDirectoryExists($this->sandbox.'/elsewhere');
        File::put($this->sandbox.'/elsewhere/upload.webp', 'keep');
        symlink($this->sandbox.'/elsewhere', public_path('storage'));
        $this->artisan('inventory:storage-check', ['--repair' => true])->expectsOutputToContain('wrong target')->assertFailed();
        $this->assertSame($this->sandbox.'/elsewhere', readlink(public_path('storage')));
        $this->assertSame('keep', File::get($this->sandbox.'/elsewhere/upload.webp'));
    }

    public function test_storage_images_copy_from_audited_sources_and_urls_resolve_without_replacing_uploads(): void
    {
        $vehicle = $this->vehicle(['main_image' => 'vehicles/sample/large/main.webp']);
        $vehicle->images()->create(['path' => 'vehicles/sample/large/gallery.webp', 'sort_order' => 0]);
        File::ensureDirectoryExists(public_path('vehicles/sample/large'));
        File::ensureDirectoryExists(public_path('images/vehicles/sample/large'));
        File::put(public_path('vehicles/sample/large/main.webp'), 'source main');
        File::put(public_path('images/vehicles/sample/large/gallery.webp'), 'source gallery');
        $this->artisan('inventory:storage-check', ['--repair' => true])->expectsOutputToContain('2 copied')->assertSuccessful();
        $this->assertSame('source main', File::get(public_path('storage/vehicles/sample/large/main.webp')));
        $this->assertSame('source gallery', File::get(public_path('storage/vehicles/sample/large/gallery.webp')));
        $this->assertStringEndsWith('/storage/vehicles/sample/large/main.webp', $vehicle->main_image_url);
        $this->assertStringEndsWith('/storage/vehicles/sample/large/gallery.webp', $vehicle->images()->firstOrFail()->url);

        File::put(storage_path('app/public/vehicles/sample/large/main.webp'), 'admin upload');
        $this->artisan('inventory:seed-production', ['--force' => true])->assertSuccessful();
        $this->artisan('inventory:seed-production', ['--force' => true])->assertSuccessful();
        $this->assertSame('admin upload', File::get(storage_path('app/public/vehicles/sample/large/main.webp')));
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertDatabaseCount('vehicle_images', 1);
    }

    public function test_prepared_public_images_keep_the_existing_public_url_strategy(): void
    {
        $vehicle = $this->vehicle(['main_image' => 'images/vehicles/sample/main.webp']);
        $vehicle->images()->create(['path' => 'images/vehicles/sample/main.webp']);
        File::ensureDirectoryExists(public_path('images/vehicles/sample'));
        File::put(public_path('images/vehicles/sample/main.webp'), 'prepared image');
        $this->artisan('inventory:storage-check', ['--repair' => true])->expectsOutputToContain('2 public images')->assertSuccessful();
        $this->assertStringEndsWith('/images/vehicles/sample/main.webp', $vehicle->main_image_url);
        $this->assertFileDoesNotExist(storage_path('app/public/vehicles/sample/main.webp'));
    }

    public function test_missing_main_and_gallery_images_report_record_and_field_and_prevent_seeding(): void
    {
        $vehicle = $this->vehicle(['main_image' => 'vehicles/missing/main.webp']);
        $vehicle->images()->create(['path' => 'vehicles/missing/gallery.webp']);
        $this->artisan('inventory:seed-production', ['--force' => true])
            ->expectsOutputToContain('main_image: Missing or unreadable storage image: vehicles/missing/main.webp')
            ->assertFailed();
        $this->assertDatabaseCount('vehicle_makes', 1);
        $this->assertDatabaseCount('vehicle_models', 1);
        $this->assertDatabaseCount('vehicles', 1);
    }

    public function test_production_allowlist_is_idempotent_and_preserves_admin_edits_credentials_inventory_and_leads(): void
    {
        $vehicle = $this->vehicle();
        $make = $vehicle->make;
        $make->update(['name' => 'Ford edited by admin', 'description' => 'Keep', 'logo' => 'custom.webp', 'is_active' => false]);
        $model = $vehicle->vehicleModel;
        $model->update(['description' => 'Keep model', 'sort_order' => 99, 'is_active' => false]);
        $user = User::query()->create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => Hash::make('unchanged password')]);
        $lead = Lead::query()->create(['first_name' => 'Existing customer', 'phone' => '+18145550100', 'message' => 'Keep this inquiry']);
        $password = $user->password;
        $this->artisan('inventory:seed-production', ['--force' => true])->assertSuccessful();
        $counts = [VehicleMake::query()->count(), VehicleModel::query()->count()];
        $this->artisan('inventory:seed-production', ['--force' => true])->assertSuccessful();
        $this->assertSame($counts, [VehicleMake::query()->count(), VehicleModel::query()->count()]);
        $this->assertSame('Ford edited by admin', $make->fresh()->name);
        $this->assertSame('Keep', $make->fresh()->description);
        $this->assertSame('custom.webp', $make->fresh()->logo);
        $this->assertFalse($make->fresh()->is_active);
        $this->assertSame('Keep model', $model->fresh()->description);
        $this->assertSame(99, $model->fresh()->sort_order);
        $this->assertFalse($model->fresh()->is_active);
        $this->assertSame($password, $user->fresh()->password);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertDatabaseCount('leads', 1);
        $this->assertSame('Keep this inquiry', $lead->fresh()->message);
    }

    public function test_a_seed_failure_rolls_back_taxonomy_and_keeps_existing_records(): void
    {
        VehicleModel::creating(function (): void {
            throw new RuntimeException('Synthetic seed failure.');
        });
        $this->artisan('inventory:seed-production', ['--force' => true])->expectsOutputToContain('Synthetic seed failure')->assertFailed();
        $this->assertDatabaseCount('vehicle_makes', 0);
        $this->assertDatabaseCount('vehicle_models', 0);
        $this->assertTrue(is_link(public_path('storage')));
    }

    public function test_demo_seeders_are_explicitly_forbidden_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        foreach ([DatabaseSeeder::class, VehicleSeeder::class] as $seeder) {
            try {
                app($seeder)->run();
                $this->fail('A demo seeder ran in production.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('forbidden in production', $exception->getMessage());
            }
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('vehicles', 0);
    }

    public function test_traversal_image_path_is_rejected_without_copying(): void
    {
        $this->vehicle(['main_image' => 'vehicles/../../outside.webp']);
        $this->artisan('inventory:storage-check', ['--repair' => true])->expectsOutputToContain('Unsupported image path')->assertFailed();
        $this->assertFileDoesNotExist(storage_path('outside.webp'));
    }

    public function test_existing_storage_symlink_cannot_redirect_image_copy_outside_the_public_disk(): void
    {
        $this->vehicle(['main_image' => 'vehicles/outside.webp']);
        File::ensureDirectoryExists(storage_path('app/public'));
        File::ensureDirectoryExists($this->sandbox.'/private');
        File::ensureDirectoryExists(public_path('vehicles'));
        File::put(public_path('vehicles/outside.webp'), 'source');
        symlink($this->sandbox.'/private', storage_path('app/public/vehicles'));
        $this->artisan('inventory:storage-check', ['--repair' => true])->expectsOutputToContain('outside its public storage root')->assertFailed();
        $this->assertFileDoesNotExist($this->sandbox.'/private/outside.webp');
    }

    public function test_an_upload_arriving_during_recovery_is_preserved_by_atomic_publication(): void
    {
        $this->vehicle(['main_image' => 'vehicles/race/main.webp']);
        File::ensureDirectoryExists(storage_path('app/public'));
        File::ensureDirectoryExists(public_path('vehicles/race'));
        File::put(public_path('vehicles/race/main.webp'), 'prepared source');
        $files = new class extends Filesystem
        {
            public function ensureDirectoryExists($path, $mode = 0755, $recursive = true)
            {
                parent::ensureDirectoryExists($path, $mode, $recursive);
                // Simulate an administrator upload completing after the initial
                // destination-exists check and before recovery is published.
                file_put_contents($path.'/main.webp', 'concurrent administrator upload');
            }
        };
        $report = (new VehicleStorageService($files))->verify(true);
        $this->assertSame(0, $report['copied']);
        $this->assertSame('concurrent administrator upload', File::get(storage_path('app/public/vehicles/race/main.webp')));
        $this->assertSame([], glob(storage_path('app/public/vehicles/race/.vehicle-copy-*')));
    }

    private function vehicle(array $attributes = []): Vehicle
    {
        $make = VehicleMake::query()->create(['name' => 'Ford', 'slug' => 'ford']);
        $model = VehicleModel::query()->create(['vehicle_make_id' => $make->id, 'name' => 'F-150', 'slug' => 'f-150']);

        return Vehicle::query()->create($attributes + [
            'vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id,
            'name' => 'Existing vehicle', 'slug' => 'existing-vehicle', 'stock_number' => 'EXISTING-001',
            'status' => 'available', 'is_active' => true, 'published_at' => now(),
        ]);
    }
}
