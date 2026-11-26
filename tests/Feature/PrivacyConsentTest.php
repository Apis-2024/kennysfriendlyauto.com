<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Meta\MetaCapiService;
use App\Support\PrivacyConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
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
            app(MetaCapiService::class)->sendLead(
                Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => $forgery, 'cookie_marketing_consent' => '1']),
                (string) Str::uuid(), 'contact'
            );
        }

        Http::assertNothingSent();
    }

    public function test_rejection_and_revocation_stop_future_server_events(): void
    {
        config(['services.meta.capi_enabled' => true, 'services.meta.pixel_id' => '123456789', 'services.meta.capi_access_token' => 'test']);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);

        foreach ([true, false] as $marketing) {
            $preferences = $this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => $marketing])->assertOk()->json('preferences');
            app(MetaCapiService::class)->sendLead(
                Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => json_encode($preferences)]),
                (string) Str::uuid(), 'contact'
            );
            Http::assertSentCount(1);
        }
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
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/576863b9473a']);
        Http::fake(['usebasin.com/*' => Http::response(['success' => true])]);

        $rejected = $this->consentCookie($this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => false])->assertOk());
        $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $rejected->getValue())->post('/contact', [
            'submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English',
            'first_name' => 'Alex',
            'email' => 'synthetic@example.test',
            'phone' => '6075550100',
            'source' => 'contact',
            'message' => 'Please call me about a vehicle.',
        ])->assertRedirect();

        $this->assertDatabaseHas('leads', ['first_name' => 'Alex', 'email' => 'synthetic@example.test', 'phone' => '6075550100']);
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

    public function test_first_landing_attribution_is_captured_when_consent_is_saved(): void
    {
        $this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => true, 'attribution' => ['utm_source' => 'approved-ad', 'utm_campaign' => 'campaign', 'fbclid' => 'click-id']])
            ->assertOk()->assertCookie('utm_source', 'approved-ad')->assertCookie('utm_campaign', 'campaign')->assertCookie('_fbc');
        $this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => false, 'attribution' => ['utm_source' => 'ad']])
            ->assertOk()->assertCookieExpired('utm_source');
    }

    private function consentCookie($response): Cookie
    {
        $cookie = collect($response->headers->getCookies())->first(fn ($candidate) => $candidate->getName() === PrivacyConsent::COOKIE);
        $this->assertNotNull($cookie);

        return $cookie;
    }
}
