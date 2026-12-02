<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Vehicle;
use App\Services\CatalogPreviewVehicleService;
use Illuminate\Console\Command;

final class CatalogPreviewCommand extends Command
{
    protected $signature = 'app:catalog-preview {action=install : Action to run: install or remove}';

    protected $description = 'Install or remove the inactive Toyota Camry record used by the private catalog preview.';

    public function handle(CatalogPreviewVehicleService $previewVehicle): int
    {
        $action = strtolower(trim((string) $this->argument('action')));

        if ($action === 'remove') {
            $vehicle = Vehicle::query()->where('stock_number', CatalogPreviewVehicleService::STOCK_NUMBER)->first();
            if ($vehicle !== null) {
                $vehicle->images()->delete();
                $vehicle->delete();
            }

            $this->info('Private catalog preview vehicle removed.');

            return self::SUCCESS;
        }

        if ($action !== 'install') {
            $this->error("Unsupported action [{$action}]. Use 'install' or 'remove'.");

            return self::FAILURE;
        }

        if (! (bool) config('inventory.preview.enabled') || strlen(trim((string) config('inventory.preview.token'))) < 32) {
            $this->error('Set CATALOG_PREVIEW_ENABLED=true and a CATALOG_PREVIEW_TOKEN of at least 32 characters first.');

            return self::FAILURE;
        }

        $vehicle = $previewVehicle->install(publiclyActive: false);
        $this->info("Private catalog preview installed as inactive vehicle #{$vehicle->stock_number}.");
        $this->line('Open /catalog-preview?preview_token=YOUR_TOKEN. The token is never printed by this command.');

        return self::SUCCESS;
    }
}
