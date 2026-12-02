<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\PrivacyConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

final class PrivacyConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_visit_has_no_consent_and_all_legal_pages_are_available(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('privacyConsent', null));
        $this->get('/privacy-policy')->assertOk();
        $this->get('/cookie-policy')->assertOk();
        $this->get('/terms')->assertOk();
    }

    public function test_accept_reject_and_customize_are_persisted_in_encrypted_http_only_cookie(): void
    {
        foreach ([[true, true], [false, false], [true, false]] as [$analytics, $marketing]) {
            $response = $this->postJson('/privacy/consent', compact('analytics', 'marketing'))
                ->assertOk()
                ->assertJsonPath('preferences.policy_version', PrivacyConsent::VERSION)
                ->assertJsonPath('preferences.necessary', true)
                ->assertJsonPath('preferences.analytics', $analytics)
                ->assertJsonPath('preferences.marketing', $marketing);

            $cookie = $this->consentCookie($response);
            $this->assertTrue($cookie->isHttpOnly());
            $this->assertNotEquals('1', $cookie->getValue());
            $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $cookie->getValue())
                ->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('privacyConsent.marketing', $marketing));
        }
    }

    public function test_forged_or_outdated_consent_does_not_authorize_marketing(): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => 'test', 'services.meta.capi_access_token' => 'test']);
        Http::fake();

        foreach (['1', '{bad json', '{"necessary":true,"analytics":false,"marketing":true,"policy_version":"1","updated_at":"2026-01-01"}'] as $forgery) {
            $this->withUnencryptedCookie('cookie_marketing_consent', '1')
                ->withUnencryptedCookie(PrivacyConsent::COOKIE, $forgery)
                ->withCredentials()->postJson('/tracking/call', [
                    'event_id' => '71598f53-9d30-4ad9-84f3-919e1c2a1254',
                    'source' => 'header',
                    'event_source_url' => 'https://msautosales-ne.com/',
                ])->assertNotFound();
        }

        Http::assertNothingSent();
    }

    public function test_rejection_and_revocation_stop_future_server_events_and_retired_phone_endpoint_is_unavailable(): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => 'test', 'services.meta.capi_access_token' => 'test']);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);

        $accepted = $this->consentCookie($this->postJson('/privacy/consent', ['analytics' => true, 'marketing' => true])->assertOk());
        $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $accepted->getValue())
            ->withCredentials()->postJson('/tracking/call', $this->phoneEvent())->assertNotFound();
        Http::assertNothingSent();

        $rejectedResponse = $this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => false])
            ->assertOk()->assertJsonPath('preferences.marketing', false);
        $rejected = $this->consentCookie($rejectedResponse);
        $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $rejected->getValue())
            ->withCredentials()->postJson('/tracking/call', $this->phoneEvent())->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_attribution_cookies_are_not_written_before_marketing_consent(): void
    {
        $this->get('/?utm_source=ad&fbclid=click-id')->assertOk()
            ->assertCookieMissing('utm_source')->assertCookieMissing('_fbc');

        $accepted = $this->consentCookie($this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => true])->assertOk());
        $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $accepted->getValue())
            ->get('/?utm_source=ad&fbclid=click-id')->assertOk()
            ->assertCookie('utm_source', 'ad')->assertCookie('_fbc');
    }

    public function test_rejecting_optional_cookies_does_not_block_contact_leads(): void
    {
        Mail::fake();
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => 'test', 'services.meta.capi_access_token' => 'test']);
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/000000000000']);
        Http::fake(['usebasin.com/*' => Http::response(['success' => true])]);

        $rejected = $this->consentCookie($this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => false])->assertOk());
        $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $rejected->getValue())->post('/contact', [
            'submission_id' => (string) Str::uuid(),
            'email' => 'alex@example.test',
            'preferred_contact_language' => 'Español',
            'first_name' => 'Alex',
            'phone' => '6075550100',
            'source' => 'contact',
            'message' => 'Please call me about a vehicle.',
        ])->assertRedirect();

        $this->assertDatabaseHas('leads', ['first_name' => 'Alex', 'phone' => '6075550100']);
        $this->assertFalse(session('meta_event.marketing_consent_at_event'));
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com'));
    }

    public function test_revocation_does_not_recreate_attribution_cookie_from_the_same_request(): void
    {
        $accepted = $this->consentCookie($this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => true])->assertOk());
        $response = $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $accepted->getValue())
            ->postJson('/privacy/consent?utm_source=ad', ['analytics' => false, 'marketing' => false])
            ->assertOk();

        $utmCookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'utm_source');
        $this->assertNotNull($utmCookie);
        $this->assertLessThan(time(), $utmCookie->getExpiresTime());
    }

    public function test_legacy_consent_cookie_is_accepted_and_replaced_and_pending_attribution_is_persisted(): void
    {
        $this->assertSame('ms_auto_privacy_preferences', PrivacyConsent::COOKIE);
        $this->assertSame('msm_privacy_preferences', PrivacyConsent::LEGACY_COOKIE);

        $legacyPayload = (string) json_encode([
            'necessary' => true,
            'analytics' => true,
            'marketing' => true,
            'policy_version' => PrivacyConsent::VERSION,
            'updated_at' => now()->toIso8601String(),
        ]);
        $this->withCookie(PrivacyConsent::LEGACY_COOKIE, $legacyPayload)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('privacyConsent.marketing', true)
                ->where('privacyConsent.analytics', true));

        $response = $this->postJson('/privacy/consent', [
            'analytics' => true,
            'marketing' => true,
            'attribution' => [
                'utm_source' => 'facebook',
                'utm_medium' => 'paid_social',
                'utm_campaign' => 'nebraska_trucks',
                'fbclid' => 'IwAR1234567890abcdef',
            ],
        ])->assertOk();

        $response->assertCookie('utm_source', 'facebook')
            ->assertCookie('utm_medium', 'paid_social')
            ->assertCookie('utm_campaign', 'nebraska_trucks')
            ->assertCookie('_fbc');

        $legacyCookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === PrivacyConsent::LEGACY_COOKIE);
        $this->assertNotNull($legacyCookie);
        $this->assertLessThan(time(), $legacyCookie->getExpiresTime());
    }

    private function consentCookie($response): Cookie
    {
        $cookie = collect($response->headers->getCookies())->first(fn ($candidate) => $candidate->getName() === PrivacyConsent::COOKIE);
        $this->assertNotNull($cookie);

        return $cookie;
    }

    private function phoneEvent(): array
    {
        return [
            'event_id' => '71598f53-9d30-4ad9-84f3-919e1c2a1254',
            'source' => 'top_bar',
            'event_source_url' => 'https://msautosales-ne.com/',
        ];
    }
}
