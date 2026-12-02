<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Lead\ContactLeadFormTypeResolver;
use App\Services\Lead\LeadTrackingService;
use App\Services\Meta\MetaCapiService;
use App\Services\Meta\MetaDeliveryStatus;
use App\Support\PrivacyConsent;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MetaCapiServiceTest extends TestCase
{
    public function test_disabled_capi_is_a_safe_noop(): void
    {
        config(['services.meta.capi_enabled' => false]);
        Http::fake();

        app(MetaCapiService::class)->sendLead(
            Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true)]),
            '0eec5720-1fe2-4b45-a3a6-9e96b43f3ced',
            'contact',
            ['preferred_contact_language' => 'English'],
        );

        Http::assertNothingSent();
    }

    public function test_payload_hashes_matching_fields_and_preserves_event_id(): void
    {
        config([
            'services.meta.capi_enabled' => true,
            'services.meta.pixel_id' => '123456789',
            'services.meta.capi_access_token' => 'test-token',
            'services.meta.capi_test_event_code' => 'TEST123',
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $request = Request::create('/contact', 'POST', [], [
            PrivacyConsent::COOKIE => $this->consent(true),
            '_fbp' => 'fb.1.123.456',
            '_fbc' => 'fb.1.123.click-id',
        ]);
        $request->server->set('REMOTE_ADDR', '203.0.113.8');
        $request->headers->set('User-Agent', 'Synthetic acceptance agent');
        $eventId = '0eec5720-1fe2-4b45-a3a6-9e96b43f3ced';

        app(MetaCapiService::class)->sendLead($request, $eventId, 'contact', [
            'email' => 'Sam@example.test',
            'phone' => '(607) 555-0100',
            'first_name' => 'Sam',
            'last_name' => 'Shopper',
            'preferred_contact_language' => 'English',
            'source' => 'hero',
            'event_source_url' => 'https://msautosales-ne.com/contact?email=sam@example.test#private',
        ]);

        Http::assertSent(function ($httpRequest) use ($eventId): bool {
            $event = data_get($httpRequest->data(), 'data.0');

            return $event['event_name'] === 'Lead'
                && is_int($event['event_time'])
                && abs(time() - $event['event_time']) < 5
                && $event['action_source'] === 'website'
                && $event['user_data']['client_ip_address'] === '203.0.113.8'
                && $event['user_data']['client_user_agent'] === 'Synthetic acceptance agent'
                && $event['event_id'] === $eventId
                && $event['user_data']['em'][0] === hash('sha256', 'sam@example.test')
                && $event['user_data']['ph'][0] === hash('sha256', '16075550100')
                && $event['user_data']['fn'] === hash('sha256', 'sam')
                && $event['user_data']['ln'] === hash('sha256', 'shopper')
                && $event['user_data']['fbp'] === 'fb.1.123.456'
                && $event['user_data']['fbc'] === 'fb.1.123.click-id'
                && $event['custom_data']['lead_type'] === 'form'
                && $event['custom_data']['source'] === 'hero'
                && $event['event_source_url'] === 'https://msautosales-ne.com/contact'
                && $httpRequest->data()['test_event_code'] === 'TEST123';
        });
    }

    public function test_meta_api_failure_does_not_throw(): void
    {
        config([
            'services.meta.capi_enabled' => true,
            'services.meta.pixel_id' => '123456789',
            'services.meta.capi_access_token' => 'test-token',
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => 'offline'], 500)]);

        app(MetaCapiService::class)->sendLead(
            Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true)]),
            '0eec5720-1fe2-4b45-a3a6-9e96b43f3ced',
            'contact',
            ['preferred_contact_language' => 'English'],
        );

        Http::assertSentCount(3);
    }

    public function test_permanent_api_error_is_not_retried_and_business_payload_is_minimal(): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'test-token']);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => 'invalid'], 400)]);
        $request = Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true), '_fbp' => 'bad-cookie']);
        app(MetaCapiService::class)->sendLead($request, 'accepted-event', 'vehicle_inquiry', [
            'email' => 'Sam@example.test', 'stock_number' => 'SW001', 'value' => 15000, 'currency' => 'USD',
            'preferred_contact_language' => 'English',
            'message' => 'private message', 'vin' => 'PRIVATEVIN', 'credit_score_range' => 'Good',
        ]);
        Http::assertSentCount(1);
        Http::assertSent(function ($request): bool {
            $data = $request['data'][0];

            return $data['custom_data']['content_ids'] === ['SW001'] && $data['custom_data']['content_type'] === 'product'
                && $data['custom_data']['value'] === 15000.0 && ! isset($data['user_data']['fbp'])
                && ! str_contains(json_encode($data), 'private message') && ! str_contains(json_encode($data), 'PRIVATEVIN')
                && ! str_contains(json_encode($data), 'Sam@example.test');
        });
    }

    public function test_production_does_not_send_test_events(): void
    {
        $this->app->instance('env', 'production');
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'test-token', 'services.meta.capi_test_event_code' => 'TEST_ONLY']);
        Http::fake();
        app(MetaCapiService::class)->sendLead(Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true)]), 'accepted-event', 'contact', ['preferred_contact_language' => 'English']);
        Http::assertNothingSent();
        $this->artisan('app:integrations:check')->assertFailed();
    }

    public function test_vehicle_id_fallback_matches_browser_receipt_and_capi_content(): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'test-token']);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $event = app(LeadTrackingService::class)->track(
            Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true)]),
            'vehicle_inquiry', ['vehicle_id' => 9, 'value' => 15000, 'currency' => 'USD', 'preferred_contact_language' => 'English']
        );
        $this->assertSame(['9'], $event['custom_data']['content_ids']);
        Http::assertSent(fn ($request) => $request['data'][0]['event_id'] === $event['event_id']
            && $request['data'][0]['custom_data']['content_ids'] === $event['custom_data']['content_ids']);
    }

    public function test_guarantee_subject_preserves_return_inquiry_type_and_shared_id(): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'synthetic-test-token']);
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $formType = app(ContactLeadFormTypeResolver::class)->resolve('Guarantee question');
        $eventId = '00000000-0000-4000-8000-000000000004';
        $event = app(LeadTrackingService::class)->track(
            Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true)]),
            $formType, ['event_id' => $eventId, 'preferred_contact_language' => 'English'],
        );
        $this->assertSame('return_inquiry', $formType);
        $this->assertSame('return_inquiry', $event['form_type']);
        $this->assertSame($eventId, $event['event_id']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['data'][0]['custom_data']['form_type'] === 'return_inquiry'
            && $request['data'][0]['custom_data']['content_category'] === 'return_inquiry'
            && $request['data'][0]['event_id'] === $eventId);
    }

    #[DataProvider('deliveryCases')]
    public function test_graph_outcomes_are_bounded_and_retries_preserve_payload(array $responses, MetaDeliveryStatus $expected, int $attempts): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'synthetic-test-token', 'services.meta.capi_test_event_code' => null]);
        Http::preventStrayRequests();
        $payloads = [];
        Http::fake(function ($request) use ($responses, &$payloads) {
            $payloads[] = $request->data();
            $response = $responses[min(count($payloads) - 1, count($responses) - 1)];
            if (is_string($response)) {
                throw new ConnectionException($response);
            }

            return Http::response(['events_received' => $response === 200 ? 1 : 0], $response);
        });
        $status = app(MetaCapiService::class)->sendLead(
            Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true)]),
            '0eec5720-1fe2-4b45-a3a6-9e96b43f3ced', 'vehicle_inquiry', ['stock_number' => 'SYNTHETIC-001', 'preferred_contact_language' => 'English']
        );
        $this->assertSame($expected, $status);
        $this->assertCount($attempts, $payloads);
        foreach ($payloads as $payload) {
            $this->assertSame($payloads[0], $payload);
        }
    }

    public static function deliveryCases(): array
    {
        return [
            '200 accepted' => [[200], MetaDeliveryStatus::Accepted, 1],
            '400 permanent' => [[400], MetaDeliveryStatus::Rejected, 1],
            '401 unauthorized' => [[401], MetaDeliveryStatus::Rejected, 1],
            '429 recovered' => [[429, 200], MetaDeliveryStatus::Accepted, 2],
            '500 recovered' => [[500, 200], MetaDeliveryStatus::Accepted, 2],
            '429 exhausted' => [[429], MetaDeliveryStatus::Rejected, 3],
            '500 exhausted' => [[500], MetaDeliveryStatus::Rejected, 3],
            'timeout exhausted' => [['synthetic timeout'], MetaDeliveryStatus::Unavailable, 3],
            'network exhausted' => [['synthetic connection failure'], MetaDeliveryStatus::Unavailable, 3],
            'connection recovered' => [['synthetic connection failure', 200], MetaDeliveryStatus::Accepted, 2],
        ];
    }

    #[DataProvider('invalidConfigurationCases')]
    public function test_missing_or_invalid_configuration_never_sends(array $configuration): void
    {
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/000000000000', 'services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'synthetic-test-token', 'services.meta.graph_api_version' => 'v25.0', ...$configuration]);
        Http::preventStrayRequests();
        Http::fake();
        $status = app(MetaCapiService::class)->sendLead(Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true)]), 'accepted-event', 'contact', ['preferred_contact_language' => 'English']);
        $this->assertSame(MetaDeliveryStatus::InvalidConfiguration, $status);
        Http::assertNothingSent();
        $this->artisan('app:integrations:check')->assertFailed();
    }

    public static function invalidConfigurationCases(): array
    {
        return [
            'missing token' => [['services.meta.capi_access_token' => null]],
            'blank token' => [['services.meta.capi_access_token' => '   ']],
            'missing pixel' => [['services.meta.pixel_id' => null]],
            'invalid pixel' => [['services.meta.pixel_id' => 'not-a-pixel']],
            'invalid API version' => [['services.meta.graph_api_version' => 'invalid']],
        ];
    }

    public function test_successful_http_response_without_delivery_ack_is_not_reported_as_delivered(): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'synthetic-test-token']);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 0])]);
        $this->assertSame(MetaDeliveryStatus::Rejected, app(MetaCapiService::class)->sendLead(Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true)]), 'accepted-event', 'contact', ['preferred_contact_language' => 'English']));
        Http::assertSentCount(1);
    }

    public function test_valid_click_id_builds_fbc_and_malformed_cookies_are_omitted(): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'synthetic-test-token']);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        app(MetaCapiService::class)->sendLead(Request::create('/contact?fbclid=SYNTHETIC_click-1', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true), '_fbp' => 'bad', '_fbc' => 'bad']), 'accepted-event', 'contact', ['preferred_contact_language' => 'English']);
        Http::assertSent(fn ($request) => preg_match('/\Afb\.1\.[0-9]+\.SYNTHETIC_click-1\z/', $request['data'][0]['user_data']['fbc']) === 1
            && ! isset($request['data'][0]['user_data']['fbp']));
    }

    public function test_provider_error_logs_do_not_include_response_secrets_or_raw_contact_data(): void
    {
        Log::spy();
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'synthetic-private-token']);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => 'synthetic-private-token synthetic@example.test'], 401)]);
        app(MetaCapiService::class)->sendLead(Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true)]), 'accepted-event', 'contact', ['email' => 'synthetic@example.test', 'preferred_contact_language' => 'English']);
        Log::shouldHaveReceived('warning')->once()->with('Meta CAPI request failed', ['status' => 401, 'form_type' => 'contact', 'event_id' => 'accepted-event']);
    }

    public function test_non_english_lead_is_excluded_before_delivery(): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'synthetic-test-token']);
        Http::fake();

        $status = app(MetaCapiService::class)->sendLead(
            Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $this->consent(true)]),
            'accepted-event',
            'contact',
            ['preferred_contact_language' => 'Español'],
        );

        $this->assertSame(MetaDeliveryStatus::LanguageExcluded, $status);
        Http::assertNothingSent();
    }

    private function consent(bool $marketing): string
    {
        return json_encode([
            'necessary' => true,
            'analytics' => false,
            'marketing' => $marketing,
            'policy_version' => PrivacyConsent::VERSION,
            'updated_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR);
    }
}
