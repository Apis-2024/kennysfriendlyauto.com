<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('Demo DatabaseSeeder is forbidden in production. Use inventory:seed-production --force.');
        }

        User::query()->updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Admin',
                'password' => Hash::make('password'),
            ],
        );

        $this->call([
            VehicleMakeSeeder::class,
            VehicleModelSeeder::class,
            VehicleSeeder::class,
        ]);
    }
}
