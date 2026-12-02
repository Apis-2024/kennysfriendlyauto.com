<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\CatalogPreviewVehicleService;
use Illuminate\Database\Seeder;

final class KennyLocalPreviewSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Illustrative inventory may only be seeded locally or in tests.');
        }

        app(CatalogPreviewVehicleService::class)->install();

        foreach ([
            [
                'stock' => 'MS-DEMO-002',
                'name' => 'Ford F-150',
                'make' => 'Ford',
                'model' => 'F-150',
                'body_type' => 'truck',
                'image' => 'images/ms-auto/real-ford-f150.webp',
                'alt' => 'Red Ford F-150 pickup truck parked on grass',
            ],
            [
                'stock' => 'MS-DEMO-003',
                'name' => 'Subaru Outback',
                'make' => 'Subaru',
                'model' => 'Outback',
                'body_type' => 'suv',
                'image' => 'images/ms-auto/real-subaru-outback.webp',
                'alt' => 'Silver Subaru Outback parked beside an industrial building',
            ],
        ] as $data) {
            if (! is_file(public_path($data['image']))) {
                throw new \RuntimeException("Preview image is missing: {$data['image']}");
            }

            $make = VehicleMake::query()->updateOrCreate(
                ['slug' => strtolower($data['make'])],
                ['name' => $data['make'], 'description' => null, 'logo' => null, 'is_active' => true],
            );
            $model = VehicleModel::query()->updateOrCreate(
                ['vehicle_make_id' => $make->id, 'slug' => strtolower($data['model'])],
                ['name' => $data['model'], 'description' => null, 'is_active' => true, 'sort_order' => 1],
            );

            $vehicle = Vehicle::query()->updateOrCreate(
                ['stock_number' => $data['stock']],
                [
                    'vehicle_make_id' => $make->id,
                    'vehicle_model_id' => $model->id,
                    'name' => $data['name'],
                    'slug' => strtolower(str_replace(' ', '-', $data['name'])).'-'.strtolower($data['stock']),
                    'vin' => null,
                    'year' => null,
                    'price' => null,
                    'price_on_request' => true,
                    'mileage' => null,
                    'condition' => Vehicle::CONDITION_USED,
                    'body_type' => $data['body_type'],
                    'transmission' => null,
                    'drivetrain' => null,
                    'engine' => null,
                    'fuel_type' => null,
                    'exterior_color' => null,
                    'interior_color' => null,
                    'short_description' => 'Illustrative catalog preview. No vehicle is offered for sale.',
                    'description' => 'Illustrative catalog preview. No vehicle is offered for sale.',
                    'features' => [],
                    'main_image' => $data['image'],
                    'status' => Vehicle::STATUS_DRAFT,
                    'is_featured' => true,
                    'is_active' => false,
                    'published_at' => null,
                    'seo_title' => $data['name'].' Catalog Preview',
                    'seo_description' => 'Private catalog layout preview.',
                ],
            );

            $vehicle->images()->updateOrCreate(
                ['is_main' => true],
                ['path' => $data['image'], 'alt' => $data['alt'], 'sort_order' => 0],
            );
        }
    }
}
