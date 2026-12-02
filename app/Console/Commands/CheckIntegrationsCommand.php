<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class CheckIntegrationsCommand extends Command
{
    protected $signature = 'app:integrations:check';

    protected $description = 'Validate form and Meta configuration without network calls or exposing credentials.';

    public function handle(): int
    {
        $errors = [];
        if (! preg_match('~\Ahttps://usebasin\.com/f/[a-f0-9]+\z~', (string) config('services.usebasin.endpoint'))) {
            $errors[] = 'USEBASIN_FORM_ENDPOINT is missing or invalid.';
        }
        if ((config('services.meta.pixel_enabled') || config('services.meta.capi_enabled'))
            && ! preg_match('/\A[0-9]+\z/', (string) config('services.meta.pixel_id'))) {
            $errors[] = 'META_PIXEL_ID must contain only digits when Meta is enabled.';
        }
        if (config('services.meta.capi_enabled')) {
            if (blank(config('services.meta.capi_access_token'))) {
                $errors[] = 'META_CAPI_ACCESS_TOKEN is required when CAPI is enabled.';
            }
            if (! preg_match('/\Av[0-9]+\.0\z/', (string) config('services.meta.graph_api_version'))) {
                $errors[] = 'META_GRAPH_API_VERSION is invalid.';
            }
        }
        if ($this->laravel->environment('production') && filled(config('services.meta.capi_test_event_code'))) {
            $errors[] = 'META_CAPI_TEST_EVENT_CODE must be empty in production.';
        }
        foreach ($errors as $error) {
            $this->error($error);
        }
        if ($errors !== []) {
            return self::FAILURE;
        }
        $this->info('Form and Meta configuration OK (no external requests made).');

        return self::SUCCESS;
    }
}
