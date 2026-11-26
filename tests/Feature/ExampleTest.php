<?php

namespace Tests\Feature;

use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['site.name' => 'Selective Wheels', 'site.short_name' => 'Selective Wheels', 'site.city' => 'Windber', 'site.state' => 'PA']);
    }

    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_active_public_pages_are_available(): void
    {
        foreach (['/inventory', '/our-team', '/about', '/contact', '/privacy-policy', '/terms', '/sitemap.xml', '/robots.txt'] as $uri) {
            $this->get($uri)->assertOk();
        }
    }

    public function test_retired_pages_permanently_redirect_to_contact(): void
    {
        foreach (['/trade-in' => '/contact', '/service' => '/contact', '/delivery' => '/nationwide-delivery', '/warranty-return' => '/warranty'] as $uri => $target) {
            $this->get($uri)
                ->assertStatus(301)
                ->assertRedirect($target);
        }
    }

    public function test_vehicle_page_does_not_publish_previous_dealership_copy(): void
    {
        $make = VehicleMake::query()->create(['name' => 'Toyota', 'slug' => 'toyota']);
        $model = VehicleModel::query()->create([
            'vehicle_make_id' => $make->id,
            'name' => 'Camry',
            'slug' => 'camry',
        ]);
        $vehicle = Vehicle::query()->create([
            'vehicle_make_id' => $make->id,
            'vehicle_model_id' => $model->id,
            'name' => '2021 Toyota Camry SE',
            'slug' => '2021-toyota-camry-se',
            'year' => 2021,
            'description' => '<p>This vehicle is available from Marick Auto Sales in Meriden, CT.</p>',
            'seo_title' => 'Vehicle for Sale in Meriden, CT',
            'seo_description' => 'Available from Marick Auto Sales in Meriden, CT.',
            'status' => Vehicle::STATUS_AVAILABLE,
            'is_active' => true,
        ]);

        $this->get('/inventory/'.$vehicle->slug)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('vehicle.description', '<p>This '.$vehicle->name.' is listed in the current inventory at Selective Wheels in Windber, PA.</p><p>Contact our sales team for current availability and vehicle details.</p>')
                ->where('vehicle.seo_title', $vehicle->name.' for Sale in Windber, PA')
                ->where('vehicle.seo_description', $vehicle->name.' available from Selective Wheels in Windber, PA. View pricing, mileage, and available specifications.')
            );
    }

    public function test_previous_msm_branding_is_not_published_from_vehicle_records(): void
    {
        $make = VehicleMake::query()->create(['name' => 'Toyota', 'slug' => 'toyota']);
        $model = VehicleModel::query()->create(['vehicle_make_id' => $make->id, 'name' => 'Camry', 'slug' => 'camry']);
        $vehicle = Vehicle::query()->create([
            'vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'name' => '2021 Toyota Camry',
            'slug' => 'toyota-camry', 'year' => 2021, 'description' => '<p>Available at Msm Auto LLC in Binghamton, NY.</p>',
            'seo_title' => 'Msm Auto LLC', 'is_active' => true, 'status' => Vehicle::STATUS_AVAILABLE,
        ]);
        $this->get('/inventory/'.$vehicle->slug)->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicle.seo_title', '2021 Toyota Camry for Sale in Windber, PA')
            ->where('vehicle.description', '<p>This 2021 Toyota Camry is listed in the current inventory at Selective Wheels in Windber, PA.</p><p>Contact our sales team for current availability and vehicle details.</p>'));
    }

    public function test_old_seeded_inspection_claim_is_not_published(): void
    {
        $make = VehicleMake::query()->create(['name' => 'Toyota', 'slug' => 'toyota']);
        $model = VehicleModel::query()->create(['vehicle_make_id' => $make->id, 'name' => 'Camry', 'slug' => 'camry']);
        $vehicle = Vehicle::query()->create([
            'vehicle_make_id' => $make->id,
            'vehicle_model_id' => $model->id,
            'name' => '2021 Toyota Camry SE',
            'slug' => '2021-toyota-camry-se',
            'year' => 2021,
            'short_description' => 'Clean used 2021 Toyota Camry SE with verified inventory details and dealer inspection.',
            'status' => Vehicle::STATUS_AVAILABLE,
            'is_active' => true,
        ]);

        $this->get('/inventory/'.$vehicle->slug)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('vehicle.short_description', 'Pre-owned 2021 Toyota Camry SE listed by Selective Wheels in Windber, PA.')
            );
    }

    public function test_missing_vehicle_image_uses_existing_public_placeholder(): void
    {
        $placeholder = asset('images/placeholders/product-placeholder.jpg');
        $this->assertFileExists(public_path('images/placeholders/product-placeholder.jpg'));

        $vehicle = new Vehicle(['main_image' => null]);
        $this->assertSame($placeholder, $vehicle->main_image_url);

        $vehicle->main_image = 'vehicles/missing/large/photo.jpg';
        $this->assertSame($placeholder, $vehicle->main_image_url);
        $this->assertSame($placeholder, $vehicle->main_image_medium_url);

        $vehicle->main_image = 'images/vehicles/missing/photo.jpg';
        $this->assertSame($placeholder, $vehicle->main_image_url);

        $galleryImage = new VehicleImage(['path' => 'vehicles/missing/large/01.webp']);
        $this->assertSame($placeholder, $galleryImage->url);
    }
}
