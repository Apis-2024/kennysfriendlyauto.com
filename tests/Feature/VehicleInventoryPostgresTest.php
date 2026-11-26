<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\VehicleInventoryReplacementService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Opt-in integration test against an explicitly isolated local PostgreSQL instance. */
final class VehicleInventoryPostgresTest extends TestCase
{
    public function test_real_prepared_inventory_pg_dump_rollback_idempotency_and_recovery(): void
    {
        if (getenv('INVENTORY_PG_TEST_DATABASE') !== 'selective_inventory_test') {
            $this->markTestSkipped('Set INVENTORY_PG_TEST_DATABASE=selective_inventory_test on disposable localhost PostgreSQL:55439.');
        }
        config(['database.default' => 'inventory_test', 'database.connections.inventory_test' => [
            'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 55439, 'database' => 'selective_inventory_test',
            'username' => getenv('INVENTORY_PG_TEST_USER') ?: get_current_user(), 'password' => '', 'charset' => 'utf8',
            'prefix' => '', 'search_path' => 'public', 'sslmode' => 'disable',
        ]]);
        DB::purge('inventory_test');
        $this->assertSame('selective_inventory_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame(0, Vehicle::count(), 'Use a NEW disposable database for this test.');
        $source = getenv('INVENTORY_REAL_SOURCE') ?: base_path('public/import-vehicles');
        $root = sys_get_temp_dir().'/inventory-pg-run-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($root.'/storage');
        File::ensureDirectoryExists($root.'/web');
        File::ensureDirectoryExists($root.'/storage/app/public');
        $this->app->useStoragePath($root.'/storage');
        $this->app->usePublicPath($root.'/web');
        config(['filesystems.disks.public.root' => $root.'/storage/app/public']);
        Storage::forgetDisk('public');
        symlink($root.'/storage/app/public', $root.'/web/storage');
        $service = app(VehicleInventoryReplacementService::class);
        $make = VehicleMake::create(['name' => 'Historical Make', 'slug' => 'historical-make']);
        $model = VehicleModel::create(['vehicle_make_id' => $make->id, 'name' => 'Historical Model', 'slug' => 'historical-model']);
        $old = Vehicle::create(['vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'slug' => 'historical-car', 'name' => 'Historical Car', 'vin' => '1FTFW1RG0RFA99999']);
        $lead = Lead::create(['vehicle_id' => $old->id, 'first_name' => 'History', 'phone' => '5551234567', 'message' => 'Keep history']);
        $plan = $service->plan($source);
        $this->assertSame([], $plan['errors']);
        $this->assertGreaterThan(0, $plan['incoming']);
        // Exercise the production identity guard on the disposable database, without production credentials.
        $this->app->detectEnvironment(fn () => 'production');
        config(['selective_import.production' => ['database' => 'selective_inventory_test', 'username' => DB::connection()->getConfig('username'), 'addresses' => ['127.0.0.1'], 'port' => 55439]]);
        fwrite(STDERR, "\nValidated {$plan['incoming']} records / {$plan['photos']} photos; exercising production PostgreSQL replacement.\n");
        try {
            $result = $service->replace($source, $plan['plan_fingerprint'], true);
            $this->assertSame('SUCCESS', $result['result']);
            $this->assertSame($plan['incoming'], Vehicle::count());
            $this->assertSame($plan['photos'], DB::table('vehicle_images')->count());
            $this->assertNull($lead->fresh()->vehicle_id);
            $this->assertFileExists($result['backup'].'/database.dump');
            $manifest = json_decode(File::get($result['backup'].'/restore.json'), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(hash_file('sha256', $result['backup'].'/database.dump'), $manifest['database_sha256']);
            $archive = new Process(['pg_restore', '--data-only', '--table=vehicles', '--file=-', $result['backup'].'/database.dump']);
            $this->assertSame(0, $archive->run());
            $this->assertStringContainsString('Historical Car', $archive->getOutput());
            $this->assertStringNotContainsString($plan['plans'][0]['data']['vin'], $archive->getOutput());
            $ids = Vehicle::pluck('id')->all();
            $repeatPlan = $service->plan($source);
            $this->assertSame('UNCHANGED', $repeatPlan['result']);
            $noop = $service->replace($source, $repeatPlan['plan_fingerprint'], true);
            $this->assertSame('UNCHANGED', $noop['result']);
            $this->assertSame($ids, Vehicle::pluck('id')->all());
            $count = 0;
            Event::listen('eloquent.created: '.Vehicle::class, function () use (&$count): void {
                if (++$count === 2) {
                    throw new RuntimeException('Injected PostgreSQL halfway failure');
                }
            });
            try {
                $service->replace($source, $repeatPlan['plan_fingerprint'], true, true);
                $this->fail('Expected PostgreSQL rollback');
            } catch (RuntimeException $exception) {
                $this->assertSame('Injected PostgreSQL halfway failure', $exception->getMessage());
            } finally {
                Event::forget('eloquent.created: '.Vehicle::class);
            }
            $this->assertSame($ids, Vehicle::pluck('id')->all());
            $this->assertSame(1, Lead::count());
            $this->assertSame($plan['photos'], DB::table('vehicle_images')->count());
            $storageStatus = Artisan::call('inventory:storage-check');
            $this->assertSame(0, $storageStatus, Artisan::output());
            $restorePlan = $service->restorePlan($result['backup']);
            $restored = $service->restore($result['backup'], $restorePlan['plan_fingerprint'], true);
            $this->assertSame('RESTORED', $restored['result']);
            $this->assertSame($old->id, Vehicle::sole()->id);
            $this->assertSame($old->id, $lead->fresh()->vehicle_id);
            $this->assertSame('Keep history', $lead->fresh()->message);
            $this->assertSame(0, DB::table('vehicle_images')->count());
            fwrite(STDERR, "PostgreSQL replacement, pg_dump, replay, injected rollback, storage and recovery passed. Artifacts: {$root}\n");
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }
}
