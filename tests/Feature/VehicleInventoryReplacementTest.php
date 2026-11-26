<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\Inventory\InventorySnapshot;
use App\Services\VehicleInventoryReplacementService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

final class VehicleInventoryReplacementTest extends TestCase
{
    use RefreshDatabase;

    private string $source;

    private string $privatePath;

    private string $publicPath;

    private string $diskRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = sys_get_temp_dir().'/replacement-test-'.bin2hex(random_bytes(8));
        $this->privatePath = $this->source.'/runtime';
        $this->publicPath = $this->source.'/web';
        $this->diskRoot = $this->source.'/media';
        foreach ([$this->source.'/input', $this->privatePath, $this->publicPath, $this->diskRoot] as $path) {
            File::ensureDirectoryExists($path);
        }
        $this->app->useStoragePath($this->privatePath);
        $this->app->usePublicPath($this->publicPath);
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        symlink($this->diskRoot, $this->publicPath.'/storage');
    }

    protected function tearDown(): void
    {
        Event::forget('eloquent.created: '.Vehicle::class);
        File::deleteDirectory($this->source);
        parent::tearDown();
    }

    private function fixture(string $folder = 'one', array $overrides = []): string
    {
        $dir = $this->source.'/input/'.$folder;
        File::ensureDirectoryExists($dir);
        $r = array_replace(['year' => 2024, 'make' => 'Ford', 'model' => 'F-150Save', 'trim' => 'Raptor', 'vin' => '1FTFW1RG0RFA12345',
            'price' => '42500.50', 'stock_number' => 'HM001', 'mileage_mi' => 12345, 'transmission' => 'Automatic (10-Speed)',
            'drivetrain' => '4WD/AWD', 'body_type' => 'Truck', 'engine' => '3.5L V6', 'fuel_type' => 'Gasoline',
            'exterior_color' => 'Blue', 'interior_color' => 'Black', 'status' => 'available', 'is_active' => true, 'published' => true, 'price_on_request' => false], $overrides);
        File::put($dir.'/record.json', json_encode($r));
        File::put($dir.'/info.txt', 'VIN: '.$r['vin']."\nEngine: 3.5L V6\nTitle Status: Clean\nSeller: Old Cars\nLocation: Old Town");
        File::put($dir.'/description.txt', "DOUG'S TAKE\n\nGreat truck. No reserve auction! Call us at 555-123-4567. Dealer financing available.\n\nHIGHLIGHTS\n\nHeated seats.\n\nEQUIPMENT\n\n- Tow package\n\nMODIFICATIONS\n\n- Lift kit\n\nKNOWN FLAWS\n\nMinor accident damage. Dealer repaired the bumper.\n\nSERVICE HISTORY\n\nOil changed in 2024.\n\nSELLER NOTES\n\nThere is a loan on this vehicle. Title may only be available after the loan has been paid off. Due to modifications it may not pass emissions testing. Contact the seller for financing.");
        $photos = [];
        foreach (['002.webp', '001.webp'] as $index => $filename) {
            $variants = [];
            foreach (['thumb', 'medium', 'large'] as $variant) {
                File::ensureDirectoryExists($dir.'/'.$variant);
                $variants[$variant] = $variant.'/'.$filename;
                $image = imagecreatetruecolor(4, 4);
                imagewebp($image, $dir.'/'.$variants[$variant]);
            }
            $photos[] = ['output' => $filename, 'gallery_position' => $index + 1, 'variants' => $variants];
        }
        File::put($dir.'/manifest.json', json_encode(['vin' => $r['vin'], 'photos' => $photos]));
        File::put($dir.'/video.mp4', 'excluded');

        return $dir;
    }

    private function service(): VehicleInventoryReplacementService
    {
        return app(VehicleInventoryReplacementService::class);
    }

    private function replace(): array
    {
        $service = $this->service();
        $plan = $service->plan($this->source.'/input');

        return $service->replace($this->source.'/input', $plan['plan_fingerprint']);
    }

    private function oldVehicle(): Vehicle
    {
        $make = VehicleMake::create(['name' => 'Old Make', 'slug' => 'old-make']);
        $model = VehicleModel::create(['vehicle_make_id' => $make->id, 'name' => 'Old Model', 'slug' => 'old-model']);
        Storage::disk('public')->put('vehicles/old.webp', 'original image');
        $vehicle = Vehicle::create(['name' => 'Old Vehicle', 'slug' => 'old-vehicle', 'vin' => '1FTFW1RG0RFA99999', 'stock_number' => 'OLD',
            'vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'price' => '10000.00', 'main_image' => 'vehicles/old.webp']);
        $vehicle->images()->create(['path' => 'vehicles/old.webp', 'sort_order' => 0, 'is_main' => true]);

        return $vehicle;
    }

    public function test_complete_replacement_public_pages_media_order_and_history(): void
    {
        $old = $this->oldVehicle();
        $user = User::factory()->create();
        $lead = Lead::create(['vehicle_id' => $old->id, 'type' => 'vehicle_inquiry', 'first_name' => 'Test', 'phone' => '5551234567', 'message' => 'Keep me', 'payload' => ['custom' => 'preserved']]);
        $this->fixture('one', ['price_usd' => 42500.5]);
        $result = $this->replace();
        $this->assertSame('SUCCESS', $result['result']);
        $v = Vehicle::sole();
        $this->assertSame('1FTFW1RG0RFA12345', $v->vin);
        $this->assertSame('42500.50', $v->price);
        $this->assertSame('HM001', $v->stock_number);
        $this->assertSame(12345, $v->mileage);
        $this->assertSame('F-150', $v->vehicleModel->name);
        $this->assertSame('3.5L V6', $v->engine);
        $this->assertSame('automatic', $v->transmission);
        $this->assertSame('4wd/awd', $v->drivetrain);
        $this->assertSame('truck', $v->body_type);
        $this->assertSame('gasoline', $v->fuel_type);
        $this->assertSame('Blue', $v->exterior_color);
        $this->assertSame('Black', $v->interior_color);
        foreach (['KNOWN FLAWS', 'Minor accident damage', 'Dealer repaired', 'loan on this vehicle', 'paid off', 'not pass emissions', 'EQUIPMENT', 'MODIFICATIONS', 'Oil changed'] as $text) {
            $this->assertStringContainsString($text, $v->description);
        }
        foreach (['555-123-4567', 'No reserve', 'financing available', "DOUG'S TAKE", 'Contact the seller'] as $text) {
            $this->assertStringNotContainsString($text, $v->description);
        }
        $this->assertTrue($v->is_active);
        $this->assertFalse($v->price_on_request);
        $this->assertFalse($v->is_featured);
        $this->assertSame('available', $v->status);
        $this->assertNotNull($v->published_at);
        $this->assertSame(2, $v->images()->count());
        $this->assertStringEndsWith('/002.webp', $v->main_image);
        foreach (['thumb', 'medium', 'large'] as $variant) {
            $path = str_replace('/large/', '/'.$variant.'/', $v->main_image);
            $this->assertFileExists($this->publicPath.'/storage/'.$path);
        }
        $this->assertStringContainsString('/storage/vehicles/', $v->main_image_url);
        $this->assertStringContainsString('/medium/', $v->main_image_medium_url);
        $this->assertStringContainsString('/thumb/', $v->main_image_thumb_url);
        $this->assertStringContainsString('/storage/vehicles/', $v->images->first()->url);
        $this->assertNull($lead->fresh()->vehicle_id);
        $this->assertSame('preserved', $lead->fresh()->payload['custom']);
        $this->assertSame('Old Vehicle', $lead->fresh()->payload['vehicle_name']);
        $this->assertSame($old->vin, $lead->fresh()->payload['inventory_history'][0]['vin']);
        $this->assertSame('Keep me', $lead->fresh()->message);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('vehicle_makes', ['id' => $old->vehicle_make_id]);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->assertFileExists($result['backup'].'/restore.json');
        $this->assertFileExists($result['backup'].'/media/storage/vehicles/old.webp');
        $this->assertSame('original image', Storage::disk('public')->get('vehicles/old.webp'));
        $this->assertSame([], File::glob($this->diskRoot.'/vehicles/inventory-releases/*/*.mp4'));
        $this->withoutVite();
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->has('featuredVehicles', 1)->where('featuredVehicles.0.image', $v->main_image_url));
        $this->get('/inventory')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Inventory/Index')->has('vehicles.data', 1));
        $this->get('/inventory/'.$v->slug)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Inventory/Show')
            ->where('vehicle.stock_number', $v->public_stock_number)
            ->where('vehicle.main_image', $v->main_image_url)
            ->where('vehicle.main_image_thumb', $v->main_image_thumb_url)
            ->where('vehicle.main_image_medium', $v->main_image_medium_url)
            ->has('vehicle.images', 2)
            ->where('vehicle.images', function ($images) use ($v): bool {
                foreach ($images as $index => $image) {
                    $path = $v->images[$index]->path;
                    $this->assertSame(Storage::disk('public')->url($path), $image['url']);
                    $this->assertSame(Storage::disk('public')->url(str_replace('/large/', '/thumb/', $path)), $image['thumb_url']);
                    $this->assertSame(Storage::disk('public')->url(str_replace('/large/', '/medium/', $path)), $image['medium_url']);
                }

                return true;
            }));
    }

    public function test_snapshot_restore_recovers_images_and_links_without_losing_new_leads(): void
    {
        $old = $this->oldVehicle();
        $oldLead = Lead::create(['vehicle_id' => $old->id, 'first_name' => 'Old', 'phone' => '5551234567', 'payload' => ['keep' => true]]);
        $this->fixture();
        $result = $this->replace();
        $new = Vehicle::sole();
        $newLead = Lead::create(['vehicle_id' => $new->id, 'first_name' => 'New', 'phone' => '5551234567', 'message' => 'After replacement']);
        $oldLead->fresh()->update(['message' => 'Edited since import']);
        // Prove recovery uses snapshot media, not an incidental original file.
        Storage::disk('public')->delete('vehicles/old.webp');
        $plan = $this->service()->restorePlan($result['backup']);
        $restored = $this->service()->restore($result['backup'], $plan['plan_fingerprint']);
        $this->assertSame('RESTORED', $restored['result']);
        $v = Vehicle::sole();
        $this->assertSame($old->id, $v->id);
        $this->assertSame('original image', Storage::disk('public')->get($v->main_image));
        $this->assertSame($old->id, $oldLead->fresh()->vehicle_id);
        $this->assertSame('Edited since import', $oldLead->fresh()->message);
        $this->assertTrue($oldLead->fresh()->payload['keep']);
        $this->assertNull($newLead->fresh()->vehicle_id);
        $this->assertSame('After replacement', $newLead->fresh()->message);
        $this->assertSame($new->vin, $newLead->fresh()->payload['inventory_history'][0]['vin']);
        $this->assertSame(2, Lead::count());
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    public function test_tampered_snapshot_blocks_recovery(): void
    {
        $this->oldVehicle();
        $this->fixture();
        $result = $this->replace();
        File::put($result['backup'].'/media/storage/vehicles/old.webp', 'tampered');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Recovery media checksum failed');
        $this->service()->restorePlan($result['backup']);
    }

    public function test_repeat_is_noop_and_does_not_grow_backups_or_media(): void
    {
        $this->fixture();
        $first = $this->replace();
        $ids = Vehicle::pluck('id')->all();
        $second = $this->replace();
        $this->assertSame('UNCHANGED', $second['result']);
        $this->assertSame($ids, Vehicle::pluck('id')->all());
        $this->assertCount(1, File::directories($this->privatePath.'/app/private/inventory-backups'));
        $this->assertCount(1, Storage::disk('public')->directories('vehicles/inventory-releases'));
        $this->assertSame($first['media_release'], Storage::disk('public')->directories('vehicles/inventory-releases')[0]);
    }

    public function test_failure_halfway_rolls_back_database_leads_and_new_files(): void
    {
        $old = $this->oldVehicle();
        $lead = Lead::create(['vehicle_id' => $old->id, 'first_name' => 'Test', 'phone' => '5551234567', 'payload' => ['custom' => 'value']]);
        $this->fixture();
        $this->fixture('two', ['vin' => '1FTFW1RG0RFA12346', 'stock_number' => 'HM002']);
        $created = 0;
        Event::listen('eloquent.created: '.Vehicle::class, function () use (&$created): void {
            if (++$created === 2) {
                throw new RuntimeException('Injected halfway failure');
            }
        });
        try {
            $this->replace();
            $this->fail('Expected rollback');
        } catch (RuntimeException $e) {
            $this->assertSame('Injected halfway failure', $e->getMessage());
        }
        $this->assertSame($old->id, Vehicle::sole()->id);
        $this->assertSame($old->id, $lead->fresh()->vehicle_id);
        $this->assertSame(['custom' => 'value'], $lead->fresh()->payload);
        $this->assertSame('original image', Storage::disk('public')->get('vehicles/old.webp'));
        $this->assertSame([], Storage::disk('public')->directories('vehicles/inventory-releases'));
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    public function test_preflight_rejects_entire_set_and_never_changes_inventory(): void
    {
        $old = $this->oldVehicle();
        $dir = $this->fixture();
        unlink($dir.'/medium/001.webp');
        $plan = $this->service()->plan($this->source.'/input');
        $this->assertSame('BLOCKED', $plan['result']);
        $this->assertNotEmpty($plan['errors']);
        $this->artisan('inventory:replace', ['--source' => $this->source.'/input', '--dry-run' => true, '--json' => true])->assertFailed();
        $this->assertSame($old->id, Vehicle::sole()->id);
        $this->assertDirectoryDoesNotExist($this->privatePath.'/app/private/inventory-backups');
    }

    public function test_duplicate_vin_and_stock_invalid_fields_and_manifest_are_blocked(): void
    {
        $this->fixture();
        $this->fixture('two');
        $this->assertNotEmpty($this->service()->plan($this->source.'/input')['errors']);
        $this->fixture('two', ['vin' => '1FTFW1RG0RFA12346']);
        $this->assertNotEmpty($this->service()->plan($this->source.'/input')['errors']);
        $this->fixture('two', ['vin' => '1FTFW1RG0RFA12346', 'stock_number' => 'HM002', 'price' => null]);
        $this->assertNotEmpty($this->service()->plan($this->source.'/input')['errors']);
    }

    public function test_confirmation_production_and_stale_plan_guards(): void
    {
        $this->fixture();
        $source = $this->source.'/input';
        $this->artisan('inventory:replace', ['--source' => $source, '--json' => true])->assertFailed();
        $this->artisan('inventory:replace', ['--source' => $source, '--confirm-plan' => str_repeat('0', 64), '--json' => true])->assertFailed();
        $plan = $this->service()->plan($source);
        $this->oldVehicle();
        try {
            $this->service()->replace($source, $plan['plan_fingerprint']);
            $this->fail('Expected stale plan rejection');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('plan changed', $e->getMessage());
        }
        $this->app->detectEnvironment(fn () => 'production');
        try {
            $this->service()->replace($source, $plan['plan_fingerprint']);
            $this->fail('Expected production guard');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('--allow-production', $e->getMessage());
        }
        $this->artisan('inventory:replace', ['--source' => $source, '--dry-run' => true, '--json' => true])->assertFailed();
    }

    public function test_unknown_foreign_key_is_not_bypassed(): void
    {
        $this->fixture();
        Schema::create('custom_vehicle_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
        });
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Unaudited vehicle foreign key');
            $this->service()->plan($this->source.'/input');
        } finally {
            Schema::dropIfExists('custom_vehicle_history');
        }
    }

    public function test_dry_run_and_confirmed_cli_report_are_safe_and_machine_readable(): void
    {
        $this->fixture();
        $source = $this->source.'/input';
        $this->artisan('inventory:replace', ['--source' => $source, '--dry-run' => true, '--json' => true])->assertSuccessful();
        $this->assertSame(0, Vehicle::count());
        $this->assertDirectoryDoesNotExist($this->privatePath.'/app/private/inventory-backups');
        $plan = $this->service()->plan($source);
        $path = $this->source.'/result.json';
        $this->artisan('inventory:replace', ['--source' => $source, '--confirm-plan' => $plan['plan_fingerprint'], '--json' => true, '--report' => $path])->assertSuccessful();
        $report = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('SUCCESS', $report['result']);
        $this->assertSame(1, $report['created']);
        $this->assertArrayNotHasKey('plans', $report);
        $this->assertSame(0600, fileperms($path) & 0777);
        $this->artisan('inventory:replace', ['--source' => $source, '--json' => true, '--report' => $path])->assertFailed();
        $this->assertSame('SUCCESS', json_decode(File::get($path), true)['result']);
    }

    public function test_changed_source_after_confirmation_is_rejected_before_staging(): void
    {
        $dir = $this->fixture();
        $plan = $this->service()->plan($this->source.'/input');
        File::append($dir.'/description.txt', "\nAdditional factual description.");
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('plan changed');
        $this->service()->replace($this->source.'/input', $plan['plan_fingerprint']);
    }

    public function test_retention_is_bounded_and_stale_recovery_plan_is_rejected(): void
    {
        $this->fixture();
        $source = $this->source.'/input';
        $last = null;
        for ($i = 0; $i < 5; $i++) {
            $plan = $this->service()->plan($source);
            $last = $this->service()->replace($source, $plan['plan_fingerprint'], repeat: true);
        }
        $this->assertCount(3, File::directories($this->privatePath.'/app/private/inventory-backups'));
        $this->assertLessThanOrEqual(4, count(Storage::disk('public')->directories('vehicles/inventory-releases')));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('plan changed');
        $this->service()->restore($last['backup'], str_repeat('0', 64));
    }

    public function test_missing_or_wrong_storage_link_blocks_replacement(): void
    {
        $this->fixture();
        unlink($this->publicPath.'/storage');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('public/storage symlink');
        $this->service()->plan($this->source.'/input');
    }

    public function test_backup_failure_prevents_deletion_and_cleans_new_media(): void
    {
        $old = $this->oldVehicle();
        $this->fixture();
        $this->app->instance(InventorySnapshot::class, new class extends InventorySnapshot
        {
            public function create(string $fingerprint, array $catalogue): string
            {
                throw new RuntimeException('Injected backup failure');
            }
        });
        try {
            $this->replace();
            $this->fail('Expected backup failure');
        } catch (RuntimeException $e) {
            $this->assertSame('Injected backup failure', $e->getMessage());
        }
        $this->assertSame($old->id, Vehicle::sole()->id);
        $this->assertSame([], Storage::disk('public')->directories('vehicles/inventory-releases'));
    }
}
