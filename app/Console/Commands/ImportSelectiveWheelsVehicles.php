<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SelectiveWheelsVehicleImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class ImportSelectiveWheelsVehicles extends Command
{
    protected $signature = 'inventory:import-selective
        {--source= : Prepared vehicle directory}
        {--csv= : CSV input for inventory prices, stock and identity}
        {--sync-csv-fields : Synchronize existing vehicles; Original Vin matching unless --match-by-name is supplied}
        {--match-by-name : With --sync-csv-fields, match full names and replace VIN from Original Vin}
        {--expect-plan= : Require this name-mode dry-run fingerprint before confirming writes}
        {--vehicle= : Import only this VIN}
        {--vin= : Legacy alias for --vehicle}
        {--dry-run : Validate without database or image writes}
        {--allow-production : Permit confirmed production PostgreSQL writes}
        {--yes : Noninteractive confirmation; requires --allow-production}
        {--report= : Save JSON report to a new file (never overwrite)}';

    protected $description = 'Import prepared drafts, or synchronize CSV prices/stock/publication with --csv --sync-csv-fields.';

    public function handle(SelectiveWheelsVehicleImporter $importer): int
    {
        try {
            $production = app()->environment('production');
            $dryRun = (bool) $this->option('dry-run');
            $syncCsvFields = (bool) $this->option('sync-csv-fields');
            $matchByName = (bool) $this->option('match-by-name');
            if ($matchByName && ! $syncCsvFields) {
                throw new RuntimeException('--match-by-name requires --sync-csv-fields.');
            }
            $expectedPlan = $this->option('expect-plan');
            if ($expectedPlan !== null && (! $matchByName || ! preg_match('/\A[a-f0-9]{64}\z/', $expectedPlan))) {
                throw new RuntimeException('--expect-plan requires --match-by-name and a valid SHA-256 plan fingerprint.');
            }
            $allowed = (bool) $this->option('allow-production');
            if ($this->option('yes') && ! $allowed) {
                throw new RuntimeException('--yes requires --allow-production.');
            }
            if ($production && ! $dryRun && ! $allowed) {
                throw new RuntimeException('Production writes require --allow-production. Use --dry-run for read-only validation.');
            }
            if ($this->option('vin') && $this->option('vehicle') && strtoupper($this->option('vin')) !== strtoupper($this->option('vehicle'))) {
                throw new RuntimeException('--vin and --vehicle conflict.');
            }
            $vin = $this->option('vehicle') ?: $this->option('vin');
            if ($vin !== null && ! preg_match('/\A[A-HJ-NPR-Z0-9]{17}\z/i', $vin)) {
                throw new RuntimeException('--vehicle must be a valid 17-character VIN.');
            }
            $reportPath = $this->option('report');
            if ($reportPath && ! ($syncCsvFields && $dryRun) && (file_exists($reportPath) || is_link($reportPath) || ! is_writable(dirname($reportPath)))) {
                throw new RuntimeException('Report requires a new file in an existing writable directory.');
            }
            $source = $this->option('source') ?: public_path('import-vehicles');
            $csv = $this->option('csv') ?? ($syncCsvFields ? base_path('database/imports/selective-vehicles.csv') : null);
            $report = $importer->run($source, true, $vin, csv: $csv, syncCsvFields: $syncCsvFields, matchByName: $matchByName);
            $this->displayReport($report);
            if ($expectedPlan !== null && ! hash_equals($expectedPlan, $report['plan_fingerprint'])) {
                throw new RuntimeException('Plan fingerprint changed since dry-run. No writes made; review a new dry-run.');
            }
            if ($dryRun || $report['errors'] !== []) {
                if (! ($syncCsvFields && $dryRun)) {
                    $this->saveReport($reportPath, $report);
                }

                return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
            }
            if ($production) {
                $expected = config('selective_import.production');
                $this->warn('Target verified: PostgreSQL '.$expected['database'].' / role '.$expected['username'].'. '.($csv === null ? 'New vehicles remain inactive drafts.' : 'CSV vehicles will be synchronized and published.'));
                if (! $this->option('yes') && (! $this->input->isInteractive() || ! $this->confirm('Import the validated vehicles into this production database?', false))) {
                    $this->warn('Cancelled. No database or image changes made.');
                    $this->saveReport($reportPath, $report);

                    return self::FAILURE;
                }
            } elseif ($csv !== null && (! $this->input->isInteractive() || ! $this->confirm('Apply this CSV synchronization and publish the listed vehicles?', false))) {
                $this->warn('Cancelled. No database or image changes made.');
                $this->saveReport($reportPath, $report);

                return self::FAILURE;
            }
            if ($csv !== null) {
                if ($reportPath === null) {
                    $directory = storage_path('app/private/selective-import-reports');
                    File::ensureDirectoryExists($directory);
                    $reportPath = $directory.'/'.Str::uuid().'.json';
                }
                // Persist exact previous values before any inventory write.
                $this->saveReport($reportPath.'.plan.json', $report);
                $this->line('Recovery plan: '.$reportPath.'.plan.json');
            }
            // Revalidate after confirmation; never trust a stale preflight plan.
            $report = $importer->run($source, false, $vin, $production && $allowed, $csv, $csv === null ? null : $report['changes'], $syncCsvFields, $matchByName);
            $this->displayReport($report);
            $this->saveReport($reportPath, $report);
            if ($csv !== null) {
                $this->line('Report: '.$reportPath);
            }

            return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function displayReport(array $report): void
    {
        if ($this->option('match-by-name')) {
            $this->displayNameSyncReport($report);

            return;
        }
        if ($this->option('sync-csv-fields')) {
            $this->displayVinSyncReport($report);

            return;
        }
        if ($this->option('csv') !== null) {
            $this->info('Selective Wheels CSV Inventory Sync');
            $this->line($report['dry_run'] ? 'DRY RUN — proposed changes only' : 'APPLIED RESULT');
            foreach (['CSV rows' => 'csv_rows', 'Matched vehicles' => 'matched', 'Created' => 'created', 'Updated' => 'updated',
                'Activated' => 'activated', 'Skipped' => 'skipped', 'Conflicts' => 'conflicts', 'Prices synchronized' => 'prices_synchronized',
                'Stock IDs assigned' => 'stock_ids_assigned', 'Images verified' => 'images_verified', 'Result' => 'result'] as $label => $key) {
                $this->line($label.': '.$report[$key]);
            }
            foreach ($report['changes'] as $change) {
                $this->line($change['action'].' '.$change['name'].' '.json_encode(['before' => $change['before'], 'after' => $change['after']], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            }
            if ($report['dry_run']) {
                $this->line('Planned: '.$report['planned_created'].' creates, '.$report['planned_updated'].' updates, '.$report['planned_activated'].' activations.');
                if ($report['errors'] !== []) {
                    $this->warn('Preflight conflicts block the entire selected batch; no writes will be made.');
                }
            }
        } else {
            $this->info('Selective Wheels Inventory Import');
            foreach (['Environment' => 'environment', 'Database' => 'database', 'Discovered' => 'discovered', 'Valid' => 'valid',
                'Created' => 'created', 'Skipped existing' => 'skipped_existing', 'Skipped invalid' => 'skipped_invalid',
                'Failed' => 'failed', 'Images copied' => 'images_copied', 'Images excluded' => 'images_excluded', 'Result' => 'result'] as $label => $key) {
                $this->line($label.': '.$report[$key]);
            }
        }
        foreach ($report['skipped_records'] as $skipped) {
            $this->line($skipped['directory'].' ('.$skipped['vin'].'): '.$skipped['reason']);
        }
        foreach ($report['warnings'] as $warning) {
            $this->warn($warning);
        }
        foreach ($report['errors'] as $error) {
            $this->error($error);
        }
    }

    private function displayVinSyncReport(array $report): void
    {
        $this->info('Selective Wheels CSV Existing VIN Sync');
        $this->line($report['dry_run'] ? 'DRY RUN — no database or filesystem writes' : 'APPLIED RESULT');
        foreach (['CSV rows' => 'csv_rows', 'Matched existing' => 'matched_existing', 'Updated' => 'updated',
            'Already up-to-date' => 'already_up_to_date', 'Activated' => 'activated', 'Not found' => 'not_found',
            'Conflicts' => 'conflicts', 'Failed' => 'failed', 'Result' => 'result'] as $label => $key) {
            $this->line($label.': '.$report[$key]);
        }
        foreach ($report['changes'] as $change) {
            $before = $change['before'];
            $after = $change['after'];
            $this->line('VIN: '.$change['vin']);
            $this->line('Current price: '.($before['price'] ?? '(none)').' → CSV final price: '.$after['price']);
            $this->line('Current stock: '.($before['stock_number'] ?? '(none)').' → CSV stock: '.$after['stock_number']);
            $this->line('Current status: '.($before === null ? '(unknown)' : $before['status'].' / '.($before['is_active'] ? 'active' : 'inactive'))
                .' → available / active / published');
            $this->line('Published at: '.($before['published_at'] ?? '(none)').' → '.($after['published_at'] ?? '(requires valid match)'));
            if ($before !== null && $before['price_on_request']) {
                $this->line('Price on request: true → false');
            }
            $this->line('Action: '.$change['action']);
            if ($change['reason'] !== null) {
                $this->warn($change['reason']);
            }
        }
        if ($report['dry_run']) {
            $this->line('Planned: '.$report['planned_updated'].' updates, '.$report['planned_activated'].' activations.');
        }
        foreach ($report['warnings'] as $warning) {
            $this->warn($warning);
        }
        foreach ($report['errors'] as $error) {
            $this->error($error);
        }
        if ($report['errors'] !== [] && $report['dry_run']) {
            $this->warn('Preflight conflicts or missing VINs block the selected batch; no writes will be made.');
        }
    }

    private function displayNameSyncReport(array $report): void
    {
        $this->info('Selective Wheels CSV Name Match Sync');
        $this->line($report['dry_run'] ? 'DRY RUN — no database or filesystem writes' : 'APPLIED RESULT');
        foreach (['CSV rows' => 'csv_rows', 'Database vehicles' => 'database_vehicles', 'Matched by name' => 'matched_by_name',
            'Ambiguous' => 'ambiguous', 'Not matched' => 'not_matched', 'VIN conflicts' => 'vin_conflicts',
            'Planned updates' => 'planned_updated', 'Updated' => 'updated', 'Already up-to-date' => 'already_up_to_date',
            'Activated' => 'activated', 'Conflicts' => 'conflicts', 'Failed' => 'failed', 'Result' => 'result'] as $label => $key) {
            $this->line($label.': '.$report[$key]);
        }
        $this->line('Matched by VIN: 0 (name mode)');
        $this->line('Unmatched CSV rows: '.count($report['unmatched_csv_rows']));
        $this->line('Plan fingerprint: '.$report['plan_fingerprint']);
        foreach ($report['changes'] as $change) {
            $before = $change['before'];
            $after = $change['after'];
            $this->line('Vehicle: '.$change['database_name'].' [ID '.$change['vehicle_id'].']');
            $this->line('Match:');
            $this->line('  Database: '.$change['database_name']);
            $this->line('  CSV: '.($change['csv_name'] ?? '(none)'));
            $this->line('  Basis: '.$change['match_reason']);
            foreach (['VIN' => 'vin', 'Price' => 'price', 'Stock' => 'stock_number', 'Published at' => 'published_at'] as $label => $key) {
                $this->line($label.':');
                $current = $key === 'price' && $before['price_on_request'] ? 'Price on request (stored: '.($before['price'] ?? 'none').')' : ($before[$key] ?? '(none)');
                $this->line('  Current: '.$current);
                $this->line('  New: '.($after === null ? '(unchanged)' : ($after[$key] ?? '(none)')));
            }
            $this->line('Status:');
            $this->line('  Current: '.$before['status'].' / '.($before['is_active'] ? 'active' : 'inactive'));
            $this->line('  New: '.($after === null ? '(unchanged)' : 'available / active'));
            $this->line('Action: '.$change['action']);
            if ($change['reason'] !== null) {
                $this->warn($change['reason']);
            }
            if (isset($change['candidates']) && $change['action'] === 'AMBIGUOUS') {
                $this->line('Candidates: '.json_encode($change['candidates'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            }
        }
        foreach ($report['unmatched_csv_rows'] as $row) {
            $this->line('Unmatched CSV: '.$row['name'].' (target VIN '.$row['vin'].')');
        }
        foreach ($report['warnings'] as $warning) {
            $this->warn($warning);
        }
        foreach ($report['errors'] as $error) {
            $this->error($error);
        }
        if ($report['errors'] !== [] && $report['dry_run']) {
            $this->warn('Blocking conflicts prevent all writes in the selected name batch.');
        }
    }

    private function saveReport(?string $path, array $report): void
    {
        if ($path === null) {
            return;
        }
        $stream = @fopen($path, 'xb');
        if ($stream === false) {
            throw new RuntimeException('Could not create report file; inspect the console result before retrying.');
        }
        try {
            $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
            if (fwrite($stream, $json) !== strlen($json)) {
                throw new RuntimeException('Could not write complete report; inspect the console result.');
            }
        } finally {
            fclose($stream);
        }
    }
}
