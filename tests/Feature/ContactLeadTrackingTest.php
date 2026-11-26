<?php

declare(strict_types=1);

namespace Tests\Feature;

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

final class ContactLeadTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inventory.dealer_data_verified' => true]);
        Mail::fake();
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/576863b9473a']);
        Http::preventStrayRequests();
        Http::fake(['usebasin.com/*' => Http::response(['success' => true])]);
    }

    public function test_invalid_contact_does_not_create_a_lead_or_conversion(): void
    {
        $this->post('/contact', [
            'submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English',
            'first_name' => 'Sam',
            'email' => 'synthetic@example.test',
            'phone' => '6075550100',
            'email' => 'not-an-email',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_successful_contact_saves_a_lead_and_uses_same_event_id_for_capi(): void
    {
        Mail::fake();
        config([
            'services.meta.capi_enabled' => true,
            'services.meta.pixel_id' => '123456789',
            'services.meta.capi_access_token' => 'test-token',
        ]);
        $this->assertTrue(config('services.meta.capi_enabled'));
        Http::fake(['usebasin.com/*' => Http::response(['success' => true]), 'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Unavailable']], 500)]);

        $consentCookie = $this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => true])
            ->assertOk()->headers->getCookies();
        $consentCookie = collect($consentCookie)->first(fn ($cookie) => $cookie->getName() === PrivacyConsent::COOKIE);
        $this->assertNotNull($consentCookie);
        $this->assertSame(PrivacyConsent::COOKIE, $consentCookie->getName());

        $response = $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $consentCookie->getValue())->post('/contact', [
            'submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English',
            'first_name' => 'Sam',
            'last_name' => 'Shopper',
            'phone' => '+1 607-555-0100',
            'email' => 'sam@example.test',
            'source' => 'hero',
            'message' => 'Is this vehicle available?',
        ]);

        $response->assertRedirect('/');
        $response->assertSessionHas('meta_event', fn (array $event): bool => $event['event_name'] === 'Lead'
            && $event['lead_type'] === 'form'
            && $event['source'] === 'hero'
            && Str::isUuid($event['event_id']));
        $this->assertDatabaseHas('leads', ['type' => Lead::TYPE_CONTACT, 'source' => 'hero', 'first_name' => 'Sam']);
        Http::assertSentCount(4);
        Http::assertSent(fn ($request): bool => data_get($request->data(), 'data.0.event_name') === 'Lead'
            && data_get($request->data(), 'data.0.event_id') === session('meta_event.event_id'));
    }

    public function test_vehicle_context_is_saved_with_the_contact_lead(): void
    {
        Mail::fake();
        $make = VehicleMake::query()->create(['name' => 'Ford', 'slug' => 'ford']);
        $model = VehicleModel::query()->create(['vehicle_make_id' => $make->id, 'name' => 'F-150', 'slug' => 'f-150']);
        $vehicle = Vehicle::query()->create([
            'vehicle_make_id' => $make->id,
            'vehicle_model_id' => $model->id,
            'name' => '2023 Ford F-150',
            'slug' => '2023-ford-f-150',
            'stock_number' => 'M-123',
            'year' => 2023,
            'price' => 35000,
            'status' => Vehicle::STATUS_AVAILABLE,
            'is_active' => true,
        ]);

        $this->post('/contact', [
            'submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English',
            'first_name' => 'Sam',
            'email' => 'synthetic@example.test',
            'phone' => '6075550100',
            'source' => 'vehicle_detail',
            'vehicle_id' => $vehicle->id,
        ])->assertRedirect('/');

        $lead = Lead::query()->latest('id')->firstOrFail();
        $this->assertSame(Lead::TYPE_VEHICLE_INQUIRY, $lead->type);
        $this->assertSame($vehicle->id, $lead->vehicle_id);
        $this->assertSame('2023 Ford F-150', $lead->payload['vehicle_name']);
        $this->assertSame('M-123', $lead->payload['stock_number']);
    }

    public function test_phone_click_is_not_a_conversion_endpoint(): void
    {
        $this->postJson('/tracking/call', ['event_id' => (string) Str::uuid()])->assertNotFound();
        Http::assertNothingSent();
        $this->assertDatabaseCount('leads', 0);
    }
}
