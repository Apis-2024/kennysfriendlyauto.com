<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Support\ImportedVehicleDescription;
use App\Support\SelectiveVehicleCsv;
use App\Support\SelectiveVehicleNameMatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class SelectiveWheelsVehicleImporter
{
    public function assertDatabase(bool $production): void
    {
        $connection = DB::connection();
        $connection->getPdo();
        if (! $production) {
            if (! app()->environment(['local', 'testing']) || ! in_array($connection->getDriverName(), ['sqlite', 'pgsql'], true)) {
                throw new RuntimeException('Only local/testing SQLite or PostgreSQL is supported outside production.');
            }

            return;
        }
        if ($connection->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Expected production PostgreSQL database.');
        }
        $actual = $connection->selectOne('SELECT current_database() AS database, current_user AS username, host(inet_server_addr()) AS address, inet_server_port() AS port');
        $expected = config('selective_import.production');
        if (! in_array($connection->getConfig('host'), $expected['addresses'], true)
            || (int) $connection->getConfig('port') !== $expected['port']
            || $actual->database !== $expected['database'] || $actual->username !== $expected['username']
            || ! in_array($actual->address, $expected['addresses'], true) || (int) $actual->port !== $expected['port']) {
            throw new RuntimeException('Connected database does not match the expected production database identity.');
        }
    }

    public function run(string $source, bool $dryRun = true, ?string $onlyVin = null, bool $productionAuthorized = false, ?string $csv = null, ?array $approvedChanges = null, bool $syncCsvFields = false, bool $matchByName = false): array
    {
        if ($matchByName && ! $syncCsvFields) {
            throw new RuntimeException('--match-by-name requires --sync-csv-fields.');
        }
        $production = app()->environment('production');
        if ($production && ! $dryRun && ! $productionAuthorized) {
            throw new RuntimeException('Production import requires --allow-production and explicit confirmation through inventory:import-selective.');
        }
        $this->assertDatabase($production);
        if ($syncCsvFields) {
            return $this->syncExistingCsv($csv ?? base_path('database/imports/selective-vehicles.csv'), $dryRun, $onlyVin, $approvedChanges, $matchByName);
        }
        if (! is_dir($source) || ! is_readable($source)) {
            throw new RuntimeException('Source directory does not exist or is unreadable.');
        }
        $disk = Storage::disk('public');
        if (config('filesystems.disks.public.driver') !== 'local') {
            throw new RuntimeException('Prepared import requires the local public disk for atomic directory promotion.');
        }
        $target = $disk->path('vehicles/selective-import');
        while (! file_exists($target) && dirname($target) !== $target) {
            $target = dirname($target);
        }
        if (! is_dir($target) || ! is_writable($target) || ! is_executable($target)) {
            throw new RuntimeException('Image destination is not writable/searchable.');
        }
        $report = ['environment' => app()->environment(), 'database' => $production ? 'PostgreSQL' : DB::connection()->getDriverName(),
            'dry_run' => $dryRun, 'discovered' => 0, 'valid' => 0, 'created' => 0, 'skipped' => 0, 'skipped_existing' => 0,
            'skipped_invalid' => 0, 'filtered' => 0, 'failed' => 0, 'skipped_records' => [], 'photos' => 0, 'images_copied' => 0, 'images_excluded' => 0,
            'warnings' => [], 'errors' => [], 'result' => 'SUCCESS', 'csv_rows' => 0, 'matched' => 0, 'updated' => 0,
            'activated' => 0, 'conflicts' => 0, 'prices_synchronized' => 0, 'stock_ids_assigned' => 0,
            'images_verified' => 0, 'planned_created' => 0, 'planned_updated' => 0, 'planned_activated' => 0, 'changes' => []];
        $plans = [];
        $seen = [];
        $stocks = [];
        $matched = false;
        $directories = File::directories($source);
        sort($directories);
        if ($csv !== null) {
            $plans = $this->csvPlans($directories, SelectiveVehicleCsv::read($csv), $onlyVin, $report);
        }
        foreach ($csv === null ? $directories : [] as $directory) {
            $report['discovered']++;
            try {
                $record = $this->json($directory.'/record.json');
                $vin = strtoupper(trim((string) ($record['vin'] ?? '')));
                if ($onlyVin !== null && $vin !== strtoupper(trim($onlyVin))) {
                    $report['filtered']++;

                    continue;
                }
                $matched = true;
                if (! preg_match('/^[A-HJ-NPR-Z0-9]{17}$/D', $vin)) {
                    throw new RuntimeException('Invalid or missing VIN.');
                }
                if (isset($seen[$vin])) {
                    throw new RuntimeException('Duplicate source VIN: '.$vin);
                }
                $seen[$vin] = true;
                if ($this->exists($vin)) {
                    $report['skipped_existing']++;
                    $report['skipped']++;
                    $report['skipped_records'][] = ['vin' => $vin, 'directory' => basename($directory), 'reason' => 'VIN already exists; unchanged'];

                    continue;
                }
                $warnings = [];
                $data = $this->attributes($record, $warnings);
                $this->checkReferences($record);
                if (strlen(Str::slug($data['name']).'-'.strtolower($vin)) > 255) {
                    throw new RuntimeException('Generated vehicle slug exceeds schema capacity.');
                }
                $manifest = $this->json($directory.'/manifest.json');
                if (isset($manifest['vin']) && strtoupper(trim($manifest['vin'])) !== $vin) {
                    throw new RuntimeException('Manifest VIN conflict.');
                }
                $excluded = 0;
                $photos = $this->photos($directory, $record, $manifest, $warnings, $excluded, $production);
                $report['images_excluded'] += $excluded;
                foreach ($warnings as $warning) {
                    $report['warnings'][] = basename($directory).': '.$warning;
                }
                if ($photos === []) {
                    throw new RuntimeException('No complete publishable WebP photos.');
                }
                $stock = $data['stock_number'];
                if ($stock !== null && (isset($stocks[$stock]) || Vehicle::where('stock_number', $stock)->exists())) {
                    throw new RuntimeException('Stock number already belongs to another VIN.');
                }
                if ($stock !== null) {
                    $stocks[$stock] = true;
                }
                $report['valid']++;
                $report['photos'] += count($photos);
                $plans[] = compact('directory', 'vin', 'record', 'data', 'photos');
            } catch (Throwable $exception) {
                $report['skipped_invalid']++;
                $report['errors'][] = basename($directory).': '.$exception->getMessage();
            }
        }
        if ($csv === null && ($directories === [] || ($onlyVin !== null && ! $matched))) {
            $report['errors'][] = $onlyVin !== null ? 'Requested VIN was not found.' : 'No vehicle directories found.';
        }
        if ($csv !== null && $approvedChanges !== null) {
            $comparable = static function (array $changes): array {
                foreach ($changes as &$change) {
                    // A newly assigned publication timestamp may advance during confirmation.
                    unset($change['after']['published_at']);
                }

                return $changes;
            };
            if ($comparable($approvedChanges) !== $comparable($report['changes'])) {
                $report['errors'][] = 'CSV synchronization plan changed after confirmation; rerun dry-run.';
            } else {
                foreach ($plans as &$plan) {
                    $index = $plan['change_index'];
                    $plan['data']['published_at'] = $approvedChanges[$index]['after']['published_at'];
                    $report['changes'][$index]['after']['published_at'] = $plan['data']['published_at'];
                }
                unset($plan);
            }
        }
        // Production is fail-closed for the whole preflight, before any dictionary/file writes.
        if (! $dryRun && (($csv === null && ! $production) || $report['errors'] === [])) {
            foreach ($plans as $plan) {
                $root = 'vehicles/selective-import/'.strtolower($plan['vin']).'/'.Str::uuid();
                $staging = $root.'.staging';
                try {
                    $created = DB::transaction(function () use ($plan, $disk, $root, $staging): bool {
                        $this->lockVehicles();
                        if (isset($plan['csv'])) {
                            $existing = isset($plan['existing']) ? Vehicle::findOrFail($plan['existing']['id']) : null;
                            if ($existing !== null && $existing->getAttributes() !== $plan['existing']) {
                                throw new RuntimeException('Vehicle changed after preflight; rerun dry-run.');
                            }
                            $this->assertCsvIdentity($plan['csv'], $existing);
                            if ($existing !== null) {
                                $this->verifyExistingImages($existing);
                                $existing->fill($plan['data']);
                                if ($existing->isDirty()) {
                                    $existing->save();
                                }

                                return true;
                            }
                        } elseif ($this->exists($plan['vin'])) {
                            return false;
                        }
                        $record = $plan['record'];
                        $data = $plan['data'];
                        $make = $this->make($record['make']);
                        $model = VehicleModel::where('vehicle_make_id', $make->id)
                            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($record['model']))])->first()
                            ?? VehicleModel::firstOrCreate(['vehicle_make_id' => $make->id, 'slug' => Str::slug($record['model'])], ['name' => trim($record['model'])]);
                        $vehicle = Vehicle::create($data + ['vin' => $plan['vin'], 'vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id,
                            'slug' => Str::slug($data['name']).'-'.strtolower($plan['vin']), 'status' => Vehicle::STATUS_DRAFT,
                            'is_active' => false, 'is_featured' => false, 'published_at' => null, 'condition' => Vehicle::CONDITION_USED]);
                        foreach ($plan['photos'] as $index => $photo) {
                            $file = sprintf('%03d.webp', $index + 1);
                            foreach ($photo as $variant => $path) {
                                $stream = fopen($path, 'rb');
                                try {
                                    if ($stream === false || ! $disk->put("{$staging}/{$variant}/{$file}", $stream, 'public')) {
                                        throw new RuntimeException('Could not copy prepared image.');
                                    }
                                } finally {
                                    if (is_resource($stream)) {
                                        fclose($stream);
                                    }
                                }
                            }
                            $path = "{$root}/large/{$file}";
                            $vehicle->images()->create(['path' => $path, 'alt' => $vehicle->name, 'sort_order' => $index, 'is_main' => $index === 0]);
                            if ($index === 0) {
                                $vehicle->update(['main_image' => $path]);
                            }
                        }
                        if (! @rename($disk->path($staging), $disk->path($root))) {
                            throw new RuntimeException('Could not atomically promote prepared images.');
                        }

                        return true;
                    });
                    if ($created) {
                        $report[isset($plan['existing']) ? 'updated' : 'created'] += isset($plan['existing']) ? (int) ($plan['before'] !== $plan['after']) : 1;
                        if (! isset($plan['existing'])) {
                            $report['images_copied'] += count($plan['photos']) * 3;
                        }
                        if (isset($plan['csv'])) {
                            $report['activated'] += (int) $plan['activate'];
                            $report['prices_synchronized']++;
                            $report['stock_ids_assigned']++;
                            $report['changes'][$plan['change_index']]['applied'] = true;
                        }
                    } else {
                        $report['skipped']++;
                        $report['skipped_existing']++;
                        $report['skipped_records'][] = ['vin' => $plan['vin'], 'directory' => basename($plan['directory']), 'reason' => 'VIN appeared after preflight; unchanged'];
                    }
                } catch (Throwable $exception) {
                    // A failed COMMIT response can be ambiguous. Do not delete files
                    // unless the database confirms that no vehicle references them.
                    $cleanup = false;
                    try {
                        $cleanup = ! Vehicle::where('main_image', 'like', $root.'/%')->exists();
                    } catch (Throwable) {
                        $report['warnings'][] = 'Could not verify rollback for '.$root.'; preserve files for manual reconciliation.';
                    }
                    foreach ($cleanup ? [$staging, $root] : [] as $owned) {
                        try {
                            if ($disk->directoryExists($owned) && ! $disk->deleteDirectory($owned)) {
                                $report['warnings'][] = 'Cleanup failed for '.$owned;
                            }
                        } catch (Throwable) {
                            $report['warnings'][] = 'Cleanup failed for '.$owned.'; manual review required.';
                        }
                    }
                    $report['failed']++;
                    $report['errors'][] = basename($plan['directory']).' ('.$plan['vin'].'): '.$exception->getMessage();
                }
            }
        }
        $report['result'] = $report['errors'] === [] ? 'SUCCESS' : ($report['created'] + $report['updated'] > 0 ? 'PARTIAL' : 'FAILED');

        return $report;
    }

    private function lockVehicles(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            // Serialize normalized VIN/stock checks with other writers; no schema change.
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('LOCK TABLE vehicles IN SHARE ROW EXCLUSIVE MODE');
        }
    }

    private function syncExistingCsv(string $csv, bool $dryRun, ?string $onlyVin, ?array $approvedChanges, bool $matchByName = false): array
    {
        $rows = SelectiveVehicleCsv::read($csv, $matchByName);
        $report = ['dry_run' => $dryRun, 'csv_rows' => count($rows), 'matched_existing' => 0, 'updated' => 0,
            'already_up_to_date' => 0, 'activated' => 0, 'not_found' => 0, 'conflicts' => 0, 'failed' => 0,
            'planned_updated' => 0, 'planned_activated' => 0, 'changes' => [], 'warnings' => [], 'errors' => [], 'result' => 'FAILED'];
        if ($matchByName) {
            $report += ['database_vehicles' => 0, 'matched_by_name' => 0, 'matched_by_vin' => 0, 'ambiguous' => 0,
                'not_matched' => 0, 'vin_conflicts' => 0, 'unmatched_csv_rows' => [], 'csv_sha256' => hash_file('sha256', $csv)];
        }
        $vinCounts = array_count_values(array_column($rows, 'Original Vin'));
        $stockCounts = array_count_values(array_map(static fn ($row) => mb_strtoupper($row['stock']), $rows));
        $plans = [];
        $work = $matchByName ? $this->nameSyncWork($rows, $onlyVin, $report) : array_map(static fn ($row) => ['row' => $row], $rows);
        foreach ($work as $item) {
            $row = $item['row'];
            $vin = $row['Original Vin'];
            if ($onlyVin !== null && $vin !== strtoupper(trim($onlyVin))) {
                continue;
            }
            $index = count($report['changes']);
            $entry = ['vin' => $vin, 'name' => $row['Name'], 'vehicle_id' => null, 'action' => 'CONFLICT',
                'before' => null, 'after' => ['price' => $row['final price'], 'stock_number' => $row['stock'],
                    'is_active' => true, 'status' => Vehicle::STATUS_AVAILABLE], 'reason' => null, 'applied' => false];
            if ($matchByName) {
                $entry += ['database_name' => $item['vehicle']->name, 'csv_name' => $row['Name'],
                    'match_reason' => 'Unique exact normalized full title; year/make/model/trim and available comparison fields checked.',
                    'record_version' => $this->nameRecordVersion($item['vehicle']), 'source_digest' => $report['csv_sha256']];
                $entry['before'] = $this->csvFields($item['vehicle']);
                $entry['after'] = ['vin' => $vin] + $entry['after'];
                $entry['vehicle_id'] = $item['vehicle']->id;
            }
            try {
                if (! preg_match('/\A[A-HJ-NPR-Z0-9]{17}\z/', $vin) || $vinCounts[$vin] !== 1) {
                    if ($matchByName) {
                        $report['vin_conflicts']++;
                    }
                    throw new RuntimeException('Invalid or duplicate Original Vin in CSV.');
                }
                if ($row['Our VIN'] !== '' && strtoupper($row['Our VIN']) !== $vin) {
                    $report['warnings'][] = $vin.': Our VIN differs; ignored. Target VIN comes from Original Vin.';
                }
                $matches = $matchByName ? collect([$item['vehicle']]) : Vehicle::whereRaw('UPPER(TRIM(vin)) = ?', [$vin])->get();
                if ($matches->count() > 1) {
                    throw new RuntimeException('Ambiguous normalized VIN in database.');
                }
                if ($matches->isEmpty()) {
                    $entry['action'] = 'NOT FOUND';
                    $entry['reason'] = 'Original Vin not found; name and Our VIN are not fallback keys.';
                    $report['not_found']++;
                    $report['errors'][] = $vin.': '.$entry['reason'];
                } else {
                    $vehicle = $matches->sole();
                    $report['matched_existing']++;
                    $entry['vehicle_id'] = $vehicle->id;
                    $before = $this->csvFields($vehicle);
                    if (! $matchByName) {
                        unset($before['vin']);
                    }
                    $entry['before'] = $before;
                    if ($matchByName) {
                        SelectiveVehicleNameMatcher::assertConsistent($vehicle, $row);
                        $report['matched_by_name']++;
                        if ($this->targetVinConflict($vin, $vehicle->id)) {
                            $report['vin_conflicts']++;
                            throw new RuntimeException('Target VIN already belongs to another database vehicle.');
                        }
                    }
                    $after = ['price' => SelectiveVehicleCsv::price($row['final price']), 'price_on_request' => false,
                        'stock_number' => $row['stock'], 'status' => Vehicle::STATUS_AVAILABLE, 'is_active' => true,
                        'published_at' => $vehicle->published_at !== null && ($matchByName || $vehicle->published_at->lte(now()))
                            ? $vehicle->getRawOriginal('published_at') : now()->format('Y-m-d H:i:s')];
                    if ($matchByName) {
                        $after = ['vin' => $vin] + $after;
                    }
                    $entry['after'] = $after;
                    if ($stockCounts[mb_strtoupper($row['stock'])] !== 1) {
                        throw new RuntimeException('Duplicate stock number in CSV.');
                    }
                    $this->assertSyncableCsvFields($row, $vehicle);
                    $activate = ! $vehicle->is_active || $vehicle->status !== Vehicle::STATUS_AVAILABLE
                        || $vehicle->published_at === null || (! $matchByName && $vehicle->published_at->isFuture());
                    $entry['action'] = $before === $after ? 'UNCHANGED' : 'UPDATE';
                    $report['planned_updated'] += (int) ($before !== $after);
                    $report['already_up_to_date'] += (int) ($before === $after);
                    $report['planned_activated'] += (int) $activate;
                    $plans[] = ['index' => $index, 'row' => $row, 'snapshot' => $vehicle->getAttributes(), 'data' => $after, 'activate' => $activate,
                        'record_version' => $matchByName ? $entry['record_version'] : null];
                }
            } catch (Throwable $exception) {
                $entry['reason'] = $exception->getMessage();
                $report['conflicts']++;
                $report['errors'][] = $vin.': '.$exception->getMessage();
            }
            $report['changes'][] = $entry;
        }
        if ($report['changes'] === []) {
            $report['errors'][] = $matchByName ? 'No database name matches for the selected CSV rows.' : 'Requested Original Vin was not found in CSV.';
        }
        if ($matchByName) {
            if ($plans === [] && $report['errors'] === []) {
                $report['errors'][] = 'No confirmed name matches; no records can be synchronized.';
            }
            $report['plan_fingerprint'] = $this->namePlanFingerprint($report);
        }
        if ($approvedChanges !== null) {
            $comparable = static function (array $changes): array {
                foreach ($changes as &$change) {
                    unset($change['after']['published_at']);
                }

                return $changes;
            };
            if ($comparable($approvedChanges) !== $comparable($report['changes'])) {
                $report['errors'][] = 'VIN synchronization plan changed after confirmation; rerun dry-run.';
            } else {
                foreach ($plans as &$plan) {
                    $index = $plan['index'];
                    $plan['data']['published_at'] = $approvedChanges[$index]['after']['published_at'];
                    $report['changes'][$index]['after']['published_at'] = $plan['data']['published_at'];
                }
                unset($plan);
            }
        }
        // Preserve whole-batch preflight refusal, including missing VINs. No file writes in this mode.
        if ($report['errors'] !== []) {
            return $report;
        }
        if ($dryRun) {
            $report['result'] = 'DRY_RUN';

            return $report;
        }
        $report['already_up_to_date'] = 0;
        foreach ($plans as $plan) {
            $index = $plan['index'];
            try {
                $changed = DB::transaction(function () use ($plan, $matchByName): bool {
                    $this->lockVehicles();
                    $matches = $matchByName
                        ? Vehicle::with(['make', 'vehicleModel'])->whereKey($plan['snapshot']['id'])->get()
                        : Vehicle::whereRaw('UPPER(TRIM(vin)) = ?', [$plan['row']['Original Vin']])->get();
                    if ($matches->count() !== 1 || $matches->sole()->getAttributes() !== $plan['snapshot']) {
                        throw new RuntimeException('Vehicle changed after preflight; rerun dry-run.');
                    }
                    $vehicle = $matches->sole();
                    if ($matchByName) {
                        $sameName = Vehicle::get(['id', 'name'])->filter(fn ($candidate) => SelectiveVehicleNameMatcher::key($candidate->name) === SelectiveVehicleNameMatcher::key($plan['row']['Name']));
                        if ($sameName->count() !== 1 || $this->nameRecordVersion($vehicle) !== $plan['record_version']) {
                            throw new RuntimeException('Name match or identifying attributes changed after preflight.');
                        }
                        SelectiveVehicleNameMatcher::assertConsistent($vehicle, $plan['row']);
                        if ($this->targetVinConflict($plan['row']['Original Vin'], $vehicle->id)) {
                            throw new RuntimeException('Target VIN ownership changed after preflight.');
                        }
                    }
                    $this->assertSyncableCsvFields($plan['row'], $vehicle);
                    $vehicle->fill($plan['data']);
                    if (! $vehicle->isDirty()) {
                        return false;
                    }
                    if (! $vehicle->save()) {
                        throw new RuntimeException('Vehicle update was cancelled; CSV fields were not saved.');
                    }
                    $persisted = $vehicle->fresh();
                    $actual = $this->csvFields($persisted);
                    if (! $matchByName) {
                        unset($actual['vin']);
                    }
                    if ((! $matchByName && $persisted->vin !== $plan['snapshot']['vin']) || $actual !== $plan['data']) {
                        throw new RuntimeException('Saved values do not match the CSV plan; update rolled back.');
                    }
                    $protectedBefore = $plan['snapshot'];
                    $protectedAfter = $persisted->getAttributes();
                    foreach (array_merge(array_keys($plan['data']), ['updated_at']) as $field) {
                        unset($protectedBefore[$field], $protectedAfter[$field]);
                    }
                    if ($protectedBefore !== $protectedAfter) {
                        throw new RuntimeException('A protected vehicle field changed; update rolled back.');
                    }

                    return true;
                });
                $report[$changed ? 'updated' : 'already_up_to_date']++;
                $report['activated'] += (int) ($changed && $plan['activate']);
                $report['changes'][$index]['applied'] = true;
            } catch (Throwable $exception) {
                $report['failed']++;
                $report['changes'][$index]['action'] = 'CONFLICT';
                $report['changes'][$index]['reason'] = $exception->getMessage();
                $report['errors'][] = $plan['row']['Original Vin'].': '.$exception->getMessage();
            }
        }
        $report['result'] = $report['errors'] === [] ? 'SUCCESS' : ($report['updated'] + $report['already_up_to_date'] > 0 ? 'PARTIAL' : 'FAILED');
        if ($matchByName && $report['result'] === 'SUCCESS' && ($report['not_matched'] > 0 || $report['unmatched_csv_rows'] !== [])) {
            $report['result'] = 'PARTIAL';
        }

        return $report;
    }

    private function nameSyncWork(array $rows, ?string $onlyVin, array &$report): array
    {
        $vehicles = Vehicle::with(['make', 'vehicleModel'])->get();
        $report['database_vehicles'] = $vehicles->count();
        $byName = $vehicles->groupBy(fn ($vehicle) => SelectiveVehicleNameMatcher::key($vehicle->name));
        $csvByName = [];
        $selectedKeys = [];
        foreach ($rows as $index => $row) {
            $key = SelectiveVehicleNameMatcher::key($row['Name']);
            $csvByName[$key][] = $row + ['csv_row' => $index + 2];
            if ($onlyVin === null || $row['Original Vin'] === strtoupper(trim($onlyVin))) {
                $selectedKeys[$key] = true;
                if ($key === '' || ! $byName->has($key)) {
                    $report['unmatched_csv_rows'][] = ['name' => $row['Name'], 'vin' => $row['Original Vin'], 'csv_row' => $index + 2];
                }
            }
        }
        $work = [];
        foreach ($vehicles as $vehicle) {
            $key = SelectiveVehicleNameMatcher::key($vehicle->name);
            if ($onlyVin !== null && ! isset($selectedKeys[$key])) {
                continue;
            }
            $candidates = $key === '' ? [] : ($csvByName[$key] ?? []);
            if (count($candidates) === 1 && $byName->get($key)->count() === 1) {
                $row = $candidates[0];
                unset($row['csv_row']);
                $work[] = compact('row', 'vehicle');

                continue;
            }
            $ambiguous = $candidates !== [];
            $reason = $ambiguous ? 'Normalized title is not one-to-one between database and CSV; explicit reviewed mapping is required.' : 'No exact normalized CSV title; year and trim are never guessed.';
            $report[$ambiguous ? 'ambiguous' : 'not_matched']++;
            if ($ambiguous) {
                $report['conflicts']++;
                $report['errors'][] = $vehicle->name.': '.$reason;
            }
            $report['changes'][] = ['vin' => null, 'name' => $vehicle->name, 'vehicle_id' => $vehicle->id,
                'database_name' => $vehicle->name, 'csv_name' => null, 'action' => $ambiguous ? 'AMBIGUOUS' : 'NOT MATCHED',
                'before' => $this->csvFields($vehicle), 'after' => null, 'reason' => $reason, 'match_reason' => $reason,
                'candidates' => ['database' => $byName->get($key, collect())->map(fn ($candidate) => ['id' => $candidate->id, 'name' => $candidate->name])->all(),
                    'csv' => array_map(static fn ($row) => ['csv_row' => $row['csv_row'], 'name' => $row['Name'], 'vin' => $row['Original Vin'], 'stock' => $row['stock']], $candidates)],
                'record_version' => $this->nameRecordVersion($vehicle), 'source_digest' => $report['csv_sha256'], 'applied' => false];
        }

        return $work;
    }

    private function targetVinConflict(string $vin, int $vehicleId): bool
    {
        return Vehicle::whereRaw('UPPER(TRIM(vin)) = ?', [$vin])->where('id', '!=', $vehicleId)->exists();
    }

    private function nameRecordVersion(Vehicle $vehicle): string
    {
        return hash('sha256', json_encode([$vehicle->getAttributes(), $vehicle->make?->getAttributes(),
            $vehicle->vehicleModel?->getAttributes()], JSON_THROW_ON_ERROR));
    }

    private function namePlanFingerprint(array $report): string
    {
        $changes = $report['changes'];
        foreach ($changes as &$change) {
            unset($change['after']['published_at']);
        }

        return hash('sha256', json_encode([$report['csv_sha256'], $changes], JSON_THROW_ON_ERROR));
    }

    private function assertSyncableCsvFields(array $row, Vehicle $vehicle): void
    {
        if ($row['stock'] === '' || mb_strlen($row['stock']) > 255) {
            throw new RuntimeException('Missing or invalid stock number.');
        }
        if (! in_array($vehicle->status, [Vehicle::STATUS_DRAFT, Vehicle::STATUS_AVAILABLE], true)) {
            throw new RuntimeException('Sold, archived or other protected status; unchanged.');
        }
        if (Vehicle::whereRaw('UPPER(TRIM(stock_number)) = ?', [mb_strtoupper($row['stock'])])->where('id', '!=', $vehicle->id)->exists()) {
            throw new RuntimeException('Stock number already belongs to another vehicle.');
        }
    }

    private function nameKey(string $name): string
    {
        $words = preg_split('/[^\pL\pN]+/u', mb_strtolower(trim($name)), -1, PREG_SPLIT_NO_EMPTY);
        sort($words);

        return implode(' ', $words);
    }

    private function csvPlans(array $directories, array $rows, ?string $onlyVin, array &$report): array
    {
        $report['csv_rows'] = count($rows);
        $report['discovered'] = count($directories);
        $prepared = [];
        foreach ($directories as $directory) {
            try {
                $record = $this->json($directory.'/record.json');
                $name = $record['title'] ?? implode(' ', array_filter([$record['year'] ?? null, $record['make'] ?? null, $record['model'] ?? null, $record['trim'] ?? null]));
                $prepared[$this->nameKey($name)][] = compact('directory', 'record');
            } catch (Throwable $exception) {
                $report['warnings'][] = basename($directory).': '.$exception->getMessage();
            }
        }
        $vehicles = Vehicle::all()->groupBy(fn ($vehicle) => $this->nameKey($vehicle->name));
        $names = $vins = $stocks = [];
        foreach ($rows as &$row) {
            $row['vin'] = strtoupper(trim($row['Our VIN'] !== '' ? $row['Our VIN'] : $row['Original Vin']));
            $row['key'] = $this->nameKey($row['Name']);
            $names[$row['key']] = ($names[$row['key']] ?? 0) + 1;
            $vins[$row['vin']] = ($vins[$row['vin']] ?? 0) + 1;
            $stock = mb_strtoupper($row['stock']);
            $stocks[$stock] = ($stocks[$stock] ?? 0) + 1;
        }
        unset($row);
        $plans = [];
        $selected = 0;
        foreach ($rows as $row) {
            if ($onlyVin !== null && ! in_array(strtoupper(trim($onlyVin)), [$row['vin'], $row['Original Vin']], true)) {
                $report['filtered']++;

                continue;
            }
            $selected++;
            $vin = $row['vin'];
            $directory = $row['Name'];
            try {
                if ($row['Our VIN'] !== '' && strtoupper($row['Our VIN']) !== $row['Original Vin']) {
                    $report['warnings'][] = $row['Name'].': Original Vin '.$row['Original Vin'].' differs from Our VIN '.$vin.'; using Our VIN per dealer instruction.';
                }
                if ($row['key'] === '' || $names[$row['key']] !== 1 || $vins[$vin] !== 1 || $stocks[mb_strtoupper($row['stock'])] !== 1) {
                    throw new RuntimeException('Missing name or duplicate CSV name, VIN or stock number.');
                }
                $price = SelectiveVehicleCsv::price($row['final price']);
                $candidates = $vehicles->get($row['key'], collect());
                $sources = $prepared[$row['key']] ?? [];
                if ($candidates->count() > 1 || count($sources) > 1) {
                    throw new RuntimeException('Ambiguous vehicle name in database or prepared catalogue.');
                }
                $existing = $candidates->first();
                if ($existing === null && $sources === []) {
                    throw new RuntimeException('No matching vehicle name in database or prepared catalogue.');
                }
                $report['matched']++;
                $this->assertCsvIdentity($row, $existing);
                $before = $existing === null ? null : $this->csvFields($existing);
                $after = ['vin' => $vin, 'price' => $price, 'price_on_request' => false, 'stock_number' => $row['stock'],
                    'status' => Vehicle::STATUS_AVAILABLE, 'is_active' => true,
                    'published_at' => $existing?->published_at !== null && $existing->published_at->lte(now())
                        ? $existing->getRawOriginal('published_at') : now()->format('Y-m-d H:i:s')];
                $activate = $existing === null || ! $existing->is_active || $existing->status !== Vehicle::STATUS_AVAILABLE || $existing->published_at === null || $existing->published_at->isFuture();
                $warnings = [];
                $photos = [];
                $record = [];
                if ($existing !== null) {
                    $photoCount = $this->verifyExistingImages($existing);
                    $data = $after;
                } else {
                    ['directory' => $directory, 'record' => $record] = $sources[0];
                    // CSV identity/price/stock are authoritative; source VIN still validates its own manifest.
                    $record['stock'] = $row['stock'];
                    $data = $after + $this->attributes($record, $warnings, $price);
                    $this->checkReferences($record);
                    if (strlen(Str::slug($data['name']).'-'.strtolower($vin)) > 255) {
                        throw new RuntimeException('Generated vehicle slug exceeds schema capacity.');
                    }
                    $manifest = $this->json($directory.'/manifest.json');
                    if (isset($manifest['vin']) && strtoupper(trim($manifest['vin'])) !== strtoupper(trim((string) ($record['vin'] ?? '')))) {
                        throw new RuntimeException('Manifest VIN conflicts with its source record.');
                    }
                    $excluded = 0;
                    $photos = $this->photos($directory, $record, $manifest, $warnings, $excluded, true);
                    $report['images_excluded'] += $excluded;
                    $photoCount = count($photos);
                    if ($photoCount === 0) {
                        throw new RuntimeException('No complete publishable WebP photos.');
                    }
                }
                foreach ($warnings as $warning) {
                    $report['warnings'][] = $row['Name'].': '.$warning;
                }
                $report['valid']++;
                $report['photos'] += $photoCount;
                $report['images_verified'] += $photoCount;
                $changeIndex = count($report['changes']);
                $report['changes'][] = ['name' => $row['Name'], 'vehicle_id' => $existing?->id,
                    'action' => $existing === null ? 'create' : ($before === $after ? 'unchanged' : 'update'),
                    'before' => $before, 'after' => $after, 'applied' => false];
                $report['planned_created'] += (int) ($existing === null);
                $report['planned_updated'] += (int) ($existing !== null && $before !== $after);
                $report['planned_activated'] += (int) $activate;
                $plan = compact('directory', 'vin', 'record', 'data', 'photos', 'before', 'after', 'activate');
                $plan['csv'] = $row;
                $plan['change_index'] = $changeIndex;
                if ($existing !== null) {
                    $plan['existing'] = $existing->getAttributes();
                }
                $plans[] = $plan;
            } catch (Throwable $exception) {
                $report['conflicts']++;
                $report['skipped']++;
                $report['skipped_invalid']++;
                $report['skipped_records'][] = ['vin' => $vin, 'directory' => $row['Name'], 'reason' => $exception->getMessage()];
                $report['errors'][] = $row['Name'].': '.$exception->getMessage();
            }
        }
        if ($selected === 0) {
            $report['errors'][] = 'Requested VIN was not found in CSV.';
        }

        return $plans;
    }

    private function csvFields(Vehicle $vehicle): array
    {
        return ['vin' => $vehicle->vin, 'price' => $vehicle->price, 'price_on_request' => $vehicle->price_on_request,
            'stock_number' => $vehicle->stock_number, 'status' => $vehicle->status, 'is_active' => $vehicle->is_active,
            'published_at' => $vehicle->getRawOriginal('published_at')];
    }

    private function assertCsvIdentity(array $row, ?Vehicle $existing): void
    {
        if (! preg_match('/\A[A-HJ-NPR-Z0-9]{17}\z/', $row['vin'])) {
            throw new RuntimeException('Invalid selected CSV VIN.');
        }
        if ($row['stock'] === '' || mb_strlen($row['stock']) > 255) {
            throw new RuntimeException('Missing or invalid stock number.');
        }
        if ($existing !== null && ! in_array($existing->status, [Vehicle::STATUS_DRAFT, Vehicle::STATUS_AVAILABLE], true)) {
            throw new RuntimeException('Sold, archived or other protected status; unchanged.');
        }
        if (Vehicle::whereRaw('UPPER(TRIM(vin)) = ?', [$row['vin']])->when($existing !== null, fn ($query) => $query->where('id', '!=', $existing->id))->exists()) {
            throw new RuntimeException('Selected CSV VIN already belongs to another vehicle.');
        }
        if (Vehicle::whereRaw('UPPER(TRIM(stock_number)) = ?', [mb_strtoupper($row['stock'])])->when($existing !== null, fn ($query) => $query->where('id', '!=', $existing->id))->exists()) {
            throw new RuntimeException('Stock number already belongs to another vehicle.');
        }
        if ($existing !== null && $this->nameKey($existing->name) !== $row['key']) {
            throw new RuntimeException('Vehicle name changed after preflight.');
        }
        if (Vehicle::query()->when($existing !== null, fn ($query) => $query->where('id', '!=', $existing->id))
            ->get(['id', 'name'])->contains(fn ($vehicle) => $this->nameKey($vehicle->name) === $row['key'])) {
            throw new RuntimeException('Another database vehicle has the same name.');
        }
    }

    private function verifyExistingImages(Vehicle $vehicle): int
    {
        $images = $vehicle->images()->get();
        if ($images->isEmpty() || ! $images->contains('path', $vehicle->main_image)) {
            throw new RuntimeException('Main image or gallery is missing; existing images remain unchanged.');
        }
        foreach ($images->pluck('path')->unique() as $path) {
            foreach (['large', 'medium', 'thumb'] as $variant) {
                $relative = str_replace('/large/', '/'.$variant.'/', $path);
                $root = str_starts_with($relative, 'images/') ? public_path() : Storage::disk('public')->path('');
                $file = realpath($root.'/'.$relative);
                if ($file === false || ! str_starts_with($file, rtrim((string) realpath($root), '/').'/') || ! is_readable($file) || @getimagesize($file) === false) {
                    throw new RuntimeException('Existing gallery image missing or invalid: '.$relative);
                }
            }
        }

        return $images->count();
    }

    private function exists(string $vin): bool
    {
        return Vehicle::query()->whereRaw('UPPER(TRIM(vin)) = ?', [$vin])->exists();
    }

    private function checkReferences(array $record): void
    {
        $make = VehicleMake::where('slug', Str::slug($record['make']))->first();
        if ($make && mb_strtolower(trim($make->name)) !== mb_strtolower(trim($record['make']))) {
            throw new RuntimeException('Make slug conflicts with a different existing name.');
        }
        $make ??= VehicleMake::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($record['make']))])->first();
        if ($make) {
            $model = VehicleModel::where('vehicle_make_id', $make->id)->where('slug', Str::slug($record['model']))->first();
            if ($model && mb_strtolower(trim($model->name)) !== mb_strtolower(trim($record['model']))) {
                throw new RuntimeException('Model slug conflicts with a different existing name.');
            }
        }
    }

    private function json(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Missing/unreadable '.basename($path));
        }
        $value = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($value) || array_is_list($value)) {
            throw new RuntimeException('Expected JSON object: '.basename($path));
        }

        return $value;
    }

    private function make(string $name): VehicleMake
    {
        return VehicleMake::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->first()
            ?? VehicleMake::firstOrCreate(['slug' => Str::slug($name)], ['name' => trim($name)]);
    }

    private function number(mixed $value, bool $integer = false): int|float|null
    {
        if ($value === null || $value === '' || strtolower((string) $value) === 'unknown') {
            return null;
        }
        $value = str_replace([',', '$'], '', trim((string) $value));
        if (! is_numeric($value) || (float) $value < 0 || ($integer && floor((float) $value) !== (float) $value)) {
            throw new RuntimeException('Invalid numeric value.');
        }
        if ((float) $value > ($integer ? 2147483647 : 9999999999.99)) {
            throw new RuntimeException('Numeric value exceeds schema capacity.');
        }

        return $integer ? (int) $value : round((float) $value, 2);
    }

    private function attributes(array $r, array &$warnings, ?string $csvPrice = null): array
    {
        foreach (['make', 'model'] as $field) {
            if (! is_string($r[$field] ?? null) || trim($r[$field]) === '' || strlen($r[$field]) > 255 || Str::slug($r[$field]) === '') {
                throw new RuntimeException('Missing/invalid '.$field);
            }
        }
        $year = $this->number($r['year'] ?? null, true);
        if ($year === null || $year < 1900 || $year > (int) date('Y') + 1) {
            throw new RuntimeException('Invalid year.');
        }
        $features = [];
        $add = static function (string $group, mixed $value) use (&$features): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }
            $value = ImportedVehicleDescription::clean($value);
            if ($value !== '') {
                $label = $group.': '.$value;
                $features[$label] = ['label' => $label];
            }
        };
        foreach (['installed_equipment', 'factory_options'] as $key) {
            foreach (($r[$key] ?? []) as $group => $items) {
                foreach ((array) $items as $item) {
                    $add(is_string($group) ? $group : strtoupper(str_replace('_', ' ', $key)), $item);
                }
            }
        }
        foreach (['trim', 'transmission_details'] as $key) {
            $add(ucwords(str_replace('_', ' ', $key)), $r[$key] ?? null);
        }
        $normalized = [];
        $options = [
            'body_type' => ['sedan', 'suv', 'coupe', 'truck', 'hatchback', 'van', 'wagon', 'convertible'],
            'transmission' => ['automatic', 'manual', 'cvt'],
            'drivetrain' => ['awd', '4wd', 'fwd', 'rwd'],
            'fuel_type' => ['gasoline', 'diesel', 'hybrid', 'electric', 'plug_in_hybrid'],
        ];
        foreach ($options as $key => $values) {
            $raw = $r[$key] ?? ($key === 'body_type' ? ($r['body_style'] ?? null) : null);
            $value = strtolower(trim((string) $raw));
            $value = match ($value) {
                '4x4' => '4wd', 'petrol' => 'gasoline', 'plug-in hybrid' => 'plug_in_hybrid', default => $value
            };
            if ($key === 'transmission') {
                foreach (['cvt', 'automatic', 'manual'] as $type) {
                    if (str_contains($value, $type)) {
                        $value = $type;
                        break;
                    }
                }
            }
            if ($key === 'transmission' && is_string($raw) && strtolower($raw) !== $value) {
                $add('Transmission details', $raw);
            }
            $normalized[$key] = in_array($value, $values, true) ? $value : null;
            if ($raw !== null && $value !== '' && $value !== $normalized[$key]) {
                $add('Source '.str_replace('_', ' ', $key), (string) $raw);
                $warnings[] = "Review {$key}: {$raw}";
            }
        }
        $text = $r['description'] ?? '';
        foreach (['highlights', 'equipment', 'modifications', 'known_flaws', 'recent_service_history', 'ownership_history', 'other_items', 'seller_notes'] as $section) {
            if (is_string($r['sections'][$section] ?? null) && trim($r['sections'][$section]) !== '') {
                $text .= "\n\n".ucwords(str_replace('_', ' ', $section)).":\n".$r['sections'][$section];
            }
        }
        $price = $csvPrice ?? $this->number($r['price_usd'] ?? null);
        if (! $price) {
            $price = null;
            $warnings[] = 'No retail price_usd; price on request. Auction price ignored.';
        }
        $data = $normalized + ['year' => $year, 'name' => $r['title'] ?? implode(' ', array_filter([$year, $r['make'], $r['model'], $r['trim'] ?? null])),
            'stock_number' => $r['stock'] ?? null, 'price' => $price, 'price_on_request' => $price === null,
            'mileage' => $this->number($r['mileage_mi'] ?? null, true), 'features' => array_values($features),
            'description' => ImportedVehicleDescription::html((string) $text)];
        foreach (['engine', 'exterior_color', 'interior_color'] as $field) {
            $data[$field] = $r[$field] ?? null;
        }
        foreach (['name', 'stock_number', 'engine', 'exterior_color', 'interior_color'] as $field) {
            if ($data[$field] !== null && (! is_string($data[$field]) || mb_strlen($data[$field]) > 255)) {
                throw new RuntimeException('Invalid string: '.$field);
            }
        }

        return $data;
    }

    private function photos(string $directory, array $record, array $manifest, array &$warnings, int &$excludedCount, bool $strictImages = false): array
    {
        $excluded = [];
        foreach (array_merge_recursive($record['site_exclusions'] ?? [], $manifest['site_exclusions'] ?? []) as $items) {
            foreach ((array) $items as $item) {
                $excluded[(string) $item] = true;
            }
        }
        foreach (($record['photos'] ?? []) as $photo) {
            if (($photo['category'] ?? '') === 'mileage') {
                $excluded[$photo['file']] = true;
            }
        }
        $excludedCount = count(array_filter(array_keys($excluded), static fn ($source) => preg_match('/\.(jpe?g|png|webp)$/i', (string) $source)));
        $entries = $manifest['photos'] ?? [];
        if (isset($record['site_photos'])) {
            $ordered = [];
            foreach ($record['site_photos'] as $site) {
                $matches = array_values(array_filter($entries, static fn ($p) => ($p['site_photo'] ?? null) === ($site['file'] ?? null)));
                if ($matches === []) {
                    $matches = array_values(array_filter($entries, static fn ($p) => ($p['source'] ?? null) === ($site['source_photo'] ?? null)));
                }
                if ($matches === []) {
                    $warnings[] = 'Site photo absent from prepared manifest: '.($site['source_photo'] ?? 'unknown');

                    continue;
                }
                if (count($matches) !== 1 || ($matches[0]['source'] ?? null) !== ($site['source_photo'] ?? null)) {
                    throw new RuntimeException('Ambiguous manifest/site photo mapping.');
                }
                $ordered[] = $matches[0];
            }
            $entries = $ordered;
        }
        $photos = [];
        $seen = [];
        foreach ($entries as $photo) {
            $source = $photo['source'] ?? null;
            if (! is_string($source)) {
                throw new RuntimeException('Missing original photo identity.');
            }
            if (isset($excluded[$source])) {
                continue;
            }
            if (isset($seen[$source])) {
                continue;
            }
            $seen[$source] = true;
            if (! preg_match('/\.(jpe?g|png|webp)$/i', $source)) {
                continue;
            }
            $paths = [];
            foreach (['thumb', 'medium', 'large'] as $variant) {
                $relative = $photo['variants'][$variant] ?? '';
                if (! preg_match('#^'.$variant.'/[^/\\\\]+\.webp$#D', $relative)) {
                    throw new RuntimeException('Unsafe or unsupported image path.');
                }
                $path = realpath($directory.'/'.$relative);
                if ($path === false || ! str_starts_with($path, realpath($directory).DIRECTORY_SEPARATOR) || ! is_readable($path) || @exif_imagetype($path) !== IMAGETYPE_WEBP) {
                    if ($strictImages) {
                        throw new RuntimeException('Missing/invalid image variant: '.$relative);
                    }
                    $warnings[] = 'Missing/invalid image variant: '.$relative;

                    continue 2;
                }
                $paths[$variant] = $path;
            }
            $photos[] = $paths;
        }

        return $photos;
    }
}
