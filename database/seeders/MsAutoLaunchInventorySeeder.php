<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Database\Seeder;

final class MsAutoLaunchInventorySeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('MsAutoLaunchInventorySeeder contains synthetic fixture data and cannot run in production.');
        }

        $make = VehicleMake::query()->updateOrCreate(
            ['slug' => 'toyota'],
            ['name' => 'Toyota', 'description' => null, 'logo' => null, 'is_active' => true],
        );

        $model = VehicleModel::query()->updateOrCreate(
            ['vehicle_make_id' => $make->id, 'slug' => 'camry'],
            ['name' => 'Camry', 'description' => null, 'is_active' => true, 'sort_order' => 1],
        );

        $name = '2025 Toyota Camry';
        $slug = '2025-toyota-camry-ms0001';
        $shortName = (string) config('site.short_name');
        $city = (string) config('site.city');
        $state = (string) config('site.state');
        $stateName = (string) config('site.state_name');

        $vehicle = Vehicle::query()->updateOrCreate(
            ['stock_number' => 'MS0001'],
            [
                'vehicle_make_id' => $make->id,
                'vehicle_model_id' => $model->id,
                'name' => $name,
                'slug' => $slug,
                'vin' => null,
                'year' => 2025,
                'price' => null,
                'price_on_request' => true,
                'mileage' => null,
                'condition' => Vehicle::CONDITION_USED,
                'body_type' => 'sedan',
                'transmission' => 'automatic',
                'drivetrain' => null,
                'engine' => null,
                'fuel_type' => null,
                'exterior_color' => null,
                'interior_color' => null,
                'short_description' => "A 2025 Toyota Camry now featured in our {$city} inventory.",
                'description' => "<p>This 2025 Toyota Camry is listed in the current inventory at {$shortName} in {$city}, {$stateName}.</p><p>Contact our team to confirm availability, equipment, condition, price and all material vehicle details before visiting.</p>",
                'features' => null,
                'main_image' => null,
                'status' => Vehicle::STATUS_AVAILABLE,
                'is_featured' => true,
                'is_active' => true,
                'published_at' => now(),
                'seo_title' => "2025 Toyota Camry for Sale in {$city}, {$state}",
                'seo_description' => "View the 2025 Toyota Camry at {$shortName} in {$city}, {$stateName}. Contact our team for current availability, price and vehicle details.",
            ],
        );

        $vehicle->images()->delete();
    }
}
