<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\CatalogPreviewVehicleService;
use Illuminate\Database\Seeder;

final class DemoCamryVehicleSeeder extends Seeder
{
    public const STOCK_NUMBER = CatalogPreviewVehicleService::STOCK_NUMBER;

    public const SLUG = CatalogPreviewVehicleService::SLUG;

    public function run(?CatalogPreviewVehicleService $previewVehicle = null): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('DemoCamryVehicleSeeder contains illustrative preview data and cannot run in production.');
        }

        ($previewVehicle ?? app(CatalogPreviewVehicleService::class))->install(publiclyActive: true);
    }
}
