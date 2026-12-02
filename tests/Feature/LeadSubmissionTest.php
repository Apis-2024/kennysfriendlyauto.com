<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadSubmission;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Support\ContactLeadSource;
use App\Support\PrivacyConsent;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LeadSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://usebasin.com/f/000000000000';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withCredentials();
        $this->withSession(['test_session' => true]);
        $this->withCookie(config('session.cookie'), session()->getId());
        Http::preventStrayRequests();
        config(['services.usebasin.endpoint' => self::ENDPOINT, 'services.meta.capi_enabled' => false]);
        Http::fake([self::ENDPOINT => Http::response(['success' => true])]);
    }

    public function test_every_form_type_uses_server_basin_and_preserves_local_lead(): void
    {
        $vehicle = $this->vehicle();
        foreach ([
            ['/contact', [], 'contact'],
            ['/contact', ['subject' => 'Delivery question'], 'delivery'],
            ['/contact', ['subject' => 'Warranty question', 'vehicle_interest' => 'Ford Focus', 'vehicle_reference' => 'SW001'], 'warranty_inquiry'],
            ['/contact', ['vehicle_id' => $vehicle->id], 'vehicle_inquiry'],
            ['/inventory/'.$vehicle->slug.'/inquiry', [], 'vehicle_inquiry'],
            ['/contact', ['subject' => 'Return policy question'], 'return_inquiry'],
            ['/contact', ['subject' => 'Guarantee question', 'vehicle_reference' => 'SW002'], 'return_inquiry'],
        ] as [$path, $extra, $type]) {
            $data = [...$this->data(), ...$extra];
            $this->from('/contact')->post($path, $data)->assertRedirect('/contact')->assertSessionHasNoErrors()->assertSessionHas('success');
            Http::assertSent(fn ($r) => $r->url() === self::ENDPOINT && $r['form_type'] === $type && $r['event_id'] === $data['submission_id'] && ! isset($r['_token'], $r['website']));
            $this->assertSame($data['submission_id'], session('meta_event.event_id'));
        }
        Http::assertSentCount(7);
        $this->assertDatabaseCount('leads', 7);
        $this->assertDatabaseCount('lead_submissions', 7);
        $this->assertSame(7, LeadSubmission::query()->where('status', 'accepted')->count());
    }

    public function test_duplicate_submission_uses_one_lead_provider_call_notification_and_event_id(): void
    {
        config(['lead.notification_email' => 'dealer@example.test']);
        $data = $this->data();
        $this->post('/contact', $data)->assertSessionHasNoErrors();
        $firstEvent = session('meta_event');
        $this->post('/contact', $data)->assertSessionHasNoErrors()->assertSessionHas('meta_event', $firstEvent);
        Http::assertSentCount(1);
        Mail::assertQueuedCount(1);
        $this->assertDatabaseCount('leads', 1);
        $this->post('/contact', [...$data, 'message' => 'changed'])->assertSessionHasErrors('submission');
        Http::assertSentCount(1);
    }

    public function test_provider_rejection_preserves_input_and_does_not_convert_then_retry_reuses_local_lead(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fakeSequence()->push(['success' => false], 422)->push(['success' => true]);
        $data = $this->data();
        $this->from('/contact')->post('/contact', $data)->assertSessionHasErrors('submission')->assertSessionMissing('meta_event');
        $this->assertSame('Sam', session('_old_input.first_name'));
        $this->assertDatabaseCount('leads', 1);
        Mail::assertNothingOutgoing();
        $this->post('/contact', $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        Http::assertSentCount(2);
        $this->assertDatabaseCount('leads', 1);
    }

    public function test_ambiguous_provider_response_and_timeout_are_not_retried_or_converted(): void
    {
        foreach ([Http::response('<html>proxy page</html>'), Http::failedConnection()] as $response) {
            Http::swap(new Factory);
            Http::preventStrayRequests();
            Http::fake([self::ENDPOINT => $response]);
            $data = $this->data();
            $this->post('/contact', $data)->assertSessionHasErrors('submission')->assertSessionMissing('meta_event');
            $this->post('/contact', $data)->assertSessionHasErrors('submission');
            $this->assertDatabaseHas('lead_submissions', ['submission_id' => $data['submission_id'], 'status' => 'unknown']);
        }
        Http::assertSentCount(1);
        Mail::assertNothingOutgoing();
    }

    public function test_spam_invalid_and_concurrent_requests_do_not_reach_basin(): void
    {
        $this->post('/contact', [...$this->data(), 'website' => 'spam'])->assertSessionHasErrors('website');
        $this->post('/contact', [...$this->data(), 'email' => 'bad'])->assertSessionHasErrors('email');
        $this->post('/contact', [...$this->data(), 'phone' => 'not a phone'])->assertSessionHasErrors('phone');
        $this->post('/contact', [...$this->data(), 'phone' => ['invalid']])->assertSessionHasErrors('phone');
        $this->post('/contact', ['first_name' => 'Sam', 'phone' => '555'])->assertSessionHasErrors('submission_id');
        $data = $this->data();
        $lock = Cache::lock('lead-submission:'.$data['submission_id'], 45);
        $lock->get();
        try {
            $this->post('/contact', $data)->assertSessionHasErrors('submission');
        } finally {
            $lock->release();
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_rate_limiting_and_csrf(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/contact', [])->assertRedirect();
        }
        $this->post('/contact', $this->data())->assertStatus(429);
        Http::assertNothingSent();
    }

    public function test_csrf_is_enforced_on_contact_form(): void
    {
        app('router')->getRoutes()->getByName('contact.store')->middleware(EnforceLeadCsrf::class);
        $this->post('/contact', $this->data())->assertStatus(419);
        Http::assertNothingSent();
    }

    public function test_receipt_cannot_create_events_and_only_accepts_owned_confirmed_lead(): void
    {
        $data = $this->data();
        $event = ['event_name' => 'Lead', 'event_id' => $data['submission_id']];
        $this->postJson('/capi.php', $event)->assertNotFound();
        $this->post('/contact', $data)->assertSessionHasNoErrors();
        $this->postJson('/capi.php', $event)->assertOk()->assertJsonPath('event_id', $data['submission_id']);
        $this->postJson('/capi.php', $event)->assertOk();
        $this->postJson('/capi.php', [...$event, 'event_name' => 'Purchase'])->assertUnprocessable();
        $this->postJson('/capi.php', [...$event, 'pixel_id' => 'foreign'])->assertUnprocessable();
        $this->postJson('/capi.php', [...$event, 'extra' => str_repeat('a', 5000)])->assertStatus(413);
        LeadSubmission::query()->update(['owner_hash' => str_repeat('0', 64)]);
        $this->postJson('/capi.php', $event)->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_capi_failure_does_not_fail_confirmed_basin_lead_and_retries_keep_same_id(): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'test-token']);
        Http::fake([self::ENDPOINT => Http::response(['success' => true]), 'graph.facebook.com/*' => Http::response(['error' => 'unavailable'], 503)]);
        $data = $this->data();
        $this->withCookie(PrivacyConsent::COOKIE, json_encode(['necessary' => true, 'analytics' => false, 'marketing' => true, 'policy_version' => PrivacyConsent::VERSION, 'updated_at' => now()->toIso8601String()]))
            ->post('/contact', $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        Http::assertSentCount(4);
        $requests = Http::recorded(fn ($r) => str_contains($r->url(), 'graph.facebook.com'));
        $this->assertCount(3, $requests);
        foreach ($requests as [$request]) {
            $this->assertSame($data['submission_id'], $request['data'][0]['event_id']);
            $this->assertFalse(str_contains($request->url(), 'test-token'));
        }
        $this->assertDatabaseHas('lead_submissions', ['status' => 'accepted']);
    }

    public function test_unavailable_vehicle_cannot_be_inquired_about(): void
    {
        $vehicle = $this->vehicle();
        $vehicle->update(['is_active' => false]);
        $this->post('/inventory/'.$vehicle->slug.'/inquiry', $this->data())->assertNotFound();
        $this->post('/contact', [...$this->data(), 'vehicle_id' => $vehicle->id])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_email_language_and_us_phone_are_required_before_delivery(): void
    {
        foreach ([['email' => ''], ['preferred_contact_language' => ''], ['preferred_contact_language' => 'unknown'], ['phone' => '+44 20 7946 0123']] as $invalid) {
            $field = array_key_first($invalid);
            $this->post('/contact', [...$this->data(), ...$invalid])->assertSessionHasErrors($field);
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_all_contact_modal_sources_pass_validation_and_match_frontend_contract(): void
    {
        $vueFiles = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('js')));
        $discoveredSources = [];

        foreach ($vueFiles as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'vue') {
                continue;
            }
            $contents = (string) file_get_contents($file->getPathname());
            if (preg_match_all("/source\s*:\s*['\"]([a-z0-9_]+)['\"]/i", $contents, $matches)) {
                foreach ($matches[1] as $match) {
                    $discoveredSources[$match] = true;
                }
            }
        }

        $this->assertNotEmpty($discoveredSources);
        $jsContract = (string) file_get_contents(resource_path('js/Support/contactLeadSources.js'));

        foreach (array_keys($discoveredSources) as $uiSource) {
            $this->assertContains($uiSource, ContactLeadSource::values(), "Vue source '{$uiSource}' is missing from ContactLeadSource::ALLOWED");
            $this->assertStringContainsString("'{$uiSource}'", $jsContract, "Vue source '{$uiSource}' is missing from contactLeadSources.js");
        }

        $this->withoutMiddleware(ThrottleRequests::class);

        foreach (ContactLeadSource::values() as $source) {
            $data = [...$this->data(), 'source' => $source];
            $this->from('/')->post('/contact', $data)
                ->assertRedirect('/')
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success');

            $lead = Lead::query()->latest('id')->firstOrFail();
            $this->assertSame($source, $lead->source);
            $this->assertArrayNotHasKey('vin', $lead->payload ?? []);
            Http::assertSent(fn ($r) => $r->url() === self::ENDPOINT && $r['source'] === $source && $r['event_id'] === $data['submission_id']);
        }

        $this->post('/contact', [...$this->data(), 'source' => 'unapproved_custom_source'])
            ->assertSessionHasErrors('source');
    }

    private function data(): array
    {
        return ['submission_id' => (string) Str::uuid(), 'website' => '', 'preferred_contact_language' => 'English', 'first_name' => 'Sam', 'last_name' => 'Shopper', 'email' => 'sam@example.test', 'phone' => '8145550100'];
    }

    private function vehicle(): Vehicle
    {
        $make = VehicleMake::query()->create(['name' => 'Ford', 'slug' => 'ford']);
        $model = VehicleModel::query()->create(['vehicle_make_id' => $make->id, 'name' => 'Focus', 'slug' => 'focus']);

        return Vehicle::query()->create(['vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'name' => '2020 Ford Focus', 'slug' => '2020-ford-focus', 'stock_number' => 'SW001', 'year' => 2020, 'price' => 15000, 'is_active' => true, 'status' => Vehicle::STATUS_AVAILABLE]);
    }
}

class EnforceLeadCsrf extends ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
