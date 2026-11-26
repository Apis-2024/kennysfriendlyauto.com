<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        // Explicit allowlist. Both seeders only create missing taxonomy rows.
        // Never include DatabaseSeeder, users, sample vehicles, or imported inventory.
        $this->call([VehicleMakeSeeder::class, VehicleModelSeeder::class]);
    }
}
