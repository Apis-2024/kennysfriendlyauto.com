<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\LeadNotificationMail;
use App\Models\Lead;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Support\PrivacyConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AutoshopChecklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_language_is_required_saved_and_forwarded_for_contact_and_vehicle_inquiries(): void
    {
        Mail::fake();
        Http::preventStrayRequests();
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/000000000000', 'services.meta.capi_enabled' => false, 'lead.notification_email' => 'dealer@example.test']);
        Http::fake(['usebasin.com/*' => Http::response(['success' => true])]);
        $vehicle = $this->vehicle();
        $accepted = 0;
        foreach (['/contact', '/inventory/'.$vehicle->slug.'/inquiry'] as $path) {
            $data = ['submission_id' => (string) Str::uuid(), 'first_name' => 'Synthetic', 'email' => 'synthetic@example.test', 'phone' => '+1 (585) 555-0100'];
            foreach ([null, '', 'unsupported'] as $language) {
                $this->post($path, [...$data, 'preferred_contact_language' => $language])->assertSessionHasErrors('preferred_contact_language');
            }
            Http::assertSentCount($accepted);
            $this->post($path, [...$data, 'preferred_contact_language' => 'Español'])->assertSessionHasNoErrors()->assertSessionHas('success');
            $lead = Lead::latest('id')->firstOrFail();
            $this->assertSame('Español', $lead->payload['preferred_contact_language']);
            Http::assertSent(fn ($request) => $request['event_id'] === $data['submission_id'] && $request['preferred_contact_language'] === 'Español' && $request['phone'] === '5855550100');
            $accepted++;
        }
        $this->assertDatabaseCount('leads', 2);
        Mail::assertQueuedCount(2);
        Mail::assertQueued(LeadNotificationMail::class, fn ($mail) => $mail->data['preferred_contact_language'] === 'Español');
    }

    public function test_public_inventory_omits_vin_history_and_unverified_mileage_including_initial_seo(): void
    {
        $vehicle = $this->vehicle();
        $vehicle->update([
            'vin' => '1FTFW1RG0RFA12345', 'stock_number' => 'SW0099', 'mileage' => 12345,
            'description' => '<p>Leather seats.</p><p>VIN: 1FTFW1RG0RFA12345.</p><p>Carfax reports an accident.</p><p>Odometer: 12,345 miles.</p><p>Heated steering wheel.</p>',
            'short_description' => 'Accident-free with 12,345 miles.',
            'seo_title' => 'VIN 1FTFW1RG0RFA12345', 'seo_description' => 'Clean Carfax.',
            'features' => ['Leather seats', 'Accident-free', ['label' => 'VIN: 1FTFW1RG0RFA12345']],
        ]);
        $this->get('/inventory/'.$vehicle->slug)->assertOk()->assertInertia(fn ($page) => $page
            ->missing('vehicle.vin')->where('vehicle.mileage', null)->where('vehicle.stock_number', null)
            ->where('vehicle.short_description', null)->where('vehicle.features', ['Leather seats'])
            ->where('vehicle.seo_title', '2020 Ford Focus for Sale in Bolivar, NY'))
            ->assertDontSee('1FTFW1RG0RFA12345')->assertDontSee('Carfax')->assertDontSee('12,345')->assertSee('Leather seats');
        $this->get('/inventory?mileage_min=900000&sort=mileage_desc')->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicles.total', 1)->where('vehicles.data.0.mileage', null)
            ->where('filters.mileage_min', null)->where('filters.sort', 'newest')->where('filterOptions.mileageAvailable', false));
        $this->assertSame('1FTFW1RG0RFA12345', $vehicle->fresh()->vin);
        $this->assertSame(12345, $vehicle->fresh()->mileage);
        config(['inventory.dealer_data_verified' => true]);
        $vehicle->update(['stock_number' => '#KFS0099']);
        $this->get('/inventory/'.$vehicle->slug)->assertOk()->assertInertia(fn ($page) => $page
            ->where('vehicle.mileage', '12,345 mi')->where('vehicle.stock_number', 'KFS0099')->missing('vehicle.vin'));
    }

    public function test_hours_payment_policies_and_retired_navigation_match_the_checklist(): void
    {
        $this->get('/contact')->assertOk()->assertInertia(fn ($page) => $page
            ->where('site.financing_notice', 'Direct Purchase Only — Full Payment Required at Time of Sale.')
            ->where('site.business_hours', 'Mon–Fri 9:00 AM–5:00 PM; Sat–Sun Closed (local time)')
            ->where('site.opening_hours.0.opens', '09:00')->where('site.opening_hours.0.closes', '17:00'));
        $this->get('/trade-in')->assertStatus(301)->assertRedirect('/contact');
        $this->get('/finance')->assertGone();
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/trade-in')->assertDontSee('/finance')->assertSee('/warranty')->assertSee('/guarantee');
    }

    public function test_unverified_foreign_stock_uses_the_same_database_id_in_browser_and_capi(): void
    {
        Mail::fake();
        Http::preventStrayRequests();
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/000000000000', 'services.meta.capi_enabled' => true,
            'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'synthetic-token', 'services.meta.capi_test_event_code' => null]);
        Http::fake(['usebasin.com/*' => Http::response(['success' => true]), 'graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $vehicle = $this->vehicle();
        $vehicle->update(['stock_number' => 'SW0099']);
        $this->withCookie(PrivacyConsent::COOKIE, json_encode(['necessary' => true, 'analytics' => false, 'marketing' => true, 'policy_version' => PrivacyConsent::VERSION, 'updated_at' => now()->toIso8601String()]))
            ->post('/contact', ['submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'Español', 'first_name' => 'Synthetic',
                'email' => 'synthetic@example.test', 'phone' => '5855550100', 'vehicle_id' => $vehicle->id])->assertSessionHasNoErrors();
        $this->assertSame([(string) $vehicle->id], session('meta_event.custom_data.content_ids'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com')
            && $request['data'][0]['custom_data']['content_ids'] === [(string) $vehicle->id]
            && ! str_contains(json_encode($request->data()), 'preferred_contact_language'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'usebasin.com') && ! isset($request['stock_number']));
    }

    public function test_production_preflight_requires_real_inventory_review_and_both_meta_channels(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/000000000000', 'inventory.dealer_data_verified' => false, 'inventory.photos_reviewed' => false, 'services.meta.pixel_enabled' => false, 'services.meta.capi_enabled' => false]);
        $this->artisan('app:integrations:check')->expectsOutputToContain('INVENTORY_DEALER_DATA_VERIFIED')
            ->expectsOutputToContain('INVENTORY_PHOTOS_REVIEWED')->expectsOutputToContain('META_PIXEL_ENABLED')->assertFailed();
        config(['inventory.dealer_data_verified' => true, 'inventory.photos_reviewed' => true, 'services.meta.pixel_enabled' => true, 'services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'synthetic-token', 'services.meta.capi_test_event_code' => null]);
        $this->artisan('app:integrations:check')->assertSuccessful();
    }

    public function test_advertising_consent_response_headers_fit_the_preserved_fastcgi_buffer(): void
    {
        $attribution = array_fill_keys(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'], str_repeat('a', 255));
        $response = $this->postJson('/privacy/consent', ['analytics' => true, 'marketing' => true, 'attribution' => [...$attribution, 'fbclid' => str_repeat('b', 255)]])->assertOk();
        $bytes = strlen($response->headers->__toString());
        $this->assertGreaterThan(4096, $bytes);
        $this->assertLessThan(16 * 1024, $bytes);
        $this->assertNotEmpty($response->headers->getCookies());
    }

    private function vehicle(): Vehicle
    {
        $make = VehicleMake::create(['name' => 'Ford', 'slug' => 'ford']);
        $model = VehicleModel::create(['vehicle_make_id' => $make->id, 'name' => 'Focus', 'slug' => 'focus']);

        return Vehicle::create(['vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'name' => '2020 Ford Focus', 'slug' => 'checklist-focus', 'year' => 2020, 'price' => 15000, 'is_active' => true, 'status' => Vehicle::STATUS_AVAILABLE]);
    }
}
