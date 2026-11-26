<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class RebuildVehicleInventoryCommand extends Command
{
    protected $signature = 'inventory:rebuild {--source= : Directory containing one subdirectory per vehicle} {--dry-run : Validate and report without changes} {--force : Skip confirmation}';

    protected $description = 'Disabled legacy rebuild; use inventory:replace with a confirmed dry-run plan.';

    public function handle(): int
    {
        $this->error('Legacy destructive rebuild is disabled. Use inventory:replace --dry-run, then confirm the reviewed plan.');

        return self::FAILURE;
    }
}
