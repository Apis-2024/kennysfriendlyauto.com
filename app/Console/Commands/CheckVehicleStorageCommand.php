<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\VehicleStorageService;
use Illuminate\Console\Command;
use RuntimeException;

final class CheckVehicleStorageCommand extends Command
{
    protected $signature = 'inventory:storage-check {--repair : Create a missing safe link and copy only missing referenced vehicle images}';

    protected $description = 'Verify the public storage link and every database main/gallery image without deleting or replacing uploads.';

    public function handle(VehicleStorageService $storage): int
    {
        try {
            $report = $storage->verify((bool) $this->option('repair'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info(sprintf('Vehicle storage OK: %d image references, %d copied, %d public images, %d empty paths using placeholders.', ...array_values($report)));

        return self::SUCCESS;
    }
}
