<?php

declare(strict_types=1);

namespace App\Services\Meta;

use App\Support\PrivacyConsent;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class MetaCapiService
{
    private ?array $lastResponse = null;

    public function lastResponse(): ?array
    {
        return $this->lastResponse;
    }

    public function sendLead(
        Request $request,
        string $eventId,
        string $formType,
        array $leadData = [],
    ): MetaDeliveryStatus {

        if (! PrivacyConsent::allowsMarketing($request)) {
            Log::info('Meta CAPI skipped: marketing consent was not granted.');

            return MetaDeliveryStatus::ConsentRequired;
        }

        if (($leadData['preferred_contact_language'] ?? null) !== 'English') {
            Log::info('Meta CAPI skipped: preferred contact language is not English.');

            return MetaDeliveryStatus::LanguageExcluded;
        }

        return $this->deliver($this->leadPayload($request, $eventId, $formType, $leadData));
    }

    public function leadPayload(Request $request, string $eventId, string $formType, array $leadData = []): array
    {
        $userData = array_filter([
            'client_ip_address' => $request->ip(),
            'client_user_agent' => $request->userAgent(),
            'external_id' => isset($leadData['external_id']) && is_string($leadData['external_id']) && $leadData['external_id'] !== ''
                ? [hash('sha256', $leadData['external_id'])] : null,
            'em' => $this->hashEmail($leadData['email'] ?? null),
            'ph' => $this->hashPhone($leadData['phone'] ?? null),
            'fn' => $this->hashName($leadData['first_name'] ?? null),
            'ln' => $this->hashName($leadData['last_name'] ?? null),
            'fbp' => $this->metaCookie($request->cookie('_fbp')),
            'fbc' => $this->metaCookie($request->cookie('_fbc')) ?: $this->fbcFromClickId($request->query('fbclid')),
        ]);

        $contentId = filled($leadData['stock_number'] ?? null) ? $leadData['stock_number'] : ($leadData['vehicle_id'] ?? null);
        $customData = array_filter([
            'content_ids' => $contentId !== null ? [(string) $contentId] : null,
            'content_type' => $contentId !== null ? 'product' : null,
            'form_type' => $formType,
            'lead_type' => $leadData['lead_type'] ?? ($formType === 'vehicle_inquiry' ? 'quote' : 'form'),
            'content_name' => $leadData['content_name'] ?? null,
            'content_category' => $formType,
            'vehicle_id' => $leadData['vehicle_id'] ?? null,
            'stock_number' => $leadData['stock_number'] ?? null,
            'source' => $leadData['source'] ?? null,
            'page_type' => $leadData['page_type'] ?? null,
            'currency' => $leadData['currency'] ?? null,
            'value' => isset($leadData['value']) ? (float) $leadData['value'] : null,
            'utm_source' => $request->cookie('utm_source'),
            'utm_medium' => $request->cookie('utm_medium'),
            'utm_campaign' => $request->cookie('utm_campaign'),
            'utm_content' => $request->cookie('utm_content'),
            'utm_term' => $request->cookie('utm_term'),
        ], static fn ($value) => $value !== null && $value !== '');

        $payload = [
            'data' => [
                [
                    'event_name' => 'Lead',
                    'event_time' => time(),
                    'event_id' => $eventId,
                    'action_source' => 'website',
                    'event_source_url' => $this->cleanEventSourceUrl($leadData['event_source_url'] ?? ($request->headers->get('referer') ?: $request->fullUrl())),
                    'user_data' => $userData,
                    'custom_data' => $customData,
                ],
            ],
        ];

        return $payload;
    }

    public function deliver(array $payload): MetaDeliveryStatus
    {
        $this->lastResponse = null;
        $eventId = $payload['data'][0]['event_id'];
        $formType = $payload['data'][0]['custom_data']['form_type'];
        if (! config('services.meta.capi_enabled')) {
            return MetaDeliveryStatus::Disabled;
        }

        $pixelId = config('services.meta.pixel_id');
        $accessToken = config('services.meta.capi_access_token');
        $graphApiVersion = config('services.meta.graph_api_version', 'v25.0');

        if (! is_string($pixelId) || ! preg_match('/\A[0-9]+\z/', $pixelId)
            || ! is_string($accessToken) || trim($accessToken) === ''
            || ! is_string($graphApiVersion) || ! preg_match('/\Av[0-9]+\.0\z/', $graphApiVersion)) {
            Log::warning('Meta CAPI skipped: required configuration is missing or invalid.');

            return MetaDeliveryStatus::InvalidConfiguration;
        }

        if (app()->environment('production') && filled(config('services.meta.capi_test_event_code'))) {
            Log::warning('Meta CAPI test code is forbidden in production.');

            return MetaDeliveryStatus::InvalidConfiguration;
        }

        if (($payload['data'][0]['event_time'] ?? 0) < time() - 604800) {
            return MetaDeliveryStatus::Rejected;
        }

        $testEventCode = config('services.meta.capi_test_event_code');

        if (is_string($testEventCode) && $testEventCode !== '') {
            $payload['test_event_code'] = $testEventCode;
        }

        try {
            $response = Http::withToken($accessToken)->connectTimeout(1)->timeout(2)
                ->retry(3, 100, static fn (\Exception $exception, PendingRequest $pending): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && ($exception->response->serverError() || $exception->response->status() === 429)), throw: false)
                ->post(sprintf('https://graph.facebook.com/%s/%s/events', $graphApiVersion, $pixelId), $payload);
            if (! $response->successful() || $response->json('events_received') !== 1) {
                Log::warning('Meta CAPI request failed', ['status' => $response->status(), 'form_type' => $formType, 'event_id' => $eventId]);

                return MetaDeliveryStatus::Rejected;
            }

            $metaResponse = $response->json();
            $this->lastResponse = array_intersect_key($metaResponse, array_flip(['events_received', 'messages', 'fbtrace_id']));

            return MetaDeliveryStatus::Accepted;
        } catch (\Throwable $exception) {
            Log::warning('Meta CAPI request unavailable', ['exception' => $exception::class, 'form_type' => $formType, 'event_id' => $eventId]);

            return MetaDeliveryStatus::Unavailable;
        }
    }

    private function hashEmail(mixed $email): ?array
    {
        if (! is_string($email) || trim($email) === '') {
            return null;
        }

        return [
            hash('sha256', strtolower(trim($email))),
        ];
    }

    private function cleanEventSourceUrl(mixed $url): string
    {
        if (! is_string($url)) {
            return '';
        }

        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return $parts['scheme'].'://'.$parts['host']
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .($parts['path'] ?? '/');
    }

    private function hashPhone(mixed $phone): ?array
    {
        if (! is_string($phone) || trim($phone) === '') {
            return null;
        }

        $normalized = preg_replace('/\D+/', '', $phone);

        if (! is_string($normalized) || $normalized === '') {
            return null;
        }
        if (str_starts_with(trim($phone), '00')) {
            $normalized = substr($normalized, 2);
        }
        if (strlen($normalized) === 10 && ! str_starts_with(trim($phone), '+') && ! str_starts_with(trim($phone), '00')) {
            $normalized = '1'.$normalized;
        }

        return [
            hash('sha256', $normalized),
        ];
    }

    private function hashName(mixed $name): ?string
    {
        if (! is_string($name) || trim($name) === '') {
            return null;
        }

        return hash('sha256', mb_strtolower(preg_replace('/[\s\p{P}\p{S}\d]+/u', '', trim($name))));
    }

    private function metaCookie(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\Afb\.[0-9]+\.[0-9]+\.[A-Za-z0-9_-]{1,255}\z/', $value) ? $value : null;
    }

    private function fbcFromClickId(mixed $clickId): ?string
    {
        if (! is_string($clickId) || $clickId === '' || strlen($clickId) > 255 || ! preg_match('/\A[A-Za-z0-9_-]+\z/', $clickId)) {
            return null;
        }

        return sprintf('fb.1.%d.%s', (int) (microtime(true) * 1000), $clickId);
    }
}
