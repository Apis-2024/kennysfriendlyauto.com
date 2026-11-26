<?php

declare(strict_types=1);

namespace App\Services\Lead;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class UseBasinService
{
    /** No automatic retry: a timeout may mean the provider already accepted the lead. */
    public function submit(array $payload): string
    {
        $endpoint = config('services.usebasin.endpoint');
        if (! is_string($endpoint) || ! preg_match('~\Ahttps://usebasin\.com/f/[a-f0-9]+\z~', $endpoint)) {
            Log::warning('UseBasin configuration is missing or invalid.');

            return 'rejected';
        }

        try {
            $response = Http::acceptJson()->asJson()->connectTimeout(3)->timeout(10)
                ->withoutRedirecting()->post($endpoint, $payload);
            if ($response->successful() && $response->json('success') === true) {
                return 'accepted';
            }

            Log::warning('UseBasin did not confirm acceptance.', ['status' => $response->status()]);

            return $response->clientError() || $response->json('success') === false ? 'rejected' : 'unknown';
        } catch (ConnectionException) {
            Log::warning('UseBasin connection failed; delivery result is unknown.');

            return 'unknown';
        }
    }
}
