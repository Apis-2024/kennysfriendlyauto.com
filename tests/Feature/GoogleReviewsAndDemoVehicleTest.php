<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\CatalogPreviewVehicleService;
use Database\Seeders\DemoCamryVehicleSeeder;
use Database\Seeders\KennyLocalPreviewSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class GoogleReviewsAndDemoVehicleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        Http::preventStrayRequests();
    }

    public function test_demo_camry_seeder_is_idempotent_and_renders_across_catalog_and_vdp(): void
    {
        Http::fake(['usebasin.com/*' => Http::response(['success' => true])]);
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/000000000000', 'services.meta.capi_enabled' => false]);

        $this->artisan('app:demo-vehicle', ['action' => 'seed'])->assertSuccessful();
        $this->artisan('app:demo-vehicle', ['action' => 'seed'])->assertSuccessful();

        $this->assertDatabaseCount('vehicles', 1);
        $vehicle = Vehicle::query()->sole();
        $this->assertSame('2022 Toyota Camry SE', $vehicle->name);
        $this->assertSame(DemoCamryVehicleSeeder::STOCK_NUMBER, $vehicle->stock_number);
        $this->assertSame(21900, (int) $vehicle->price);
        $this->assertSame(38500, (int) $vehicle->mileage);
        $this->assertNull($vehicle->vin);
        $this->assertSame(1, $vehicle->images()->count());

        // Home renders demo card + live Sedan category count
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('totalVehicles', 1)
            ->has('featuredVehicles', 1)
            ->where('featuredVehicles.0.stock_number', 'MS-DEMO-001')
            ->where('featuredVehicles.0.is_demo', true)
            ->where('vehicleCategories.0.type', 'sedan')
            ->where('vehicleCategories.0.count', 1)
        );

        // Inventory search with and without '#' plus body_type and transmission filters
        foreach (['#MS-DEMO-001', 'MS-DEMO-001', 'camry'] as $q) {
            $this->get('/inventory?'.http_build_query(['q' => $q]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('vehicles.total', 1)
                    ->where('vehicles.data.0.stock_number', 'MS-DEMO-001')
                );
        }

        $this->get('/inventory?body_type=sedan&transmission=automatic&drivetrain=fwd')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('vehicles.total', 1));

        // Vehicle Details page exposes single photo, specs, is_demo=true, no VIN
        $this->get('/inventory/'.DemoCamryVehicleSeeder::SLUG)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('vehicle.name', '2022 Toyota Camry SE')
                ->where('vehicle.stock_number', 'MS-DEMO-001')
                ->where('vehicle.is_demo', true)
                ->where('vehicle.exterior_color', 'Silver')
                ->where('vehicle.interior_color', 'Black')
                ->where('vehicle.engine', '2.5L 4-Cylinder')
                ->where('vehicle.transmission', '8-Speed Automatic')
                ->has('vehicle.images', 1)
                ->missing('vehicle.vin')
            );

        // Vehicle inquiry works on demo record in testing/local with mock UseBasin
        $this->post('/inventory/'.DemoCamryVehicleSeeder::SLUG.'/inquiry', [
            'submission_id' => (string) Str::uuid(),
            'first_name' => 'Demo Tester',
            'phone' => '+1 (308) 555-0199',
            'email' => 'demo@example.test',
            'preferred_contact_language' => 'English',
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Clear removes ONLY MS-DEMO-001 and leaves real records untouched
        $make = VehicleMake::query()->firstOrCreate(['slug' => 'ford'], ['name' => 'Ford', 'is_active' => true]);
        $model = VehicleModel::query()->firstOrCreate(['vehicle_make_id' => $make->id, 'slug' => 'f-150'], ['name' => 'F-150', 'is_active' => true]);
        Vehicle::query()->create([
            'vehicle_make_id' => $make->id,
            'vehicle_model_id' => $model->id,
            'name' => '2021 Ford F-150 Lariat',
            'slug' => '2021-ford-f-150-ms0101',
            'stock_number' => 'MS0101',
            'year' => 2021,
            'status' => Vehicle::STATUS_AVAILABLE,
            'is_active' => true,
        ]);

        $this->artisan('app:demo-vehicle', ['action' => 'clear'])->assertSuccessful();
        $this->assertDatabaseMissing('vehicles', ['stock_number' => 'MS-DEMO-001']);
        $this->assertDatabaseHas('vehicles', ['stock_number' => 'MS0101']);
    }

    public function test_demo_camry_seeder_refuses_to_run_in_production(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->expectException(RuntimeException::class);
            (new DemoCamryVehicleSeeder)->run();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_private_catalog_preview_is_token_protected_and_never_enters_public_inventory(): void
    {
        $token = str_repeat('preview-token-', 4);
        config([
            'inventory.preview.enabled' => true,
            'inventory.preview.token' => $token,
        ]);

        $this->artisan('app:catalog-preview', ['action' => 'install'])->assertSuccessful();

        $vehicle = Vehicle::query()->sole();
        $this->assertSame(CatalogPreviewVehicleService::STOCK_NUMBER, $vehicle->stock_number);
        $this->assertFalse($vehicle->is_active);
        $this->assertNull($vehicle->published_at);

        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('totalVehicles', 0)
            ->has('featuredVehicles', 0)
            ->where('catalogPreview', false)
        );
        $this->get('/inventory/'.CatalogPreviewVehicleService::SLUG)->assertNotFound();
        $this->get('/catalog-preview')->assertNotFound();
        $this->get('/catalog-preview/our-team')->assertNotFound();
        $this->get('/catalog-preview?preview_token=wrong-token')->assertNotFound();

        $this->get('/catalog-preview?'.http_build_query(['preview_token' => $token]))
            ->assertRedirect('/catalog-preview');

        $this->get('/catalog-preview')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('catalogPreview', true)
                ->where('totalVehicles', 1)
                ->where('featuredVehicles.0.stock_number', CatalogPreviewVehicleService::STOCK_NUMBER)
            );

        $this->get('/our-team')->assertOk()->assertInertia(fn ($page) => $page
            ->where('site.team', [])
        );
        $this->get('/catalog-preview/our-team')->assertOk()->assertInertia(fn ($page) => $page
            ->where('catalogPreview', true)
            ->has('teamPreview', 8)
            ->where('teamPreview.0.name', 'Jordan Hale')
        );

        $this->get('/catalog-preview/inventory?q=camry&body_type=sedan')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('catalogPreview', true)
                ->where('vehicles.total', 1)
                ->where('vehicles.data.0.stock_number', CatalogPreviewVehicleService::STOCK_NUMBER)
            );

        $this->get('/catalog-preview/inventory/'.CatalogPreviewVehicleService::SLUG)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('catalogPreview', true)
                ->where('vehicle.name', '2022 Toyota Camry SE')
                ->has('vehicle.images', 1)
                ->has('relatedVehicles', 0)
            );
    }

    public function test_kenny_preview_seeder_shows_three_photo_cards_only_in_private_catalog(): void
    {
        $token = str_repeat('kenny-preview-token-', 3);
        config(['inventory.preview.enabled' => true, 'inventory.preview.token' => $token]);

        $this->artisan('db:seed', ['--class' => KennyLocalPreviewSeeder::class])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => KennyLocalPreviewSeeder::class])->assertSuccessful();

        $this->assertDatabaseCount('vehicles', 3);
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('totalVehicles', 0)
            ->has('featuredVehicles', 0)
        );

        $this->get('/catalog-preview?preview_token='.$token)->assertRedirect('/catalog-preview');
        $this->get('/catalog-preview')->assertOk()->assertInertia(fn ($page) => $page
            ->where('totalVehicles', 3)
            ->has('featuredVehicles', 3)
            ->where('featuredVehicles.0.is_demo', true)
        );
        $this->get('/catalog-preview/inventory')->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicles.total', 3)
        );
        $this->get('/catalog-preview/inventory/ford-f-150-ms-demo-002')->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicle.name', 'Ford F-150')
            ->where('vehicle.is_demo', true)
            ->has('vehicle.images', 1)
        );
        $this->get('/inventory/ford-f-150-ms-demo-002')->assertNotFound();
    }

    public function test_local_loopback_home_uses_preview_when_no_public_inventory_exists(): void
    {
        config(['inventory.preview.enabled' => true]);
        $this->artisan('db:seed', ['--class' => KennyLocalPreviewSeeder::class])->assertSuccessful();

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'local';

        try {
            $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
                ->where('catalogPreview', true)
                ->where('totalVehicles', 3)
                ->has('featuredVehicles', 3)
                ->has('vehicleCategories', 3)
            );
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_google_reviews_returns_clean_fallback_without_api_key(): void
    {
        config([
            'services.google_places.enabled' => false,
            'services.google_places.api_key' => '',
            'services.google_places.place_id' => 'ChIJi58Zc8lRZYcRRYAt-SjbvPU',
        ]);

        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('googleReviews.status', 'fallback')
            ->where('googleReviews.rating', null)
            ->where('googleReviews.user_rating_count', null)
            ->has('googleReviews.reviews', 0)
            ->where('googleReviews.google_maps_url', config('site.maps_url'))
        );
    }

    public function test_google_reviews_renders_live_places_api_response_without_leaking_key(): void
    {
        $secretKey = 'AIzaSyTEST_NEVER_LEAK_THIS_KEY_999';
        config([
            'services.google_places.enabled' => true,
            'services.google_places.api_key' => $secretKey,
            'services.google_places.place_id' => 'ChIJi58Zc8lRZYcRRYAt-SjbvPU',
        ]);

        Http::fake([
            'places.googleapis.com/v1/places/*' => Http::response([
                'id' => 'ChIJi58Zc8lRZYcRRYAt-SjbvPU',
                'displayName' => ['text' => 'M S Auto Sales'],
                'rating' => 4.7,
                'userRatingCount' => 26,
                'googleMapsUri' => 'https://maps.google.com/?cid=123456',
                'reviews' => [
                    [
                        'rating' => 5,
                        'relativePublishTimeDescription' => '2 months ago',
                        'googleMapsUri' => 'https://www.google.com/maps/reviews/111',
                        'text' => ['text' => 'Friendly team and smooth purchase process in Scottsbluff.'],
                        'authorAttribution' => [
                            'displayName' => 'Jordan M.',
                            'uri' => 'https://www.google.com/maps/contrib/111',
                            'photoUri' => 'https://lh3.googleusercontent.com/test-avatar',
                        ],
                    ],
                    [
                        'rating' => 4,
                        'relativePublishTimeDescription' => '4 months ago',
                        'googleMapsUri' => 'https://www.google.com/maps/reviews/222',
                        'text' => ['text' => 'Helpful answers on vehicle details before I made the drive.'],
                        'authorAttribution' => [
                            'displayName' => 'Alex R.',
                            'uri' => 'https://www.google.com/maps/contrib/222',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->get('/');
        $response->assertOk()
            ->assertDontSee($secretKey)
            ->assertInertia(fn ($page) => $page
                ->where('googleReviews.status', 'live')
                ->where('googleReviews.rating', 4.7)
                ->where('googleReviews.user_rating_count', 26)
                ->where('googleReviews.attribution', 'Reviews from Google Maps')
                ->has('googleReviews.reviews', 2)
                ->where('googleReviews.reviews.0.author_name', 'Jordan M.')
                ->where('googleReviews.reviews.0.author_avatar_url', 'https://lh3.googleusercontent.com/test-avatar')
                ->where('googleReviews.reviews.0.rating', 5)
            );

        // Places API Policy: review text and ratings must not be cached or stored persistently.
        $this->assertNull(Cache::get('google_places_reviews:'.sha1('ChIJi58Zc8lRZYcRRYAt-SjbvPU')));
    }

    public function test_google_reviews_falls_back_gracefully_on_api_error(): void
    {
        config([
            'services.google_places.enabled' => true,
            'services.google_places.api_key' => 'AIzaSyERROR_TEST_KEY',
            'services.google_places.place_id' => 'ChIJi58Zc8lRZYcRRYAt-SjbvPU',
        ]);

        Http::fake([
            'places.googleapis.com/v1/places/*' => Http::response(['error' => ['message' => 'Quota exceeded']], 500),
        ]);

        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('googleReviews.status', 'fallback')
            ->has('googleReviews.reviews', 0)
        );
    }

    public function test_current_brand_and_customer_facing_assets_exist(): void
    {
        foreach ([
            'images/ms-auto/og-ms-auto-v5.webp',
            'images/ms-auto/demo-2022-toyota-camry-se.webp',
            'images/ms-auto/v7-home-hero.webp',
            'images/ms-auto/v7-about-dealership.webp',
        ] as $asset) {
            $path = public_path($asset);
            $this->assertFileExists($path, $asset);
            $this->assertSame(IMAGETYPE_WEBP, getimagesize($path)[2], $asset);
        }

        $logo = public_path('images/brand/ms-auto-logo-v6.png');
        $this->assertFileExists($logo);
        $this->assertSame(IMAGETYPE_PNG, getimagesize($logo)[2]);
    }
}
