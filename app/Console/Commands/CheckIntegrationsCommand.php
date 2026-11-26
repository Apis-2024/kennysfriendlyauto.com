<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class CheckIntegrationsCommand extends Command
{
    protected $signature = 'app:integrations:check';

    protected $description = 'Validate integration configuration without network calls or printing credentials.';

    public function handle(): int
    {
        $errors = [];
        if ($this->laravel->environment('production')) {
            if (! config('inventory.dealer_data_verified')) {
                $errors[] = 'INVENTORY_DEALER_DATA_VERIFIED requires Kenny\'s own feed / sheet, prices, mileage and stock numbers to be reviewed before launch.';
            }
            if (! config('inventory.photos_reviewed')) {
                $errors[] = 'INVENTORY_PHOTOS_REVIEWED requires a review for readable VIN and unconfirmed odometer values before launch.';
            }
            if (! config('services.meta.pixel_enabled') || ! config('services.meta.capi_enabled')) {
                $errors[] = 'META_PIXEL_ENABLED and META_CAPI_ENABLED must both be enabled with approved credentials before launch.';
            }
        }
        if (! preg_match('~\Ahttps://usebasin\.com/f/[a-f0-9]+\z~', (string) config('services.usebasin.endpoint'))) {
            $errors[] = 'USEBASIN_FORM_ENDPOINT is missing or invalid.';
        }
        if (config('services.meta.pixel_enabled') || config('services.meta.capi_enabled')) {
            if (! preg_match('/\A[0-9]+\z/', (string) config('services.meta.pixel_id'))) {
                $errors[] = 'META_PIXEL_ID must contain only digits when Meta is enabled.';
            }
        }
        if (config('services.meta.capi_enabled')) {
            if (blank(config('services.meta.capi_access_token'))) {
                $errors[] = 'META_CAPI_ACCESS_TOKEN is required when CAPI is enabled.';
            }
            if (! preg_match('/\Av[0-9]+\.0\z/', (string) config('services.meta.graph_api_version'))) {
                $errors[] = 'META_CAPI_API_VERSION is invalid.';
            }
        }
        if ($this->laravel->environment('production') && filled(config('services.meta.capi_test_event_code'))) {
            $errors[] = 'META_CAPI_TEST_EVENT_CODE must be empty in production; use an approved test dataset in staging.';
        }
        $siteFields = ['name', 'short_name', 'tagline', 'domain', 'address', 'city', 'state', 'zip', 'country', 'phone', 'phone_tel', 'email', 'maps_url', 'maps_embed_url'];
        foreach ($siteFields as $field) {
            if (blank(config('site.'.$field))) {
                $errors[] = 'SITE_'.strtoupper($field).' is required.';
            }
            foreach (config('site.retired_identity_terms', []) as $term) {
                if ($term !== '' && stripos((string) config('site.'.$field), $term) !== false) {
                    $errors[] = 'SITE_'.strtoupper($field).' contains a retired dealership identity. Review approved site configuration.';
                    break;
                }
            }
            foreach (config('site.retired_identity_values.'.$field, []) as $value) {
                if (strcasecmp(trim((string) config('site.'.$field)), $value) === 0) {
                    $errors[] = 'SITE_'.strtoupper($field).' contains a retired dealership identity. Review approved site configuration.';
                    break;
                }
            }
        }
        $domain = (string) config('site.domain');
        if (! filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || ! str_contains($domain, '.') || str_ends_with($domain, '.')) {
            $errors[] = 'SITE_DOMAIN must be a hostname without a scheme, path or port.';
        } elseif (strcasecmp((string) parse_url((string) config('app.url'), PHP_URL_HOST), $domain) !== 0) {
            $errors[] = 'SITE_DOMAIN must match the APP_URL hostname.';
        }
        foreach (['maps_url', 'maps_embed_url'] as $field) {
            $url = (string) config('site.'.$field);
            $isGoogleMaps = parse_url($url, PHP_URL_HOST) === 'www.google.com'
                && str_starts_with((string) parse_url($url, PHP_URL_PATH), '/maps');
            $isMapsShortLink = $field === 'maps_url' && parse_url($url, PHP_URL_HOST) === 'maps.app.goo.gl'
                && preg_match('~^/[A-Za-z0-9]+$~', (string) parse_url($url, PHP_URL_PATH));
            if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || (! $isGoogleMaps && ! $isMapsShortLink)) {
                $errors[] = 'SITE_'.strtoupper($field).' must be an HTTPS Google Maps URL.';
            }
        }
        foreach ($errors as $error) {
            $this->error($error);
        }
        if ($errors !== []) {
            return self::FAILURE;
        }
        $this->info('Integration configuration OK (no external requests made).');

        return self::SUCCESS;
    }
}
