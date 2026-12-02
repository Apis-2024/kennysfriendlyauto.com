<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\LeadNotificationMail;
use App\Models\Lead;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DealerRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['usebasin.com/*' => Http::response(['success' => true])]);
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/000000000000', 'services.meta.capi_enabled' => false, 'lead.notification_email' => 'dealer@example.test']);
    }

    public function test_dealership_configuration_handles_empty_optional_values(): void
    {
        $this->assertSame('A friendly place to start your next drive.', config('site.tagline'));
        config(['site.email' => null, 'site.maps_embed_url' => null, 'site.business_hours' => '']);

        $this->get('/contact')->assertOk()->assertInertia(fn ($page) => $page
            ->where('site.name', "Kenny's Friendly Auto")
            ->where('site.domain', 'kennysfriendlyauto.com')
            ->where('site.phone_tel', '+15859282480')
            ->where('site.city', 'Bolivar')
            ->where('site.state', 'NY')
            ->where('site.email', null)
            ->where('site.maps_embed_url', null)
            ->where('site.business_hours', '')
        );
    }

    public function test_inventory_search_filters_sorting_and_pagination_remain_composable(): void
    {
        $first = $this->vehicle(['name' => '2021 Ford Explorer', 'slug' => 'explorer', 'price' => 22000, 'body_type' => 'suv', 'stock_number' => 'NE-100']);
        $second = $this->vehicle(['name' => '2022 Ford Explorer', 'slug' => 'explorer-2', 'price' => 26000, 'body_type' => 'suv']);
        $this->vehicle(['name' => '2020 Ford F-150', 'slug' => 'f-150', 'price' => 31000, 'body_type' => 'truck']);
        $this->vehicle(['name' => 'Sold Explorer', 'slug' => 'sold', 'price' => 15000, 'body_type' => 'suv', 'status' => Vehicle::STATUS_SOLD]);

        $this->get('/inventory?q=EXPLORER&make=ford&body_type=suv&price_max=30000&sort=price_desc')
            ->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicles.total', 2)
            ->where('vehicles.data.0.id', $second->id)
            ->where('vehicles.data.1.id', $first->id)
            ->where('filters.q', 'EXPLORER')
            );
        $this->get('/inventory?q=ne-100')->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicles.total', 1)->where('vehicles.data.0.id', $first->id)
        );
        foreach (['#NE-100', '#ne-100', '  #ne-100  ', 'NE-100'] as $stockQuery) {
            $this->get('/inventory?'.http_build_query(['q' => $stockQuery]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('vehicles.total', 1)
                    ->where('vehicles.data.0.id', $first->id));
        }

        for ($i = 0; $i < 13; $i++) {
            $this->vehicle(['slug' => 'extra-'.$i]);
        }
        $this->get('/inventory?make=ford&sort=year_desc&page=2')->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicles.current_page', 2)
            ->where('vehicles.total', 16)
            ->has('vehicles.data', 4)
            ->where('vehicles.prev_page_url', fn ($url) => str_contains($url, 'make=ford') && str_contains($url, 'sort=year_desc'))
        );
    }

    public function test_all_existing_numeric_and_detail_filters_work_together(): void
    {
        $vehicle = $this->vehicle(['slug' => 'matching', 'year' => 2022, 'price' => 25000, 'mileage' => 40000, 'body_type' => 'suv', 'transmission' => 'automatic', 'drivetrain' => 'awd', 'exterior_color' => 'Blue']);
        $this->vehicle(['slug' => 'outside-range', 'year' => 2010, 'price' => 5000, 'mileage' => 150000]);
        $query = http_build_query(['make' => 'ford', 'model' => 'explorer', 'year_from' => 2021, 'year_to' => 2023, 'price_min' => 20000, 'price_max' => 30000, 'mileage_min' => 10000, 'mileage_max' => 50000, 'body_type' => 'suv', 'transmission' => 'automatic', 'drivetrain' => 'awd', 'color' => 'Blue']);
        $this->get('/inventory?'.$query)->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicles.total', 1)->where('vehicles.data.0.id', $vehicle->id)
        );
    }

    public function test_vehicle_markdown_and_current_dealer_seo_survive_the_redesign(): void
    {
        $vehicle = $this->vehicle(['description' => "## Equipment\n\n- Heated seats\n- All-wheel drive\n\n<script>alert('bad')</script>", 'seo_description' => 'Available from Southern York Motors.', 'price_on_request' => true]);
        $this->get('/inventory/'.$vehicle->slug)->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicle.price', 'Price on request')
            ->where('vehicle.price_on_request', true)
            ->where('vehicle.raw_price', null)
            ->where('vehicle.description_html', fn ($html) => str_contains($html, 'Heated seats') && str_contains($html, '<h2>Equipment</h2>') && ! str_contains($html, '<script'))
            ->where('vehicle.seo_description', fn ($description) => str_contains($description, "Kenny's in Bolivar, NY") && ! str_contains($description, 'Southern York'))
        );
    }

    public function test_sold_and_inactive_vehicles_are_not_public(): void
    {
        foreach ([['status' => Vehicle::STATUS_SOLD], ['is_active' => false], ['status' => Vehicle::STATUS_DRAFT]] as $index => $attributes) {
            $vehicle = $this->vehicle(['slug' => 'hidden-'.$index] + $attributes);
            $this->get('/inventory/'.$vehicle->slug)->assertNotFound();
            $this->post('/inventory/'.$vehicle->slug.'/inquiry', ['first_name' => 'QA', 'phone' => '3085550100'])->assertNotFound();
        }
    }

    public function test_image_urls_use_the_public_disk_even_when_default_is_local(): void
    {
        Storage::fake('public');
        config(['filesystems.default' => 'local', 'app.url' => 'https://msautosales-ne.com']);
        Storage::disk('public')->put('vehicles/qa/large/01.webp', 'test-image');
        Storage::disk('public')->put('vehicles/qa/medium/01.webp', 'test-variant');
        $vehicle = new Vehicle(['main_image' => 'vehicles/qa/large/01.webp']);
        $this->assertSame(Storage::disk('public')->url('vehicles/qa/large/01.webp'), $vehicle->main_image_url);
        $this->assertSame(Storage::disk('public')->url('vehicles/qa/medium/01.webp'), $vehicle->main_image_medium_url);
        $this->assertSame($vehicle->main_image_url, (new VehicleImage(['path' => $vehicle->main_image]))->url);
        $vehicle->main_image = 'images/vehicles/nonexistent/large/01.webp';
        $this->assertSame(asset('images/placeholders/product-placeholder.jpg'), $vehicle->main_image_medium_url);
    }

    public function test_vehicle_form_persists_and_sends_notification(): void
    {
        $vehicle = $this->vehicle();
        $this->post('/inventory/'.$vehicle->slug.'/inquiry', [
            'submission_id' => (string) Str::uuid(), 'first_name' => 'QA Shopper', 'phone' => '+1 (308) 555-0100',
            'email' => 'qa@example.test', 'preferred_contact_language' => 'Español',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leads', ['vehicle_id' => $vehicle->id, 'type' => Lead::TYPE_VEHICLE_INQUIRY, 'phone' => '3085550100']);
        $this->assertSame('Español', Lead::sole()->payload['preferred_contact_language']);
        Mail::assertQueued(LeadNotificationMail::class, 1);
    }

    public function test_retired_forms_cannot_enter_the_pipeline(): void
    {
        foreach (['/finance', '/trade-in'] as $path) {
            $this->get($path)->assertGone();
            $this->post($path, ['first_name' => 'QA', 'phone' => '3085550100'])->assertGone();
        }
        $this->assertDatabaseCount('leads', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_empty_inventory_and_cookie_policy_are_available(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->has('featuredVehicles', 0)->has('vehicleCategories', 0));
        $this->get('/inventory?q=no-match')->assertOk()->assertInertia(fn ($page) => $page->where('vehicles.total', 0));
        $this->get('/cookie-policy')->assertOk();
        $this->get('/admin')->assertRedirect();
    }

    public function test_home_shows_at_most_six_available_vehicles_and_every_available_category(): void
    {
        foreach (['sedan', 'suv', 'truck', 'coupe', 'hatchback', 'van', 'wagon', 'convertible'] as $index => $type) {
            $this->vehicle(['slug' => 'available-'.$type, 'stock_number' => 'TEST-'.$index, 'body_type' => $type]);
        }
        $this->vehicle(['slug' => 'sold-preview', 'status' => Vehicle::STATUS_SOLD, 'body_type' => 'sedan']);
        $this->vehicle(['slug' => 'inactive-preview', 'is_active' => false, 'body_type' => 'suv']);

        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('totalVehicles', 8)
            ->has('featuredVehicles', 6)
            ->has('vehicleCategories', 8)
        );
    }

    public function test_public_vehicle_disclosures_are_filtered_without_losing_equipment(): void
    {
        $vin = '1FM5K8GC0NGA00001';
        $vehicle = $this->vehicle([
            'vin' => $vin,
            'description' => "## Equipment\n\n- Heated seats\n- Apple CarPlay\nVIN: ".$vin."\nCarfax accident free.",
            'short_description' => 'VIN: '.$vin,
            'features' => ['Heated seats', 'Carfax available', 'Accident free', $vin],
        ]);
        $this->get('/inventory/'.$vehicle->slug)->assertOk()->assertDontSee($vin)
            ->assertInertia(fn ($page) => $page->missing('vehicle.vin')
                ->where('vehicle.features', ['Heated seats'])
                ->where('vehicle.description_html', fn ($html) => str_contains($html, 'Heated seats') && ! str_contains($html, 'Carfax')));
    }

    public function test_kennys_brand_assets_and_home_copy_are_published(): void
    {
        $this->assertSame([], config('site.team'));
        $this->assertSame('/images/brand/kennys-friendly-auto-logo.svg', config('site.logo'));
        foreach (['images/brand/kennys-friendly-auto-logo.svg', 'images/brand/kennys-friendly-auto-logo-light.svg', 'images/brand/kennys-friendly-auto-mark.svg', 'images/kennys/open-road-1600.webp'] as $asset) {
            $this->assertFileExists(public_path($asset));
        }
        $homeVue = file_get_contents(resource_path('js/Pages/Home.vue'));
        $this->assertIsString($homeVue);
        $this->assertStringContainsString('Explore the inventory', $homeVue);
        $this->assertStringContainsString('featuredVehicles', $homeVue);
        $this->assertStringNotContainsString('MS Auto Sales', $homeVue);
        $this->assertStringNotContainsString('Scottsbluff', $homeVue);
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('site.name', "Kenny's Friendly Auto")
            ->where('site.city', 'Bolivar')
            ->where('site.logo', '/images/brand/kennys-friendly-auto-logo.svg'));
    }

    public function test_public_copy_has_no_deprecated_brand_finance_language_or_long_dashes(): void
    {
        $files = array_merge(
            glob(resource_path('js/Pages/*.vue')) ?: [],
            glob(resource_path('js/Pages/Inventory/*.vue')) ?: [],
            glob(resource_path('js/Components/*.vue')) ?: [],
            glob(resource_path('js/Layouts/*.vue')) ?: [],
            glob(resource_path('views/*.blade.php')) ?: [],
            [config_path('site.php'), public_path('site.webmanifest')],
        );

        foreach ($files as $file) {
            $copy = file_get_contents($file);
            $this->assertIsString($copy);
            $this->assertStringNotContainsString('M S Auto Sales LLC', $copy, $file);
            $this->assertStringNotContainsString('MS Auto Sales LLC', $copy, $file);
            $this->assertDoesNotMatchRegularExpression('/[—–]|&(?:m|n)dash;/u', $copy, $file);
            $this->assertDoesNotMatchRegularExpression('/\b(?:financing|loan|APR|monthly payment|pre-approval)\b/i', $copy, $file);
            $this->assertDoesNotMatchRegularExpression('/\b(?:Illustrative vehicle example|No published vehicles just yet|Inventory update in progress|External link to Google Maps)\b/i', $copy, $file);
        }
    }

    private function vehicle(array $attributes = []): Vehicle
    {
        $make = VehicleMake::query()->firstOrCreate(['slug' => 'ford'], ['name' => 'Ford', 'is_active' => true]);
        $model = VehicleModel::query()->firstOrCreate(['vehicle_make_id' => $make->id, 'slug' => 'explorer'], ['name' => 'Explorer', 'is_active' => true]);

        return Vehicle::query()->create(array_replace([
            'vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id,
            'name' => '2022 Ford Explorer', 'slug' => '2022-ford-explorer', 'year' => 2022,
            'status' => Vehicle::STATUS_AVAILABLE, 'is_active' => true,
        ], $attributes));
    }
}
