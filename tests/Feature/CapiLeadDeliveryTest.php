<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LeadSubmission;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Support\PrivacyConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CapiLeadDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inventory.dealer_data_verified' => true]);
        Mail::fake();
        $this->withCredentials()->withSession(['capi_test' => true]);
        $this->withCookie(config('session.cookie'), session()->getId());
        config([
            'services.usebasin.endpoint' => 'https://usebasin.com/f/000000000000',
            'services.meta.capi_enabled' => true,
            'services.meta.pixel_id' => '123456789',
            'services.meta.capi_access_token' => 'synthetic-token',
            'services.meta.capi_test_event_code' => null,
        ]);
        Http::preventStrayRequests();
    }

    public function test_vehicle_receipt_uses_saved_contacts_context_and_delivery_marker_without_resending(): void
    {
        $this->fakeGraph(Http::response(['events_received' => 1]));
        $this->consent(true);
        $this->withUnencryptedCookies(['_fbp' => 'fb.1.1793960000000.123', '_fbc' => 'fb.1.1793960000000.synthetic-click']);
        $make = VehicleMake::create(['name' => 'Ford', 'slug' => 'ford']);
        $model = VehicleModel::create(['vehicle_make_id' => $make->id, 'name' => 'Focus', 'slug' => 'focus']);
        $vehicle = Vehicle::create(['vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id,
            'name' => '2020 Ford Focus', 'slug' => '2020-ford-focus', 'stock_number' => 'KFS001',
            'year' => 2020, 'price' => 15000, 'is_active' => true, 'status' => Vehicle::STATUS_AVAILABLE]);
        $data = $this->data();
        $this->post('/contact', [...$data, 'vehicle_id' => $vehicle->id])->assertSessionHasNoErrors();
        $submission = LeadSubmission::sole();
        $receipt = session('meta_event.receipt_data');
        $this->assertSame([
            'email' => $submission->lead->email, 'phone' => $submission->lead->phone,
            'first_name' => $submission->lead->first_name, 'last_name' => $submission->lead->last_name,
            'external_id' => 'lead:'.$submission->lead->id,
            'fbp' => 'fb.1.1793960000000.123', 'fbc' => 'fb.1.1793960000000.synthetic-click',
            'content_id' => 'KFS001', 'currency' => 'USD', 'price' => 15000, 'test_event_code' => '',
        ], $receipt);
        $this->assertNotNull($submission->capi_sent_at);
        $this->assertArrayNotHasKey('receipt_data', $submission->meta_event);
        $this->assertArrayNotHasKey('capi_payload', $submission->toArray());
        $stored = DB::table('lead_submissions')->value('capi_payload');
        $this->assertNotSame(json_encode($submission->capi_payload), $stored);
        $this->assertStringNotContainsString('user_data', $stored);
        foreach (range(1, 2) as $_) {
            $this->postJson('/capi.php', ['event_name' => 'Lead', 'event_id' => $data['submission_id'], ...array_diff_key($receipt, ['external_id' => true])])
                ->assertOk()->assertJsonPath('events_received', 1)->assertHeader('Cache-Control', 'no-store, private');
        }
        Http::assertSentCount(2);
        $this->assertDatabaseCount('leads', 1);
    }

    public function test_failed_delivery_retries_the_original_snapshot_without_trusting_browser_fields(): void
    {
        $this->fakeGraph(Http::sequence()->push([], 500)->push([], 500)->push([], 500)->push(['events_received' => 1]));
        $this->consent(true);
        $data = $this->data();
        $this->withHeader('User-Agent', 'Original agent')->post('/contact', $data)->assertSessionHasNoErrors();
        $submission = LeadSubmission::sole();
        $snapshot = $submission->capi_payload;
        $this->assertNull($submission->capi_sent_at);
        $this->travel(30)->seconds();
        $this->withHeader('User-Agent', 'Different receipt agent')->postJson('/capi.php', [
            'event_name' => 'Lead', 'event_id' => $data['submission_id'],
            'email' => 'different@example.test', 'phone' => '9999999999', 'first_name' => 'Different',
            'fbp' => 'different', 'fbc' => 'different', 'price' => 999999, 'content_id' => 'different',
            'currency' => 'USD', 'test_event_code' => '',
        ])->assertOk()->assertJsonPath('events_received', 1);
        $graph = Http::recorded(fn ($request) => str_contains($request->url(), 'graph.facebook.com'));
        $this->assertCount(4, $graph);
        foreach ($graph as [$request]) {
            $this->assertSame($snapshot, $request->data());
        }
        $this->assertSame($snapshot, $submission->fresh()->capi_payload);
        $this->postJson('/capi.php', ['event_name' => 'Lead', 'event_id' => $data['submission_id']])->assertOk()->assertJsonPath('events_received', 1);
        Http::assertSentCount(5);
    }

    public function test_consent_at_event_and_current_consent_are_required_and_private_flash_is_removed_on_revoke(): void
    {
        $this->fakeGraph(Http::response([], 400));
        $data = $this->data();
        $this->post('/contact', $data)->assertSessionHasNoErrors();
        $this->assertNull(LeadSubmission::sole()->capi_payload);
        $this->consent(true);
        $this->postJson('/capi.php', ['event_name' => 'Lead', 'event_id' => $data['submission_id']])->assertOk()->assertJsonPath('delivered', false);
        Http::assertSentCount(1);

        $data = $this->data();
        $this->post('/contact', $data)->assertSessionHasNoErrors()->assertSessionHas('meta_event.receipt_data');
        $event = session('meta_event');
        $this->consent(false);
        $this->withSession(['meta_event' => $event])->get('/contact')->assertOk()->assertInertia(fn ($page) => $page->missing('flash.meta_event.receipt_data'));
        $this->postJson('/capi.php', ['event_name' => 'Lead', 'event_id' => $data['submission_id']])->assertOk()->assertJsonPath('delivered', false);
        Http::assertSentCount(3);
    }

    public function test_receipt_rejects_cross_origin_and_unapproved_matching_fields(): void
    {
        Http::fake();
        $event = ['event_name' => 'Lead', 'event_id' => (string) Str::uuid()];
        $this->withHeader('Origin', 'https://other.example')->postJson('/capi.php', $event)->assertForbidden();
        $this->flushHeaders();
        $this->withHeader('Sec-Fetch-Site', 'cross-site')->postJson('/capi.php', $event)->assertForbidden();
        $this->flushHeaders();
        foreach ([['zip' => '12345'], ['test_event_code' => 'TEST'], ['email' => ['bad']], ['currency' => 'EUR'], ['price' => -1]] as $extra) {
            $this->postJson('/capi.php', [...$event, ...$extra])->assertUnprocessable();
        }
        Http::assertNothingSent();
    }

    private function fakeGraph(mixed $response): void
    {
        Http::fake(['usebasin.com/*' => Http::response(['success' => true]), 'graph.facebook.com/*' => $response]);
    }

    private function consent(bool $marketing): void
    {
        $response = $this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => $marketing])->assertOk();
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === PrivacyConsent::COOKIE);
        $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $cookie->getValue());
    }

    private function data(): array
    {
        return ['submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English', 'first_name' => 'Synthetic', 'last_name' => 'Customer', 'email' => 'synthetic@example.test', 'phone' => '8145550100'];
    }
}
