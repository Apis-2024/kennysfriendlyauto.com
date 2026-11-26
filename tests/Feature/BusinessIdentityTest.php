<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class BusinessIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_public_page_shares_the_approved_identity_without_secrets(): void
    {
        $expected = [
            'name' => "Kenny's Friendly Services", 'short_name' => "Kenny's",
            'domain' => 'kennysfriendlyauto.com', 'address' => '191 Wellsville St, Bolivar, NY 14715, USA',
            'city' => 'Bolivar', 'state' => 'NY', 'zip' => '14715', 'country' => 'USA',
            'phone' => '+1 (585) 928-2480', 'phone_tel' => '+15859282480', 'email' => 'sales@kennysfriendlyauto.com',
            'maps_url' => 'https://maps.app.goo.gl/YhhgUXfCWmFvCMpP7',
            'maps_embed_url' => 'https://www.google.com/maps?q=191+Wellsville+St,+Bolivar,+NY+14715&output=embed',
        ];
        config(['services.meta.capi_access_token' => 'server-only-identity-test-token']);
        foreach (['/', '/contact', '/about', '/our-team', '/warranty', '/guarantee', '/nationwide-delivery', '/inventory', '/privacy-policy', '/terms'] as $path) {
            $response = $this->get($path)->assertOk();
            $response->assertInertia(function ($page) use ($expected): void {
                foreach ($expected as $field => $value) {
                    $page->where('site.'.$field, $value);
                }
            });
            foreach ([...config('site.retired_identity_terms'), 'server-only-identity-test-token'] as $term) {
                $response->assertDontSee($term);
            }
        }
        $this->get('/sitemap.xml')->assertOk()->assertSee('https://kennysfriendlyauto.com/contact')->assertDontSee('Binghamton');
    }

    public function test_approved_identity_passes_preflight_with_configured_integrations(): void
    {
        $this->validIntegrations();
        $this->artisan('app:integrations:check')->assertSuccessful();
    }

    #[DataProvider('invalidSiteValues')]
    public function test_preflight_rejects_retired_missing_or_invalid_values_without_echoing_them(string $field, string $value): void
    {
        $this->validIntegrations();
        config(['site.'.$field => $value]);
        $this->assertSame(1, Artisan::call('app:integrations:check'));
        $output = Artisan::output();
        $this->assertStringContainsString('SITE_'.strtoupper($field), $output);
        if ($value !== '') {
            $this->assertStringNotContainsString($value, $output);
        }
    }

    public static function invalidSiteValues(): array
    {
        return [
            ['name', 'MSM Auto'], ['short_name', 'Msm Auto'], ['tagline', 'Vehicles in Windber'],
            ['city', 'Binghamton'], ['address', '645 Conklin Road'], ['zip', '13903'], ['state', 'PA'],
            ['maps_embed_url', 'https://www.google.com/maps?q=42.1008278,-75.8591742&output=embed'],
            ['maps_url', 'https://www.google.com/maps?q=-75.8591742'],
            ['domain', 'retired-dealer.example'], ['domain', 'https://kennysfriendlyauto.com'],
            ['domain', ''], ['address', ''], ['country', ''], ['phone', ''], ['email', ''],
            ['maps_url', 'https://untrusted.example/private-value'], ['maps_embed_url', ''],
        ];
    }

    public function test_vehicle_copy_and_seo_discard_retired_addresses_and_coordinates(): void
    {
        $make = VehicleMake::query()->create(['name' => 'Toyota', 'slug' => 'toyota']);
        $model = VehicleModel::query()->create(['vehicle_make_id' => $make->id, 'name' => 'Camry', 'slug' => 'camry']);
        $vehicle = Vehicle::query()->create([
            'vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'name' => '2021 Toyota Camry',
            'slug' => 'identity-test-camry', 'year' => 2021, 'price' => 15000,
            'description' => '<p>Visit 645 Conklin Road, New York 13903</p>',
            'short_description' => 'Directions: 42.1008278,-75.8591742',
            'seo_title' => 'Used cars in Binghamton', 'seo_description' => 'Call Msm Auto',
            'is_active' => true, 'status' => Vehicle::STATUS_AVAILABLE,
        ]);
        $response = $this->get('/inventory/'.$vehicle->slug)->assertOk()->assertInertia(fn ($page) => $page
            ->where('site.address', config('site.address'))
            ->where('vehicle.short_description', null)
            ->where('vehicle.seo_title', '2021 Toyota Camry for Sale in Bolivar, NY'));
        foreach (config('site.retired_identity_terms') as $term) {
            $response->assertDontSee($term);
        }
    }

    public function test_preflight_uses_cached_config_without_reloading_stale_environment(): void
    {
        // Boot an isolated application skeleton; real config:cache must never read the local .env.
        $sandbox = sys_get_temp_dir().'/sw-identity-cache-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($sandbox.'/bootstrap/cache');
        foreach (['app', 'config', 'routes', 'resources', 'vendor'] as $directory) {
            symlink(base_path($directory), $sandbox.'/'.$directory);
        }
        foreach (['artisan', 'composer.json', 'bootstrap/app.php', 'bootstrap/providers.php'] as $file) {
            copy(base_path($file), $sandbox.'/'.$file);
        }
        foreach (['logs', 'framework/views', 'framework/cache', 'framework/sessions'] as $directory) {
            File::ensureDirectoryExists($sandbox.'/storage/'.$directory);
        }
        $environment = array_fill_keys(array_keys(array_merge(getenv(), $_ENV, $_SERVER)), false);
        // Preserve PHP runtime paths while isolating application configuration.
        foreach (['PHPRC', 'PHP_INI_SCAN_DIR', 'LD_LIBRARY_PATH'] as $key) {
            $environment[$key] = getenv($key);
        }
        $environment['APP_ENV'] = 'testing';
        $env = "APP_ENV=testing\nAPP_KEY=base64:".base64_encode(str_repeat('a', 32))."\nAPP_URL=https://kennysfriendlyauto.com\nUSEBASIN_FORM_ENDPOINT=https://usebasin.com/f/0123456789\nMETA_PIXEL_ENABLED=false\nMETA_CAPI_ENABLED=false\n";
        file_put_contents($sandbox.'/.env', $env);
        try {
            $cache = new Process([PHP_BINARY, 'artisan', 'config:cache'], $sandbox, $environment);
            $cache->run();
            $this->assertSame(0, $cache->getExitCode(), $cache->getOutput().$cache->getErrorOutput());
            file_put_contents($sandbox.'/.env', $env."SITE_CITY=Binghamton\nSITE_MAPS_EMBED_URL=https://www.google.com/maps?q=42.1008278,-75.8591742&output=embed\n");
            $process = new Process([PHP_BINARY, 'artisan', 'app:integrations:check'], $sandbox, $environment);
            $process->run();
            $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
            $this->assertStringNotContainsString('Binghamton', $process->getOutput());
            $cache->run();
            $this->assertSame(0, $cache->getExitCode());
            $process->run();
            $this->assertSame(1, $process->getExitCode());
            $this->assertStringContainsString('SITE_MAPS_EMBED_URL', $process->getOutput());
            $this->assertStringNotContainsString('42.1008278', $process->getOutput());
        } finally {
            foreach (['app', 'config', 'routes', 'resources', 'vendor'] as $directory) {
                unlink($sandbox.'/'.$directory);
            }
            File::deleteDirectory($sandbox);
        }
    }

    private function validIntegrations(): void
    {
        config(['app.url' => 'https://kennysfriendlyauto.com']);
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/0123456789', 'services.meta.pixel_enabled' => false, 'services.meta.capi_enabled' => false]);
    }
}
