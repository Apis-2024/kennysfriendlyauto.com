<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ClientRequirementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_financing_is_gone_and_cannot_enter_the_lead_pipeline(): void
    {
        Http::fake();
        $this->get('/finance')->assertGone();
        $this->post('/finance', ['amount' => 10000])->assertGone();
        $this->post('/contact', ['submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English', 'first_name' => 'Test', 'email' => 'synthetic@example.test', 'phone' => '8145550100', 'subject' => 'Finance question', 'amount' => 1000, 'credit_score_range' => 'excellent'])->assertSessionHasErrors(['subject', 'amount', 'credit_score_range']);
        $this->get('/sitemap.xml')->assertDontSee('/finance')->assertSee('/our-team');
        $this->assertDatabaseCount('leads', 0);
        Http::assertNothingSent();
    }

    public function test_team_profiles_use_config_and_only_active_members_are_shared_in_order(): void
    {
        config(['site.team' => [
            ['name' => 'Second', 'display_order' => 2, 'is_active' => true],
            ['name' => 'Hidden', 'display_order' => 0, 'is_active' => false],
            ['name' => 'First', 'display_order' => 1, 'is_active' => true],
        ]]);
        $this->get('/our-team')->assertOk()->assertInertia(fn ($page) => $page->component('OurTeam')->has('site.team', 2)->where('site.team.0.name', 'First')->where('site.team.1.name', 'Second'));
    }

    public function test_preview_command_is_idempotent_and_does_not_change_existing_inventory(): void
    {
        $this->artisan('inventory:seed-client-preview', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('vehicles', 0);
        $this->artisan('inventory:seed-client-preview')->assertSuccessful();
        $preview = Vehicle::query()->firstOrFail();
        $this->assertNull($preview->vin);
        $this->assertTrue($preview->price_on_request);
        $this->assertCount(3, $preview->images);
        $preview->update(['price' => 123, 'price_on_request' => true]);
        $this->artisan('inventory:seed-client-preview')->assertSuccessful();
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertDatabaseCount('vehicle_images', 3);
        $this->assertSame('123.00', $preview->fresh()->price);
        $this->get('/inventory')->assertOk()->assertInertia(fn ($page) => $page->where('vehicles.total', 1));
        $this->get('/inventory/'.$preview->slug)->assertOk()->assertInertia(fn ($page) => $page->where('vehicle.raw_price', null)->where('vehicle.price', 'Price on request')->has('vehicle.images', 3));
        config(['app.env' => 'production']);
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('inventory:seed-client-preview')->assertFailed();
        $this->assertDatabaseCount('vehicles', 1);
    }

    public function test_warranty_inquiry_preserves_vehicle_context_and_exact_form_type(): void
    {
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/576863b9473a', 'services.meta.capi_enabled' => false, 'lead.notification_email' => null]);
        Http::preventStrayRequests();
        Http::fake(['usebasin.com/*' => Http::response(['success' => true])]);
        $data = ['submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English', 'first_name' => 'Test', 'email' => 'synthetic@example.test', 'phone' => '8145550100', 'subject' => 'Warranty question', 'vehicle_interest' => '2022 Ford F-250', 'vehicle_reference' => 'STOCK-123', 'message' => 'Please send the written coverage terms.'];
        $this->post('/contact', $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        Http::assertSent(fn ($request) => $request['form_type'] === 'warranty_inquiry' && $request['vehicle_interest'] === $data['vehicle_interest'] && $request['vehicle_reference'] === $data['vehicle_reference']);
        $this->assertDatabaseHas('leads', ['subject' => 'Warranty question']);
        $this->assertSame('STOCK-123', Lead::query()->firstOrFail()->payload['vehicle_reference']);
    }

    public function test_deployment_preflight_rejects_previous_dealership_identity(): void
    {
        config(['site.address' => '645 Conklin Road, Binghamton, NY', 'services.usebasin.endpoint' => 'https://usebasin.com/f/576863b9473a', 'services.meta.pixel_enabled' => false, 'services.meta.capi_enabled' => false]);
        $this->artisan('app:integrations:check')->expectsOutputToContain('SITE_ADDRESS')->assertFailed();
    }

    public function test_vehicle_context_is_server_resolved_and_phone_is_normalized(): void
    {
        $this->artisan('inventory:seed-client-preview')->assertSuccessful();
        $vehicle = Vehicle::query()->firstOrFail();
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/576863b9473a', 'services.meta.capi_enabled' => false, 'lead.notification_email' => null]);
        Http::preventStrayRequests();
        Http::fake(['usebasin.com/*' => Http::response(['success' => true])]);
        $this->post('/contact', ['submission_id' => (string) Str::uuid(), 'preferred_contact_language' => 'English', 'first_name' => 'Test', 'email' => 'synthetic@example.test', 'phone' => '+1 (814) 555-0100', 'vehicle_id' => $vehicle->id, 'vehicle_url' => 'https://untrusted.test', 'stock_number' => 'SPOOF', 'vehicle_name' => 'SPOOF'])->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request['stock_number'] === $vehicle->public_stock_number && $request['vehicle_name'] === $vehicle->name && $request['vehicle_url'] === url('/inventory/'.$vehicle->slug) && $request['phone'] === '8145550100');
    }
}
