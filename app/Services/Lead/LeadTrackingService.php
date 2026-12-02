<?php

declare(strict_types=1);

namespace App\Services\Lead;

use App\Services\Meta\MetaCapiService;
use App\Support\LeadFormType;
use App\Support\PrivacyConsent;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final readonly class LeadTrackingService
{
    public function __construct(
        private MetaCapiService $metaCapiService,
    ) {}

    public function track(Request $request, string $formType, array $leadData = []): array
    {
        $eventId = $leadData['event_id'] ?? (string) Str::uuid();

        $this->metaCapiService->sendLead(
            request: $request,
            eventId: $eventId,
            formType: $formType,
            leadData: [
                ...$leadData,
                'content_name' => $leadData['content_name'] ?? LeadFormType::label($formType),
            ],
        );

        return $this->event($request, $eventId, $formType, $leadData);
    }

    public function event(Request $request, string $eventId, string $formType, array $leadData = []): array
    {
        $contentId = filled($leadData['stock_number'] ?? null) ? $leadData['stock_number'] : ($leadData['vehicle_id'] ?? null);

        return [
            'custom_data' => array_filter([
                'content_ids' => $contentId !== null ? [(string) $contentId] : null,
                'content_type' => $contentId !== null ? 'product' : null,
                'content_name' => $leadData['content_name'] ?? null,
                'value' => isset($leadData['value']) ? (float) $leadData['value'] : null,
                'currency' => $leadData['currency'] ?? null,
            ], static fn ($value) => $value !== null),
            'event_name' => 'Lead',
            'event_id' => $eventId,
            'meta_language_eligible' => ($leadData['preferred_contact_language'] ?? null) === 'English',
            'marketing_consent_at_event' => PrivacyConsent::allowsMarketing($request),
            'form_type' => $formType,
            'lead_type' => $leadData['lead_type'] ?? ($formType === 'vehicle_inquiry' ? 'quote' : 'form'),
            'source' => $leadData['source'] ?? 'contact',
            'vehicle_id' => $leadData['vehicle_id'] ?? null,
            'vehicle_name' => $leadData['content_name'] ?? null,
            'page_type' => $leadData['page_type'] ?? null,
        ];
    }
}
