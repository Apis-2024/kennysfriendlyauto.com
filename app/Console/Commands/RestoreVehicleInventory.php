<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\VehicleInventoryReplacementService;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

final class RestoreVehicleInventory extends Command
{
    protected $signature = 'inventory:restore
        {--backup= : Private inventory backup directory}
        {--dry-run : Validate snapshot and show recovery fingerprint}
        {--allow-production : Authorize production PostgreSQL recovery}
        {--confirm-plan= : Explicit approval of the exact recovery dry-run fingerprint}';

    protected $description = 'Restore a consistent inventory snapshot without rolling back independent customer data.';

    public function handle(VehicleInventoryReplacementService $service): int
    {
        try {
            $plan = $service->restorePlan((string) $this->option('backup'));
            if (! $this->option('dry-run')) {
                $fingerprint = $this->option('confirm-plan');
                if (! is_string($fingerprint) || ! preg_match('/\A[a-f0-9]{64}\z/', $fingerprint)) {
                    throw new RuntimeException('Recovery requires --confirm-plan=<reviewed recovery fingerprint>.');
                }
                $plan = $service->restore($plan['backup'], $fingerprint, (bool) $this->option('allow-production'));
            }
            unset($plan['snapshot']);
            $this->line(json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->line(json_encode(['result' => 'BLOCKED', 'errors' => [$exception instanceof RuntimeException && ! $exception instanceof QueryException
                ? $exception->getMessage() : 'Recovery failed; inspect private logs.']], JSON_THROW_ON_ERROR));
            report($exception);

            return self::FAILURE;
        }
    }
}
