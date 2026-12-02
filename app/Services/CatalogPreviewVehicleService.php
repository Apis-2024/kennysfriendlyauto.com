<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Models\VehicleMake;
use App\Models\VehicleModel;

final class CatalogPreviewVehicleService
{
    public const STOCK_NUMBER = 'MS-DEMO-001';

    public const SLUG = '2022-toyota-camry-se-ms-demo-001';

    public function install(bool $publiclyActive = false): Vehicle
    {
        $make = VehicleMake::query()->updateOrCreate(
            ['slug' => 'toyota'],
            ['name' => 'Toyota', 'description' => null, 'logo' => null, 'is_active' => true],
        );

        $model = VehicleModel::query()->updateOrCreate(
            ['vehicle_make_id' => $make->id, 'slug' => 'camry'],
            ['name' => 'Camry', 'description' => null, 'is_active' => true, 'sort_order' => 1],
        );

        $city = (string) config('site.city');
        $state = (string) config('site.state');
        $shortName = (string) config('site.short_name');

        $vehicle = Vehicle::query()->updateOrCreate(
            ['stock_number' => self::STOCK_NUMBER],
            [
                'vehicle_make_id' => $make->id,
                'vehicle_model_id' => $model->id,
                'name' => '2022 Toyota Camry SE',
                'slug' => self::SLUG,
                'vin' => null,
                'year' => 2022,
                'price' => 21900,
                'price_on_request' => false,
                'mileage' => 38500,
                'condition' => Vehicle::CONDITION_USED,
                'body_type' => 'sedan',
                'transmission' => '8-Speed Automatic',
                'drivetrain' => 'fwd',
                'engine' => '2.5L 4-Cylinder',
                'fuel_type' => 'Gasoline',
                'exterior_color' => 'Silver',
                'interior_color' => 'Black',
                'short_description' => "2022 Toyota Camry SE in Silver with Black interior, 2.5L 4-Cylinder engine, and 8-Speed Automatic transmission at {$shortName} in {$city}, {$state}.",
                'description' => "## Vehicle Overview\n\nThis 2022 Toyota Camry SE pairs a 2.5L 4-Cylinder engine with an 8-Speed Automatic transmission and Front-Wheel Drive in Silver over a Black interior.\n\n### Key Equipment & Trim Details\n\n- 2.5L 4-Cylinder engine with 8-Speed Automatic transmission\n- Front-Wheel Drive (FWD) midsize sedan\n- SE sport-tuned suspension and alloy wheels\n- Touchscreen infotainment display with Apple CarPlay and Android Auto\n- Dual-zone automatic climate control and backup camera\n\nCall {$shortName} in {$city}, {$state} to review the Buyers Guide and written purchase terms for an actual vehicle.",
                'features' => [
                    '2.5L 4-Cylinder Engine',
                    '8-Speed Automatic Transmission',
                    'Front-Wheel Drive (FWD)',
                    'SE Sport Trim Package',
                    'Backup Camera',
                    'Apple CarPlay & Android Auto',
                    'Dual-Zone Automatic Climate Control',
                    'Alloy Wheels',
                ],
                'main_image' => 'images/ms-auto/demo-2022-toyota-camry-se.webp',
                'status' => Vehicle::STATUS_AVAILABLE,
                'is_featured' => true,
                'is_active' => $publiclyActive,
                'published_at' => $publiclyActive ? now() : null,
                'seo_title' => "2022 Toyota Camry SE Catalog Preview | {$shortName}",
                'seo_description' => 'Private catalog QA preview for layout, search, filters, gallery, specifications, and inquiry presentation.',
            ],
        );

        $vehicle->images()->delete();

        VehicleImage::query()->create([
            'vehicle_id' => $vehicle->id,
            'path' => 'images/ms-auto/demo-2022-toyota-camry-se.webp',
            'alt' => '2022 Toyota Camry SE in Silver parked outdoors in natural daylight',
            'sort_order' => 1,
            'is_main' => true,
        ]);

        return $vehicle;
    }
}
