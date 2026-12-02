<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LeadSubmission;
use App\Services\Lead\LeadSubmissionService;
use App\Support\PrivacyConsent;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MetaReceiptContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['usebasin.com/*' => Http::response(['success' => true])]);
        $this->withCredentials();
        $this->withSession(['acceptance' => true]);
        $this->withCookie(config('session.cookie'), session()->getId());
    }

    public function test_receipt_is_post_only_and_rejects_client_conversion_claims(): void
    {
        $this->get('/capi.php')->assertStatus(405);
        foreach ([
            [],
            ['event_name' => 'PageView', 'event_id' => (string) Str::uuid()],
            ['event_name' => 'Lead', 'event_id' => 'invalid'],
            ['event_name' => 'Lead', 'event_id' => (string) Str::uuid(), 'access_token' => 'synthetic-client-secret'],
            ['event_name' => 'Lead', 'event_id' => (string) Str::uuid(), 'user_data' => ['em' => 'synthetic@example.test']],
            ['event_name' => 'Lead', 'event_id' => (string) Str::uuid(), 'custom_data' => ['value' => 100]],
            ['event_name' => 'Lead', 'event_id' => (string) Str::uuid(), 'unapproved' => true],
        ] as $payload) {
            $this->postJson('/capi.php', $payload)->assertUnprocessable();
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_receipt_has_csrf_protection(): void
    {
        app('router')->getRoutes()->getByName('tracking.receipt')->middleware(EnforceMetaReceiptCsrf::class);
        $this->postJson('/capi.php', ['event_name' => 'Lead', 'event_id' => (string) Str::uuid()])->assertStatus(419);
        Http::assertNothingSent();
    }

    public function test_receipt_is_throttled_and_size_limited(): void
    {
        $this->postJson('/capi.php', ['extra' => str_repeat('a', 4097)])->assertStatus(413);
        for ($i = 1; $i < 30; $i++) {
            $this->postJson('/capi.php', ['event_name' => 'Lead', 'event_id' => (string) Str::uuid()])->assertNotFound();
        }
        $this->postJson('/capi.php', ['event_name' => 'Lead', 'event_id' => (string) Str::uuid()])->assertStatus(429);
        Http::assertNothingSent();
    }

    public function test_owned_receipt_acknowledges_only_confirmed_business_state_and_never_sends(): void
    {
        $id = (string) Str::uuid();
        $request = Request::create('/capi.php', 'POST');
        $request->setLaravelSession(session()->driver());
        $submission = LeadSubmission::query()->create([
            'submission_id' => $id,
            'owner_hash' => LeadSubmissionService::ownerHash($request),
            'payload_hash' => str_repeat('0', 64),
            'status' => 'pending',
        ]);
        $event = ['event_name' => 'Lead', 'event_id' => $id];
        $this->postJson('/capi.php', $event)->assertNotFound();
        $submission->update(['status' => 'accepted']);
        // A receipt is an acknowledgement, not permission to originate a conversion.
        // It sends nothing even with no marketing consent or with Meta enabled.
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'synthetic-test-token']);
        $this->postJson('/capi.php', $event)->assertOk()->assertExactJson(['accepted' => true, 'event_id' => $id, 'delivered' => false]);
        $this->postJson('/capi.php', $event)->assertOk()->assertExactJson(['accepted' => true, 'event_id' => $id, 'delivered' => false]);
        $submission->update(['owner_hash' => str_repeat('f', 64)]);
        $this->postJson('/capi.php', $event)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_missing_capi_credentials_do_not_lose_a_confirmed_basin_lead(): void
    {
        Mail::fake();
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/000000000000', 'services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => null]);
        $id = (string) Str::uuid();
        $this->withCookie(PrivacyConsent::COOKIE, json_encode(['necessary' => true, 'analytics' => false, 'marketing' => true, 'policy_version' => PrivacyConsent::VERSION, 'updated_at' => now()->toIso8601String()]))
            ->post('/contact', ['submission_id' => $id, 'first_name' => 'Synthetic', 'phone' => '8145550100', 'email' => 'synthetic@example.test', 'preferred_contact_language' => 'English'])
            ->assertSessionHasNoErrors()->assertSessionHas('success')->assertSessionHas('meta_event.event_id', $id);
        $this->assertDatabaseHas('lead_submissions', ['submission_id' => $id, 'status' => 'accepted']);
        $this->assertDatabaseCount('leads', 1);
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com'));
    }
}

class EnforceMetaReceiptCsrf extends ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
