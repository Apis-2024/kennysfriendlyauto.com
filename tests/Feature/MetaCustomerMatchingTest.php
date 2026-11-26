<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadSubmission;
use App\Services\Meta\MetaCapiService;
use App\Support\PrivacyConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class MetaCustomerMatchingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config([
            'services.usebasin.endpoint' => 'https://usebasin.com/f/000000000000',
            'services.meta.capi_enabled' => true,
            'services.meta.pixel_id' => '123456789',
            'services.meta.capi_access_token' => 'synthetic-token',
            'services.meta.capi_test_event_code' => null,
            'services.meta.graph_api_version' => 'v25.0',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'usebasin.com/*' => Http::response(['success' => true]),
            'graph.facebook.com/*' => Http::response(['events_received' => 1]),
        ]);
    }

    #[DataProvider('matchingCases')]
    public function test_form_to_graph_matching_and_receipt_replay(?string $email, ?string $lastName, string $phone, string $digits, bool $cookies): void
    {
        $preferences = $this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => true])->assertOk();
        $cookie = collect($preferences->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === PrivacyConsent::COOKIE);
        $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $cookie->getValue());
        if ($cookies) {
            $this->withUnencryptedCookies(['_fbp' => 'fb.1.1793960000000.12345', '_fbc' => 'fb.1.1793960000000.synthetic-click']);
        }
        // Attribution survives an ordinary navigation before submission.
        $this->get('/contact')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $id = (string) Str::uuid();
        $data = ['submission_id' => $id, 'preferred_contact_language' => 'English', 'first_name' => '  SAM  ', 'last_name' => $lastName, 'phone' => $phone, 'email' => $email];
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.8'])
            ->withHeaders(['User-Agent' => 'Synthetic matching acceptance', 'Referer' => 'https://kennysfriendlyauto.com/contact?private=value'])
            ->post('/contact', $data)->assertRedirect()->assertSessionHasNoErrors();
        $lead = Lead::query()->sole();
        $event = session('meta_event');
        $this->assertSame($id, $event['event_id']);
        $expected = [
            'client_ip_address' => '203.0.113.8',
            'client_user_agent' => 'Synthetic matching acceptance',
            'external_id' => [hash('sha256', 'lead:'.$lead->id)],
            'ph' => [hash('sha256', $digits)],
            'fn' => hash('sha256', 'sam'),
        ];
        if ($email !== null) {
            $expected['em'] = [hash('sha256', 'sam@example.test')];
        }
        if ($lastName !== null) {
            $expected['ln'] = hash('sha256', 'oneil');
        }
        if ($cookies) {
            $expected['fbp'] = 'fb.1.1793960000000.12345';
            $expected['fbc'] = 'fb.1.1793960000000.synthetic-click';
        }
        Http::assertSent(function ($request) use ($id, $expected) {
            if (! str_contains($request->url(), 'graph.facebook.com')) {
                return false;
            }
            $this->assertSame('https://graph.facebook.com/v25.0/123456789/events', $request->url());
            $this->assertSame(['Bearer synthetic-token'], $request->header('Authorization'));
            $payload = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);
            $outgoing = $payload['data'][0];
            $this->assertSame('Lead', $outgoing['event_name']);
            $this->assertSame($id, $outgoing['event_id']);
            $this->assertSame('website', $outgoing['action_source']);
            $this->assertIsInt($outgoing['event_time']);
            $this->assertSame('https://kennysfriendlyauto.com/contact', $outgoing['event_source_url']);
            $this->assertEquals($expected, $outgoing['user_data']);
            $this->assertStringNotContainsString('synthetic-token', $request->body());
            $this->assertStringNotContainsString('sam@example.test', strtolower($request->body()));

            return true;
        });
        $this->post('/contact', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->withCredentials();
        foreach (range(1, 2) as $_) {
            $this->postJson('/capi.php', ['event_name' => 'Lead', 'event_id' => $id])->assertOk();
        }
        Http::assertSentCount(2); // Exactly one Basin and one Graph request.
        $this->assertDatabaseCount('leads', 1);
        $this->assertSame($id, LeadSubmission::query()->sole()->meta_event['event_id']);
        $this->assertArrayNotHasKey('user_data', $event);
    }

    public static function matchingCases(): array
    {
        return [
            'all fields US local' => ['SAM@EXAMPLE.TEST', 'O’Neil', '(814) 555-0100', '18145550100', true],
            'optional last name absent organic' => ['sam@example.test', null, '+1 814 555 0100', '18145550100', false],
        ];
    }

    #[DataProvider('deniedCases')]
    public function test_denial_revocation_and_gpc_prevent_graph_and_attribution(bool $initialGrant, bool $gpc): void
    {
        if ($initialGrant) {
            $initial = $this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => true])->assertOk();
            $cookie = collect($initial->headers->getCookies())->first(fn ($c) => $c->getName() === PrivacyConsent::COOKIE);
            $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $cookie->getValue());
        }
        if ($gpc) {
            $this->withHeader('Sec-GPC', '1');
        }
        $response = $this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => $gpc, 'attribution' => ['fbclid' => 'synthetic-click']])
            ->assertOk()->assertJsonPath('preferences.marketing', false);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === PrivacyConsent::COOKIE);
        $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $cookie->getValue())
            ->withUnencryptedCookies(['_fbp' => 'fb.1.1793960000000.123', '_fbc' => 'fb.1.1793960000000.synthetic-click'])
            ->post('/contact', ['submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English', 'first_name' => 'Synthetic', 'email' => 'synthetic@example.test', 'phone' => '8145550100'])
            ->assertRedirect()->assertSessionHasNoErrors();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'usebasin.com') && ! isset($request['fbp'], $request['fbc']));
        $this->assertFalse(session('meta_event.marketing_consent_at_event'));
    }

    public function test_contact_rejects_international_phone_numbers_before_external_delivery(): void
    {
        foreach (['+44 20 7946 0958', '0044 20 7946 0958'] as $phone) {
            $this->post('/contact', ['submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English', 'first_name' => 'Synthetic', 'email' => 'sam@example.test', 'phone' => $phone])->assertSessionHasErrors('phone');
        }
        $this->assertDatabaseCount('leads', 0);
        Http::assertNothingSent();
    }

    public static function deniedCases(): array
    {
        return ['rejected' => [false, false], 'revoked' => [true, false], 'GPC overrides prior grant' => [true, true]];
    }

    public function test_click_attribution_is_captured_only_after_consent_and_reaches_graph(): void
    {
        $response = $this->postJson('/privacy/consent', [
            'analytics' => false, 'marketing' => true, 'attribution' => ['fbclid' => 'Synthetic_click-1'],
        ])->assertOk();
        foreach ($response->headers->getCookies() as $cookie) {
            if (in_array($cookie->getName(), [PrivacyConsent::COOKIE, '_fbc'], true)) {
                $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
            }
        }
        $this->get('/inventory')->assertOk();
        $this->post('/contact', ['submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English', 'first_name' => 'Synthetic', 'email' => 'synthetic@example.test', 'phone' => '8145550100'])
            ->assertRedirect()->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com')
            && preg_match('/\Afb\.1\.[0-9]{13}\.Synthetic_click-1\z/', $request['data'][0]['user_data']['fbc']) === 1
            && ! isset($request['data'][0]['user_data']['fbp']));
        Http::assertSentCount(2);
    }

    public function test_cached_configuration_preserves_the_graph_payload_contract(): void
    {
        $cachePath = tempnam(sys_get_temp_dir(), 'sw-meta-cache-');
        unlink($cachePath); // Artisan must bootstrap without an existing empty cache.
        try {
            $process = new Process([PHP_BINARY, base_path('artisan'), 'config:cache'], base_path(), [
                'APP_CONFIG_CACHE' => $cachePath, 'APP_ENV' => 'production',
                'META_PIXEL_ENABLED' => 'true', 'META_CAPI_ENABLED' => 'true',
                'META_PIXEL_ID' => '123456789', 'META_CAPI_ACCESS_TOKEN' => 'synthetic-token',
                'META_CAPI_TEST_EVENT_CODE' => '', 'META_CAPI_API_VERSION' => 'v25.0',
            ]);
            $process->mustRun();
            $cached = require $cachePath;
            $this->assertTrue($cached['services']['meta']['capi_enabled']);
            $this->assertTrue($cached['services']['meta']['pixel_enabled']);
            config(['services.meta' => $cached['services']['meta']]);
            $request = Request::create('/contact', 'POST', [], [PrivacyConsent::COOKIE => json_encode([
                'necessary' => true, 'analytics' => false, 'marketing' => true,
                'policy_version' => PrivacyConsent::VERSION, 'updated_at' => now()->toIso8601String(),
            ])]);
            app(MetaCapiService::class)->sendLead($request, (string) Str::uuid(), 'contact', ['email' => 'SAM@example.test']);
            Http::assertSentCount(1);
            Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v25.0/123456789/events'
                && $request['data'][0]['user_data']['em'] === [hash('sha256', 'sam@example.test')]);
        } finally {
            if (is_file($cachePath)) {
                unlink($cachePath);
            }
        }
    }

    public function test_gpc_overrides_existing_cookie_without_resaving_preferences(): void
    {
        $response = $this->postJson('/privacy/consent', ['analytics' => false, 'marketing' => true])->assertOk();
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === PrivacyConsent::COOKIE);
        $this->withUnencryptedCookie(PrivacyConsent::COOKIE, $cookie->getValue())->withHeader('Sec-GPC', '1')
            ->get('/?fbclid=synthetic-click')->assertOk()->assertCookieExpired('_fbc')
            ->assertInertia(fn ($page) => $page->where('privacyConsent.marketing', false));
        $this->post('/contact', ['submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English', 'first_name' => 'Synthetic', 'email' => 'synthetic@example.test', 'phone' => '8145550100'])->assertRedirect();
        Http::assertSentCount(1);
    }
}
