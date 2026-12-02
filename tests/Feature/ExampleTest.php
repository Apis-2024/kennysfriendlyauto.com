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
        foreach (['/inventory', '/warranty', '/guarantee', '/our-team', '/about', '/contact', '/privacy-policy', '/terms', '/sitemap.xml', '/robots.txt'] as $uri) {
            $this->get($uri)->assertOk();
        }
    }

    public function test_sitemap_and_robots_use_the_dealership_domain(): void
    {
        config()->set('site.domain', 'kennysfriendlyauto.com');

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('https://kennysfriendlyauto.com/inventory', false)
            ->assertDontSee('selectivewheelspa.com');

        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: https://kennysfriendlyauto.com/sitemap.xml');
    }

    public function test_retired_pages_permanently_redirect_to_contact(): void
    {
        foreach (['/service', '/delivery'] as $uri) {
            $this->get($uri)
                ->assertStatus(301)
                ->assertRedirect('/contact');
        }
    }

    public function test_legacy_warranty_redirects_to_its_policy(): void
    {
        $this->get('/warranty-return')->assertRedirect('/warranty');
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
                ->where('vehicle.description', '<p>This '.$vehicle->name.' is listed in the current inventory at Kenny&#039;s in Bolivar, NY.</p><p>Contact our sales team for current availability and vehicle details.</p>')
                ->where('vehicle.seo_title', $vehicle->name.' for Sale in Bolivar, NY')
                ->where('vehicle.seo_description', $vehicle->name." available from Kenny's in Bolivar, NY. View pricing, mileage, and available specifications.")
                ->where('site.phone_tel', '+15859282480')
                ->where('site.domain', 'kennysfriendlyauto.com')
            );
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
                ->where('vehicle.short_description', "Pre-owned 2021 Toyota Camry SE listed by Kenny's in Bolivar, NY.")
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

    public function test_only_published_vehicles_appear_on_home_and_inventory(): void
    {
        $make = VehicleMake::query()->create(['name' => 'Toyota', 'slug' => 'toyota', 'is_active' => true]);
        $model = VehicleModel::query()->create(['vehicle_make_id' => $make->id, 'name' => 'Camry', 'slug' => 'camry', 'is_active' => true]);
        $base = ['vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'year' => 2021];
        Vehicle::query()->create($base + ['name' => 'Published Camry', 'slug' => 'published-camry', 'status' => Vehicle::STATUS_AVAILABLE, 'is_active' => true]);
        Vehicle::query()->create($base + ['name' => 'Unpublished Camry', 'slug' => 'unpublished-camry', 'status' => Vehicle::STATUS_AVAILABLE, 'is_active' => false]);

        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->has('featuredVehicles', 1)
            ->where('featuredVehicles.0.slug', 'published-camry')
            ->has('makes', 1)
        );

        $this->get('/inventory')->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicles.total', 1)
            ->where('vehicles.data.0.slug', 'published-camry')
            ->has('filterOptions.makes', 1)
        );
    }
}
