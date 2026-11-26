<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SeedClientPreviewVehicleCommand extends Command
{
    protected $signature = 'inventory:seed-client-preview {--dry-run : Validate without writing any records}';

    protected $description = 'Add one presentation vehicle to an isolated local SQLite database; never production.';

    public function handle(): int
    {
        $database = (string) config('database.connections.sqlite.database');
        $temporaryDatabase = realpath($database);
        $temporaryRoot = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if (! app()->environment(['local', 'testing']) || config('database.default') !== 'sqlite'
            || (! (app()->runningUnitTests() && $database === ':memory:') && (! $temporaryDatabase || ! str_starts_with($temporaryDatabase, $temporaryRoot.'sw-acceptance-')))) {
            $this->error('Preview data requires local/testing and an isolated /tmp/sw-acceptance-* SQLite database. Production and working databases are refused.');

            return self::FAILURE;
        }

        // Existing repository imagery is used only in this private presentation database.
        // Ownership, image rights and live availability must be approved before any real import.
        $imageRoot = 'images/vehicles/2022-ford-f-250-super-duty-lariat-4x4/large/';
        $images = [$imageRoot.'001.webp', $imageRoot.'002.webp', $imageRoot.'003.webp'];
        foreach ($images as $image) {
            if (! is_file(public_path($image))) {
                $this->error('Required preview image is missing. No data was changed.');

                return self::FAILURE;
            }
        }
        if ($this->option('dry-run')) {
            $this->info('One preview listing and three existing images validated. No data changed.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($images): void {
            if (Vehicle::query()->where('stock_number', 'PREVIEW-001')->exists()) {
                $this->info('Preview listing already exists; no records changed.');

                return;
            }
            $make = VehicleMake::query()->firstOrCreate(['slug' => 'ford'], ['name' => 'Ford', 'is_active' => true]);
            $model = VehicleModel::query()->firstOrCreate(['vehicle_make_id' => $make->id, 'slug' => 'f-250'], ['name' => 'F-250', 'is_active' => true]);
            $vehicle = Vehicle::query()->create([
                'vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id,
                'name' => '2022 Ford F-250 Super Duty Lariat 4x4 — Preview',
                'slug' => 'client-preview-ford-f250', 'stock_number' => 'PREVIEW-001',
                'vin' => null, 'year' => 2022, 'price' => null, 'price_on_request' => true,
                'mileage' => 32000, 'condition' => Vehicle::CONDITION_USED,
                'body_type' => 'truck', 'transmission' => 'automatic', 'drivetrain' => '4wd',
                'engine' => '6.7L Turbodiesel V8', 'fuel_type' => 'diesel',
                'exterior_color' => 'Agate Black', 'interior_color' => 'Black Onyx',
                'short_description' => 'Private presentation listing. Not an offer for sale; availability and vehicle details are unverified.',
                'description' => "## Presentation vehicle\n\n**Not offered for sale.** This isolated preview uses an existing repository dataset to demonstrate the vehicle page.\n\n- Browse the gallery\n- Review specifications\n- Open the vehicle inquiry dialog\n\n| Detail | Preview value |\n| --- | --- |\n| Trim | Lariat |\n| Price | On request |\n\n[Ask our team](/contact) about actual available inventory.",
                'features' => ['Lariat trim (source dataset)', '10-speed automatic transmission (source dataset)'],
                'main_image' => $images[0], 'is_active' => true, 'is_featured' => true,
                'status' => Vehicle::STATUS_AVAILABLE, 'published_at' => now(),
            ]);
            foreach ($images as $index => $path) {
                $vehicle->images()->create(['path' => $path, 'alt' => 'Presentation vehicle photo '.($index + 1), 'sort_order' => $index, 'is_main' => $index === 0]);
            }
            $this->info('Created one private presentation listing. No existing inventory or files changed.');
        });

        return self::SUCCESS;
    }
}
