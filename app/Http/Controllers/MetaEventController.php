<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MetaLeadRequest;
use App\Models\LeadSubmission;
use App\Services\Lead\LeadSubmissionService;
use Illuminate\Http\JsonResponse;

final class MetaEventController extends Controller
{
    /** Confirm or retry only the immutable payload of an accepted, owned lead. */
    public function receipt(MetaLeadRequest $request, LeadSubmissionService $submissions): JsonResponse
    {
        $submission = LeadSubmission::query()->where('submission_id', $request->validated('event_id'))
            ->where('owner_hash', LeadSubmissionService::ownerHash($request))
            ->where('status', 'accepted')->first();
        abort_unless($submission, 404);
        $submissions->deliverMeta($request, $submission);
        $submission->refresh();
        $metaResponse = $submission->meta_event['capi_response'] ?? null;

        if ($submission->capi_sent_at !== null && is_array($metaResponse)) {
            return response()->json($metaResponse)->header('Cache-Control', 'no-store');
        }

        return response()->json(['accepted' => true, 'event_id' => $submission->submission_id, 'delivered' => $submission->capi_sent_at !== null])
            ->header('Cache-Control', 'no-store');
    }
}
