<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\VehicleStorageService;
use Database\Seeders\ProductionSeeder;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SeedProductionInventoryCommand extends Command
{
    use ConfirmableTrait;

    protected $signature = 'inventory:seed-production {--force : Run the audited additive seed allowlist in production}';

    protected $description = 'Add missing make/model taxonomy only; preserve users, leads, all inventory and uploaded files.';

    public function handle(VehicleStorageService $storage): int
    {
        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }
        try {
            $storage->verify(true);
            DB::transaction(function () use ($storage): void {
                $seeder = app(ProductionSeeder::class);
                $seeder->setContainer($this->laravel)->setCommand($this);
                $seeder->__invoke();
                $storage->verify();
            });
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info('Production seed complete: missing taxonomy added; existing records and files preserved. No users, leads, or vehicle listings created.');

        return self::SUCCESS;
    }
}
