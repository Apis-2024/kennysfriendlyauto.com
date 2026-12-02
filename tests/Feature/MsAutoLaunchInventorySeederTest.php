<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Vehicle;
use Database\Seeders\MsAutoLaunchInventorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MsAutoLaunchInventorySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_test_only_camry_without_fabricated_photos(): void
    {
        $this->seed(MsAutoLaunchInventorySeeder::class);
        $this->seed(MsAutoLaunchInventorySeeder::class);

        $vehicle = Vehicle::query()
            ->where('stock_number', 'MS0001')
            ->with('images')
            ->firstOrFail();

        $this->assertSame('2025 Toyota Camry', $vehicle->name);
        $this->assertSame(Vehicle::STATUS_AVAILABLE, $vehicle->status);
        $this->assertTrue($vehicle->is_active);
        $this->assertTrue($vehicle->is_featured);
        $this->assertTrue($vehicle->price_on_request);
        $this->assertNull($vehicle->vin);
        $this->assertCount(0, $vehicle->images);
        $this->assertNull($vehicle->main_image);
        $this->assertFileExists(public_path('images/placeholders/product-placeholder.jpg'));
        $this->assertSame(1, Vehicle::query()->where('stock_number', 'MS0001')->count());
    }

    public function test_migration_unpublishes_launch_camry_without_touching_real_vehicles_and_seeders_refuse_production(): void
    {
        $this->seed(MsAutoLaunchInventorySeeder::class);
        $synthetic = Vehicle::query()->where('stock_number', 'MS0001')->firstOrFail();
        $this->assertTrue($synthetic->is_active);

        $realVehicle = Vehicle::query()->create([
            'vehicle_make_id' => $synthetic->vehicle_make_id,
            'vehicle_model_id' => $synthetic->vehicle_model_id,
            'name' => '2021 Toyota Camry SE',
            'slug' => '2021-toyota-camry-se-ms0002',
            'stock_number' => 'MS0002',
            'year' => 2021,
            'price' => 21900,
            'price_on_request' => false,
            'mileage' => 44200,
            'status' => Vehicle::STATUS_AVAILABLE,
            'is_active' => true,
            'is_featured' => true,
        ]);

        $migration = require database_path('migrations/2026_11_28_000001_unpublish_synthetic_launch_camry.php');
        $migration->up();

        $synthetic->refresh();
        $this->assertFalse($synthetic->is_active);
        $this->assertFalse($synthetic->is_featured);
        $this->assertSame(Vehicle::STATUS_DRAFT, $synthetic->status);

        $realVehicle->refresh();
        $this->assertTrue($realVehicle->is_active);
        $this->assertTrue($realVehicle->is_featured);
        $this->assertSame(Vehicle::STATUS_AVAILABLE, $realVehicle->status);

        $originalEnv = app()->environment();
        app()->detectEnvironment(static fn (): string => 'production');
        try {
            $this->expectException(\RuntimeException::class);
            app(MsAutoLaunchInventorySeeder::class)->run();
        } finally {
            app()->detectEnvironment(static fn (): string => (string) $originalEnv);
        }
    }
}
