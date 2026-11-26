<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\Inventory\InventorySnapshot;
use App\Services\Inventory\PreparedInventoryReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Throwable;

final class VehicleInventoryReplacementService
{
    public function __construct(private PreparedInventoryReader $reader, private InventorySnapshot $snapshots) {}

    public function plan(string $source): array
    {
        app(SelectiveWheelsVehicleImporter::class)->assertDatabase(app()->environment('production'));
        $this->assertSchema();
        $this->assertStorage();
        if (DB::connection()->getDriverName() === 'pgsql') {
            $finder = new ExecutableFinder;
            if ($finder->find('pg_dump') === null || $finder->find('pg_restore') === null) {
                throw new RuntimeException('PostgreSQL replacement requires pg_dump and pg_restore in the deployment user PATH.');
            }
        }
        $plan = $this->reader->read($source);
        $catalogue = $this->catalogue();
        $plan['environment'] = app()->environment();
        $plan['database'] = DB::connection()->getDriverName();
        $plan['existing_vehicles'] = count($catalogue['vehicles']);
        $plan['existing_images'] = count($catalogue['vehicle_images']);
        $plan['smoke'] = null;
        foreach ($catalogue['vehicles'] as $row) {
            if ($row['is_active'] && $row['status'] === 'available' && $row['main_image']) {
                $plan['smoke'] = ['vehicle' => '/inventory/'.$row['slug'], 'image' => '/'.(str_starts_with($row['main_image'], 'images/') ? '' : 'storage/').$row['main_image']];
                break;
            }
        }
        $plan['catalogue_fingerprint'] = $this->digest($catalogue);
        $plan['plan_fingerprint'] = $this->digest([$plan['source_fingerprint'], $plan['catalogue_fingerprint']]);
        foreach ($plan['plans'] as $vehicle) {
            $make = VehicleMake::where('slug', Str::slug($vehicle['make']))->first();
            if ($make && mb_strtolower($make->name) !== mb_strtolower($vehicle['make'])) {
                $plan['errors'][] = 'Make slug collision: '.$vehicle['make'];
            }
            if ($make) {
                $model = VehicleModel::where('vehicle_make_id', $make->id)->where('slug', Str::slug($vehicle['model']))->first();
                if ($model && mb_strtolower($model->name) !== mb_strtolower($vehicle['model'])) {
                    $plan['errors'][] = 'Model slug collision: '.$vehicle['model'];
                }
            }
        }
        $plan['result'] = $plan['errors'] === [] ? 'READY' : 'BLOCKED';
        if ($plan['errors'] === [] && $this->unchanged($plan)) {
            $plan['result'] = 'UNCHANGED';
        }

        return $plan;
    }

    public function report(array $plan): array
    {
        unset($plan['plans']);

        return $plan;
    }

    public function replace(string $source, string $confirmedFingerprint, bool $productionAuthorized = false, bool $repeat = false): array
    {
        if (app()->environment('production') && ! $productionAuthorized) {
            throw new RuntimeException('Production replacement requires --allow-production.');
        }
        File::ensureDirectoryExists(storage_path('app/private'), 0700);
        $lock = fopen(storage_path('app/private/inventory-replacement.lock'), 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new RuntimeException('Another inventory operation is running.');
        }
        $mask = umask(0002);
        $release = null;
        $committed = false;
        $transactionStarted = false;
        try {
            $plan = $this->plan($source);
            $this->assertApproved($plan, $confirmedFingerprint);
            if ($plan['result'] === 'UNCHANGED' && ! $repeat) {
                return $this->report($plan) + ['created' => 0, 'backup' => null];
            }
            $disk = Storage::disk('public');
            $release = 'vehicles/inventory-releases/'.Str::uuid();
            $staging = $release.'.staging';
            try {
                foreach ($plan['plans'] as $vehicle) {
                    foreach ($vehicle['images'] as $filename => $variants) {
                        foreach ($variants as $variant => $image) {
                            $path = $staging.'/'.strtolower($vehicle['data']['vin']).'/'.$variant.'/'.$filename;
                            File::ensureDirectoryExists(dirname($disk->path($path)), 0775);
                            if (! copy($image['source'], $disk->path($path)) || hash_file('sha256', $disk->path($path)) !== $image['hash']) {
                                throw new RuntimeException('Staged media checksum mismatch.');
                            }
                            chmod($disk->path($path), 0664);
                        }
                    }
                }
                // Publish immutable files BEFORE referencing them. Existing readers keep old paths.
                if (! rename($disk->path($staging), $disk->path($release))) {
                    throw new RuntimeException('Cannot activate staged media namespace.');
                }
            } finally {
                if ($disk->directoryExists($staging)) {
                    $disk->deleteDirectory($staging);
                }
            }
            DB::beginTransaction();
            $transactionStarted = true;
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                DB::statement("SET LOCAL lock_timeout = '10s'");
                DB::statement('LOCK TABLE vehicle_makes, vehicle_models, vehicles, vehicle_images, leads IN SHARE ROW EXCLUSIVE MODE');
            }
            // Re-read source and database under the lock; source delivery is an immutable namespace.
            $fresh = $this->plan($source);
            $this->assertApproved($fresh, $confirmedFingerprint);
            $catalogue = $this->catalogue();
            $catalogue['lead_links'] = DB::table('leads')->whereNotNull('vehicle_id')->orderBy('id')->get(['id', 'vehicle_id', 'payload'])->map(fn ($row) => (array) $row)->all();
            $backup = $this->snapshots->create($confirmedFingerprint, $catalogue);
            $leadCount = DB::table('leads')->count();
            $this->preserveLeadHistory();
            // The audited FK permits only image cascade and lead SET NULL. Taxonomy is retained.
            DB::table('vehicle_images')->delete();
            DB::table('vehicles')->delete();
            foreach ($fresh['plans'] as $vehicle) {
                $make = VehicleMake::firstOrCreate(['slug' => Str::slug($vehicle['make'])], ['name' => $vehicle['make'], 'is_active' => true]);
                $model = VehicleModel::firstOrCreate(['vehicle_make_id' => $make->id, 'slug' => Str::slug($vehicle['model'])], ['name' => $vehicle['model'], 'is_active' => true]);
                $v = Vehicle::create($vehicle['data'] + ['vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'published_at' => now()]);
                foreach (array_keys($vehicle['images']) as $index => $filename) {
                    $path = $release.'/'.strtolower($v->vin).'/large/'.$filename;
                    $v->images()->create(['path' => $path, 'alt' => $v->name, 'sort_order' => $index, 'is_main' => $index === 0]);
                    if ($index === 0) {
                        $v->update(['main_image' => $path]);
                    }
                }
            }
            $this->verify($fresh, $release);
            if (DB::table('leads')->count() !== $leadCount) {
                throw new RuntimeException('Lead preservation invariant failed.');
            }
            $state = ['source_fingerprint' => $fresh['source_fingerprint'], 'catalogue_fingerprint' => $this->digest($this->catalogue())];
            if (! $disk->put($release.'/state.json', json_encode($state, JSON_THROW_ON_ERROR))) {
                throw new RuntimeException('Cannot write idempotency state.');
            }
            DB::commit();
            $transactionStarted = false;
            $committed = true;
            $report = $this->report($fresh);
            $report['result'] = 'SUCCESS';
            $report['created'] = $fresh['incoming'];
            $report['backup'] = $backup;
            $report['media_release'] = $release;
            $first = $fresh['plans'][0];
            $report['smoke'] = ['vehicle' => '/inventory/'.$first['data']['slug'],
                'image' => '/storage/'.$release.'/'.strtolower($first['data']['vin']).'/large/'.array_key_first($first['images'])];
            // Only housekeeping follows commit. A cleanup failure cannot undo a successful switch.
            try {
                $this->snapshots->prune();
                $this->pruneReleases($release);
            } catch (Throwable) {
                $report['warnings'][] = 'Import succeeded; backup/media retention cleanup needs attention.';
            }

            return $report;
        } catch (Throwable $exception) {
            $rollbackKnown = false;
            if ($transactionStarted) {
                try {
                    DB::rollBack();
                    $rollbackKnown = true;
                } catch (Throwable) {
                    // A lost COMMIT response is ambiguous. Never remove possibly live files.
                }
            } else {
                $rollbackKnown = true;
            }
            if (! $committed && $release !== null && $rollbackKnown) {
                try {
                    // Re-check on the connection: a successful but ambiguous COMMIT must retain media.
                    if (! DB::table('vehicle_images')->where('path', 'like', $release.'/%')->exists()) {
                        Storage::disk('public')->deleteDirectory($release);
                    }
                } catch (Throwable) {
                    // Keep recoverable files if database connectivity is uncertain.
                }
            }
            throw $exception;
        } finally {
            umask($mask);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Restore only catalogue rows and old lead links, preserving all independent live data. */
    public function restorePlan(string $backup): array
    {
        app(SelectiveWheelsVehicleImporter::class)->assertDatabase(app()->environment('production'));
        $this->assertSchema();
        $this->assertStorage();
        $root = realpath(storage_path('app/private/inventory-backups'));
        $path = realpath($backup);
        if ($root === false || $path === false || dirname($path) !== $root || is_link($backup)) {
            throw new RuntimeException('Backup must be a direct child of the private inventory-backups directory.');
        }
        $bytes = File::get($path.'/restore.json');
        $snapshot = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        if (($snapshot['version'] ?? null) !== 1) {
            throw new RuntimeException('Unsupported recovery snapshot.');
        }
        foreach ($snapshot['files'] as $relative => $file) {
            $source = realpath($path.'/'.$file['backup']);
            if ($source === false || ! str_starts_with($source, $path.'/media/') || ! is_readable($source)
                || hash_file('sha256', $source) !== $file['sha256']) {
                throw new RuntimeException('Recovery media checksum failed: '.$relative);
            }
        }
        foreach (['vehicle_makes', 'vehicle_models'] as $table) {
            foreach ($snapshot['catalogue'][$table] as $row) {
                $actual = DB::table($table)->where('id', $row['id'])->first();
                if ($actual === null || $actual->name !== $row['name'] || $actual->slug !== $row['slug']
                    || ($table === 'vehicle_models' && $actual->vehicle_make_id != $row['vehicle_make_id'])) {
                    throw new RuntimeException('Recovery taxonomy identity changed. Resolve manually without deleting shared taxonomy.');
                }
            }
        }
        $fingerprint = $this->digest([hash('sha256', $bytes), $this->digest($this->catalogue())]);

        return ['result' => 'READY', 'backup' => $path, 'plan_fingerprint' => $fingerprint,
            'existing_vehicles' => Vehicle::count(), 'incoming' => count($snapshot['catalogue']['vehicles']),
            'snapshot' => $snapshot, 'errors' => []];
    }

    public function restore(string $backup, string $fingerprint, bool $productionAuthorized = false): array
    {
        if (app()->environment('production') && ! $productionAuthorized) {
            throw new RuntimeException('Production recovery requires --allow-production.');
        }
        $lock = fopen(storage_path('app/private/inventory-replacement.lock'), 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new RuntimeException('Another inventory operation is running.');
        }
        $mask = umask(0002);
        $release = 'vehicles/inventory-releases/'.Str::uuid();
        $disk = Storage::disk('public');
        $started = false;
        try {
            $plan = $this->restorePlan($backup);
            $this->assertApproved($plan, $fingerprint);
            $snapshot = $plan['snapshot'];
            $mapping = [];
            foreach ($snapshot['files'] as $relative => $file) {
                // Recovery also uses a new immutable namespace; no live path is overwritten.
                if (preg_match('~(^/|\\\\|(?:^|/)\.\.?(/|$)|[%?#:\x00-\x1f])~', $relative)) {
                    throw new RuntimeException('Unsafe recovery media path.');
                }
                $target = $release.'/restored/'.$relative;
                File::ensureDirectoryExists(dirname($disk->path($target)), 0775);
                if (! copy($plan['backup'].'/'.$file['backup'], $disk->path($target))
                    || hash_file('sha256', $disk->path($target)) !== $file['sha256']) {
                    throw new RuntimeException('Recovery media staging failed.');
                }
                chmod($disk->path($target), 0664);
                $mapping[$relative] = $target;
            }
            DB::beginTransaction();
            $started = true;
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                DB::statement("SET LOCAL lock_timeout = '10s'");
                DB::statement('LOCK TABLE vehicle_makes, vehicle_models, vehicles, vehicle_images, leads IN SHARE ROW EXCLUSIVE MODE');
            }
            $this->assertApproved($this->restorePlan($backup), $fingerprint);
            $current = $this->catalogue();
            $current['lead_links'] = DB::table('leads')->whereNotNull('vehicle_id')->orderBy('id')->get(['id', 'vehicle_id', 'payload'])->map(fn ($r) => (array) $r)->all();
            $recoveryBackup = $this->snapshots->create($fingerprint, $current);
            $unlinked = DB::table('leads')->whereNull('vehicle_id')->pluck('id')->all();
            $leadCount = DB::table('leads')->count();
            $this->preserveLeadHistory();
            DB::table('vehicle_images')->delete();
            DB::table('vehicles')->delete();
            foreach ($snapshot['catalogue']['vehicles'] as $row) {
                if ($row['main_image']) {
                    $row['main_image'] = $mapping[$row['main_image']] ?? throw new RuntimeException('Recovery main image is absent.');
                }
                DB::table('vehicles')->insert($row);
            }
            foreach ($snapshot['catalogue']['vehicle_images'] as $row) {
                $row['path'] = $mapping[$row['path']] ?? throw new RuntimeException('Recovery gallery image is absent.');
                DB::table('vehicle_images')->insert($row);
            }
            foreach ($snapshot['catalogue']['lead_links'] ?? [] as $link) {
                if (in_array($link['id'], $unlinked, true)) {
                    // Retain edited payloads/messages and post-import leads; reattach only previously unlinked history.
                    DB::table('leads')->where('id', $link['id'])->whereNull('vehicle_id')->update(['vehicle_id' => $link['vehicle_id']]);
                }
            }
            if (Vehicle::count() !== $plan['incoming'] || DB::table('leads')->count() !== $leadCount
                || DB::table('vehicle_images')->count() !== count($snapshot['catalogue']['vehicle_images'])) {
                throw new RuntimeException('Recovery count invariant failed.');
            }
            foreach ($mapping as $target) {
                if (realpath(public_path('storage/'.$target)) !== realpath($disk->path($target))) {
                    throw new RuntimeException('Recovery public URL invariant failed.');
                }
            }
            DB::commit();
            $started = false;
            unset($plan['snapshot']);
            $plan['result'] = 'RESTORED';
            $plan['recovery_backup'] = $recoveryBackup;

            return $plan;
        } catch (Throwable $exception) {
            if ($started) {
                try {
                    DB::rollBack();
                } catch (Throwable) {
                    // Preserve media if commit outcome is uncertain.
                }
            }
            try {
                if (! DB::table('vehicle_images')->where('path', 'like', $release.'/%')->exists()
                    && ! DB::table('vehicles')->where('main_image', 'like', $release.'/%')->exists()) {
                    $disk->deleteDirectory($release);
                }
            } catch (Throwable) {
                // Do not guess when database connectivity is lost.
            }
            throw $exception;
        } finally {
            umask($mask);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function preserveLeadHistory(): void
    {
        DB::table('leads')->whereNotNull('vehicle_id')->orderBy('id')->chunkById(100, function ($leads): void {
            foreach ($leads as $lead) {
                $vehicle = Vehicle::findOrFail($lead->vehicle_id);
                $payload = json_decode($lead->payload ?? '{}', true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($payload)) {
                    throw new RuntimeException('Invalid historical lead payload.');
                }
                $history = $payload['inventory_history'] ?? [];
                if (! is_array($history)) {
                    throw new RuntimeException('Historical inventory payload conflict.');
                }
                $history[] = $vehicle->getAttributes();
                $payload['inventory_history'] = $history;
                $payload += ['vehicle_name' => $vehicle->name, 'vin' => $vehicle->vin, 'stock_number' => $vehicle->stock_number];
                DB::table('leads')->where('id', $lead->id)->update(['vehicle_id' => null, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
            }
        });
    }

    private function assertApproved(array $plan, string $fingerprint): void
    {
        if ($plan['errors'] !== []) {
            throw new RuntimeException('Preflight blocked: '.implode('; ', $plan['errors']));
        }
        if (! hash_equals($plan['plan_fingerprint'], $fingerprint)) {
            throw new RuntimeException('Import plan changed. Review and confirm a fresh dry-run fingerprint.');
        }
    }

    private function catalogue(): array
    {
        $result = [];
        foreach (['vehicles', 'vehicle_images', 'vehicle_makes', 'vehicle_models'] as $table) {
            $result[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $result;
    }

    private function digest(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function unchanged(array $plan): bool
    {
        $main = Vehicle::query()->value('main_image');
        if (! is_string($main) || ! preg_match('~^(vehicles/inventory-releases/[a-f0-9-]{36})/~', $main, $match)) {
            return false;
        }
        $disk = Storage::disk('public');
        if (! $disk->exists($match[1].'/state.json')) {
            return false;
        }
        $state = json_decode($disk->get($match[1].'/state.json'), true);
        if (($state['source_fingerprint'] ?? null) !== $plan['source_fingerprint'] || ($state['catalogue_fingerprint'] ?? null) !== $plan['catalogue_fingerprint']) {
            return false;
        }
        $this->verify($plan, $match[1]);

        return true;
    }

    private function assertStorage(): void
    {
        $disk = Storage::disk('public');
        $root = realpath($disk->path(''));
        if (config('filesystems.disks.public.driver') !== 'local' || $root === false || ! is_writable($root)
            || ! is_link(public_path('storage')) || realpath(public_path('storage')) !== $root) {
            throw new RuntimeException('A writable local public disk and matching public/storage symlink are required.');
        }
        $parent = $disk->path('vehicles/inventory-releases');
        while (! file_exists($parent) && ! is_link($parent)) {
            $parent = dirname($parent);
        }
        if (! str_starts_with((string) realpath($parent).'/', rtrim($root, '/').'/')) {
            throw new RuntimeException('Inventory media destination escapes the public disk.');
        }
    }

    private function assertSchema(): void
    {
        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $foreign) {
                if ($foreign['foreign_table'] !== 'vehicles') {
                    continue;
                }
                $name = $table['name'];
                $action = strtolower(str_replace('_', ' ', $foreign['on_delete']));
                if (($foreign['columns'] ?? []) !== ['vehicle_id'] || ($foreign['foreign_columns'] ?? []) !== ['id']
                    || ! (($name === 'leads' && $action === 'set null') || ($name === 'vehicle_images' && $action === 'cascade'))) {
                    throw new RuntimeException('Unaudited vehicle foreign key: '.$name.'. Replacement blocked.');
                }
            }
        }
        foreach (['vehicles', 'vehicle_images', 'vehicle_makes', 'vehicle_models', 'leads'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException('Missing inventory schema; run migrations first.');
            }
        }
    }

    private function verify(array $plan, string $release): void
    {
        if (Vehicle::count() !== $plan['incoming'] || DB::table('vehicle_images')->count() !== $plan['photos']) {
            throw new RuntimeException('Inventory count invariant failed.');
        }
        $disk = Storage::disk('public');
        foreach ($plan['plans'] as $expected) {
            $v = Vehicle::where('vin', $expected['data']['vin'])->with('images')->firstOrFail();
            foreach ($expected['data'] as $key => $value) {
                if ($v->getAttribute($key) !== $value) {
                    throw new RuntimeException('Imported attribute mismatch: '.$key);
                }
            }
            if ($v->published_at === null || $v->make->name !== $expected['make'] || $v->vehicleModel->name !== $expected['model']) {
                throw new RuntimeException('Publication or taxonomy invariant failed.');
            }
            $filenames = array_keys($expected['images']);
            foreach ($v->images as $index => $image) {
                $path = $release.'/'.strtolower($v->vin).'/large/'.$filenames[$index];
                if ($image->path !== $path || $image->sort_order !== $index || $image->is_main !== ($index === 0)
                    || ($index === 0 && $v->main_image !== $path)) {
                    throw new RuntimeException('Photo order/main image invariant failed.');
                }
                foreach ($expected['images'][$filenames[$index]] as $variant => $source) {
                    $relative = str_replace('/large/', '/'.$variant.'/', $path);
                    $file = $disk->path($relative);
                    if (! is_readable($file) || hash_file('sha256', $file) !== $source['hash']
                        || realpath(public_path('storage/'.$relative)) !== realpath($file)) {
                        throw new RuntimeException('Public image checksum/URL invariant failed.');
                    }
                }
            }
        }
    }

    private function pruneReleases(string $active): void
    {
        $disk = Storage::disk('public');
        $retained = [$active];
        // Protect releases referenced by retained recovery snapshots as well as live DB rows.
        foreach (File::glob(storage_path('app/private/inventory-backups/*/restore.json')) as $manifest) {
            $data = json_decode(File::get($manifest), true, 512, JSON_THROW_ON_ERROR);
            foreach (array_keys($data['files']) as $path) {
                if (preg_match('~^(vehicles/inventory-releases/[a-f0-9-]{36})/~', $path, $match)) {
                    $retained[] = $match[1];
                }
            }
        }
        foreach ($disk->directories('vehicles/inventory-releases') as $directory) {
            if (! in_array($directory, $retained, true)
                && preg_match('~/[a-f0-9-]{36}(?:\.staging)?$~', $directory)
                && ! DB::table('vehicle_images')->where('path', 'like', $directory.'/%')->exists()
                && ! DB::table('vehicles')->where('main_image', 'like', $directory.'/%')->exists()) {
                $disk->deleteDirectory($directory);
            }
        }
    }
}
