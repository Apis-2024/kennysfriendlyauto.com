<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Inventory\PreparedInventoryReader;
use App\Services\VehicleInventoryReplacementService;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

final class ReplaceVehicleInventory extends Command
{
    protected $signature = 'inventory:replace
        {--source= : Prepared record.json/TXT/WebP source (default public/import-vehicles)}
        {--dry-run : Read-only validation and plan}
        {--source-only : With --dry-run, validate input without connecting to a database}
        {--allow-production : Authorize production PostgreSQL replacement}
        {--confirm-plan= : Explicit noninteractive approval of the exact dry-run SHA-256 plan}
        {--repeat : Replace even if the source and live catalogue are unchanged}
        {--json : Emit a machine-readable JSON report only}
        {--report= : Write a JSON report to a new file}';

    protected $description = 'Validate, back up and atomically replace the complete prepared vehicle inventory.';

    public function handle(VehicleInventoryReplacementService $service, PreparedInventoryReader $reader): int
    {
        $report = ['result' => 'BLOCKED', 'errors' => []];
        $reportFile = null;
        try {
            if ($this->option('report')) {
                // Reserve before doing any work. An unwritable/existing report never follows a commit.
                $reportFile = @fopen($this->option('report'), 'x');
                if ($reportFile === false) {
                    throw new RuntimeException('Report must be a new file in an existing writable directory.');
                }
                chmod($this->option('report'), 0600);
            }
            if ($this->option('source-only') && ! $this->option('dry-run')) {
                throw new RuntimeException('--source-only requires --dry-run.');
            }
            $source = $this->option('source') ?: public_path('import-vehicles');
            $plan = $this->option('source-only') ? $reader->read($source) : $service->plan($source);
            $plan['result'] ??= $plan['errors'] === [] ? 'READY' : 'BLOCKED';
            $report = $service->report($plan);
            if (! $this->option('dry-run') && $report['errors'] === []) {
                if (app()->environment('production') && ! $this->option('allow-production')) {
                    throw new RuntimeException('Production replacement requires --allow-production.');
                }
                $approval = $this->option('confirm-plan');
                if ($approval === null) {
                    if ($this->option('json') || ! $this->input->isInteractive()) {
                        throw new RuntimeException('Explicit confirmation required: pass --confirm-plan=<reviewed dry-run fingerprint>.');
                    }
                    $this->display($report);
                    $this->warn('This operation will replace the current vehicle inventory.');
                    if ($this->ask('Type REPLACE SELECTIVE WHEELS to continue') !== 'REPLACE SELECTIVE WHEELS') {
                        throw new RuntimeException('Replacement cancelled. No inventory changed.');
                    }
                    $approval = $plan['plan_fingerprint'];
                }
                if (! preg_match('/\A[a-f0-9]{64}\z/', $approval)) {
                    throw new RuntimeException('Invalid --confirm-plan fingerprint.');
                }
                $report = $service->replace($source, $approval, (bool) $this->option('allow-production'), (bool) $this->option('repeat'));
            }
        } catch (Throwable $exception) {
            $report['result'] = 'BLOCKED';
            $report['errors'][] = $exception instanceof RuntimeException && ! $exception instanceof QueryException
                ? $exception->getMessage() : 'Inventory operation failed. Inspect private application logs and recovery snapshots.';
            report($exception);
        }
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (is_resource($reportFile)) {
            $written = fwrite($reportFile, $json."\n");
            fclose($reportFile);
            if ($written !== strlen($json) + 1) {
                $report['errors'][] = 'JSON report write failed; inventory outcome: '.$report['result'];
                $report['result'] = 'REPORT_ERROR';
                $json = json_encode($report, JSON_THROW_ON_ERROR);
            }
        }
        if ($this->option('json')) {
            $this->line($json);
        } else {
            $this->display($report);
        }

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }

    private function display(array $report): void
    {
        $this->info('Selective Wheels Inventory Replacement');
        foreach (['environment', 'database', 'existing_vehicles', 'incoming', 'valid', 'invalid', 'existing_images', 'photos', 'webp_files', 'plan_fingerprint', 'source_fingerprint', 'created', 'backup', 'result'] as $key) {
            if (isset($report[$key])) {
                $this->line(ucwords(str_replace('_', ' ', $key)).': '.$report[$key]);
            }
        }
        foreach ($report['warnings'] ?? [] as $warning) {
            $this->warn($warning);
        }
        foreach ($report['errors'] as $error) {
            $this->error($error);
        }
    }
}
