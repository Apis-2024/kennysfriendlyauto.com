<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Vehicle;
use Database\Seeders\DemoCamryVehicleSeeder;
use Illuminate\Console\Command;

final class DemoVehicleCommand extends Command
{
    protected $signature = 'app:demo-vehicle {action=seed : Action to run: seed or clear}';

    protected $description = 'Seed or clear the local/testing illustrative 2022 Toyota Camry SE demo vehicle (MS-DEMO-001).';

    public function handle(): int
    {
        $action = strtolower(trim((string) $this->argument('action')));

        if ($action === 'clear') {
            $vehicle = Vehicle::query()
                ->where('stock_number', DemoCamryVehicleSeeder::STOCK_NUMBER)
                ->first();

            if ($vehicle === null) {
                $this->info('Demo vehicle MS-DEMO-001 is not present.');

                return self::SUCCESS;
            }

            $vehicle->images()->delete();
            $vehicle->delete();

            $this->info('Demo vehicle MS-DEMO-001 cleared without affecting any other records.');

            return self::SUCCESS;
        }

        if ($action !== 'seed') {
            $this->error("Unsupported action [{$action}]. Use 'seed' or 'clear'.");

            return self::FAILURE;
        }

        if (app()->environment('production')) {
            $this->error('Demo vehicle seeding is blocked in production.');

            return self::FAILURE;
        }

        $this->call('db:seed', [
            '--class' => DemoCamryVehicleSeeder::class,
            '--force' => true,
        ]);

        $this->info('Demo vehicle 2022 Toyota Camry SE (#MS-DEMO-001) is ready for local preview.');

        return self::SUCCESS;
    }
}
