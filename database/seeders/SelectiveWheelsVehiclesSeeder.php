<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

final class SelectiveWheelsVehiclesSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Production seeding is forbidden for this additive draft seeder. Use inventory:replace --allow-production with a confirmed dry-run plan, or ./deploy --seed.');
        }
        if ($this->command === null || $this->command->call('inventory:import-selective') !== 0) {
            throw new RuntimeException('Selective Wheels import failed; inspect the command report.');
        }
    }
}
