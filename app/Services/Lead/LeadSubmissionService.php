<?php

declare(strict_types=1);

namespace App\Services\Lead;

use App\Models\Lead;
use App\Models\LeadSubmission;
use App\Services\Meta\MetaCapiService;
use App\Services\Meta\MetaDeliveryStatus;
use App\Support\LeadFormType;
use App\Support\PrivacyConsent;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class LeadSubmissionService
{
    public function __construct(private UseBasinService $basin, private LeadTrackingService $tracking, private LeadNotificationService $notifications, private MetaCapiService $capi) {}

    public static function ownerHash(Request $request): string
    {
        return hash_hmac('sha256', $request->session()->getId(), (string) config('app.key'));
    }

    /** @param Closure(): Lead $create */
    public function accept(Request $request, array $data, string $formType, Closure $create, array $trackingData = []): array
    {
        $id = $data['submission_id'];
        $fingerprint = hash_hmac('sha256', json_encode([$request->path(), $data], JSON_THROW_ON_ERROR), (string) config('app.key'));

        try {
            return Cache::lock('lead-submission:'.$id, 45)->block(2, function () use ($request, $data, $formType, $create, $trackingData, $id, $fingerprint): array {
                $submission = DB::transaction(function () use ($request, $id, $fingerprint, $create): LeadSubmission {
                    $submission = LeadSubmission::query()->firstOrCreate(['submission_id' => $id], [
                        'owner_hash' => self::ownerHash($request),
                        'payload_hash' => $fingerprint,
                    ]);
                    if (! hash_equals($submission->owner_hash, self::ownerHash($request)) || ! hash_equals($submission->payload_hash, $fingerprint)) {
                        throw ValidationException::withMessages(['submission' => 'This request has changed. Please reopen the form to send a new request.']);
                    }
                    if (! $submission->lead_id) {
                        $submission->update(['lead_id' => $create()->id]);
                    }

                    return $submission;
                });

                if ($submission->status === 'accepted') {
                    $this->deliverMeta($request, $submission);

                    return $this->receiptEvent($request, $submission);
                }
                if (in_array($submission->status, ['sending', 'unknown'], true)) {
                    throw ValidationException::withMessages(['submission' => 'Your request is saved, but delivery could not be confirmed. Please call our team before submitting again.']);
                }

                // Persist the uncertain state before the network call to make crash/retry safe.
                $submission->update(['status' => 'sending']);
                $lead = Lead::query()->findOrFail($submission->lead_id);
                $payload = array_diff_key($data, array_flip(['submission_id', 'website']));
                $payload = [...$payload, ...($lead->payload ?? []), 'form_type' => $formType, 'event_id' => $id];
                if (PrivacyConsent::allowsMarketing($request)) {
                    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', '_fbp', '_fbc'] as $key) {
                        $payload[ltrim($key, '_')] = $request->cookie($key);
                    }
                }
                $result = $this->basin->submit($payload);
                if ($result !== 'accepted') {
                    $submission->update(['status' => $result]);
                    throw ValidationException::withMessages(['submission' => $result === 'unknown'
                        ? 'Your request is saved, but delivery could not be confirmed. Please call our team before submitting again.'
                        : 'We could not deliver your request. Your details are preserved; please try again or call our team.']);
                }

                $leadData = [
                    ...$data,
                    ...$trackingData,
                    // Matching uses the persisted record, never arbitrary receipt/customer fields.
                    'email' => $lead->email,
                    'phone' => $lead->phone,
                    'first_name' => $lead->first_name,
                    'last_name' => $lead->last_name,
                    'external_id' => 'lead:'.$lead->id,
                    'event_id' => $id,
                    'vehicle_id' => $lead->vehicle_id,
                ];
                $event = $this->tracking->event($request, $id, $formType, $leadData);
                $submission->update([
                    'status' => 'accepted',
                    'meta_event' => $event,
                    'capi_payload' => ($event['meta_language_eligible'] ?? false) && ($event['marketing_consent_at_event'] ?? false)
                        ? $this->capi->leadPayload($request, $id, $formType, [...$leadData, 'content_name' => $leadData['content_name'] ?? LeadFormType::label($formType)]) : null,
                ]);
                $this->deliverMeta($request, $submission);
                $this->notifications->send($formType, $payload);

                return $this->receiptEvent($request, $submission);
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['submission' => 'This request is already being processed. Please wait.']);
        }
    }

    public function deliverMeta(Request $request, LeadSubmission $submission): void
    {
        try {
            $lock = Cache::lock('lead-capi:'.$submission->submission_id, 30);
            if (! $lock->get()) {
                return;
            }
            try {
                $submission->refresh();
                if ($submission->status === 'accepted' && ! $submission->capi_sent_at
                    && $this->metaLanguageEligible($submission)
                    && ($submission->meta_event['marketing_consent_at_event'] ?? false)
                    && PrivacyConsent::allowsMarketing($request) && $submission->capi_payload) {
                    if ($this->capi->deliver($submission->capi_payload) === MetaDeliveryStatus::Accepted) {
                        $metaEvent = $submission->meta_event ?? [];
                        $metaEvent['capi_response'] = $this->capi->lastResponse();
                        $submission->update(['capi_sent_at' => now(), 'meta_event' => $metaEvent]);
                    }
                }
            } finally {
                $lock->release();
            }
        } catch (\Throwable $exception) {
            Log::warning('Lead tracking unavailable.', ['event_id' => $submission->submission_id, 'exception' => $exception::class]);
        }
    }

    private function receiptEvent(Request $request, LeadSubmission $submission): array
    {
        $event = $submission->meta_event ?? [];
        $event['meta_language_eligible'] = $this->metaLanguageEligible($submission);
        if ($event['meta_language_eligible'] && ($event['marketing_consent_at_event'] ?? false)
            && PrivacyConsent::allowsMarketing($request)) {
            $submission->loadMissing('lead');
            if ($submission->lead) {
                $userData = $submission->capi_payload['data'][0]['user_data'] ?? [];
                $event['receipt_data'] = [
                    'email' => $submission->lead->email ?? '',
                    'phone' => $submission->lead->phone ?? '',
                    'first_name' => $submission->lead->first_name ?? '',
                    'last_name' => $submission->lead->last_name ?? '',
                    'external_id' => 'lead:'.$submission->lead->id,
                    'fbp' => $userData['fbp'] ?? '',
                    'fbc' => $userData['fbc'] ?? '',
                    'content_id' => $event['custom_data']['content_ids'][0] ?? '',
                    'currency' => 'USD',
                    'price' => $event['custom_data']['value'] ?? null,
                    'test_event_code' => '',
                ];
            }
        }

        return $event;
    }

    private function metaLanguageEligible(LeadSubmission $submission): bool
    {
        $submission->loadMissing('lead');
        $event = $submission->meta_event ?? [];
        if (array_key_exists('meta_language_eligible', $event)) {
            return $event['meta_language_eligible'] === true;
        }
        $payload = $submission->lead?->payload ?? [];

        return ($payload['preferred_contact_language'] ?? null) === 'English';
    }
}
