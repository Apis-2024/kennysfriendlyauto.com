<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Lead\StoreVehicleInquiryRequest;
use App\Models\Vehicle;
use App\Services\Lead\LeadSubmissionService;
use App\Services\Lead\VehicleLeadService;
use App\Support\LeadFormType;
use App\Support\PublicVehicleContent;
use App\Support\VehicleDescriptionSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class VehicleController extends Controller
{
    public function show(Vehicle $vehicle): Response
    {
        abort_unless($vehicle->is_active, 404);
        abort_unless($vehicle->status === Vehicle::STATUS_AVAILABLE, 404);

        $vehicle->load(['make', 'vehicleModel', 'images']);

        $description = $this->publicVehicleCopy($vehicle->description, $vehicle->name);
        $descriptionHtml = VehicleDescriptionSanitizer::sanitize($description);
        $descriptionText = Str::squish(html_entity_decode(preg_replace('/<[^>]+>/', ' ', $descriptionHtml) ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $descriptionText = preg_replace('/\battached\s*Carfax([a-z]+)/i', 'attached Carfax $1', $descriptionText) ?? $descriptionText;
        $descriptionSentences = preg_split(
            '/(?<=[.!?])\s+(?=(?:[-–—]\s*)?[A-Z])/u',
            $descriptionText,
            -1,
            PREG_SPLIT_NO_EMPTY,
        ) ?: [$descriptionText];
        $descriptionPreviewSentences = array_slice($descriptionSentences, 0, 2);
        $descriptionPreview = implode(' ', $descriptionPreviewSentences);
        $descriptionIsTruncated = count($descriptionSentences) > count($descriptionPreviewSentences) || Str::length($descriptionPreview) > 450;
        $descriptionPreview = Str::limit($descriptionPreview, 450, '');
        if ($descriptionIsTruncated) {
            $descriptionPreview = rtrim($descriptionPreview, " \t\n\r\0\x0B.").'…';
        }

        $relatedVehicles = Vehicle::query()
            ->with(['make', 'vehicleModel'])
            ->where('id', '!=', $vehicle->id)
            ->where('vehicle_make_id', $vehicle->vehicle_make_id)
            ->where('is_active', true)
            ->where('status', Vehicle::STATUS_AVAILABLE)
            ->limit(3)
            ->get()
            ->map(static fn (Vehicle $relatedVehicle): array => [
                'id' => $relatedVehicle->id,
                'name' => $relatedVehicle->name,
                'slug' => $relatedVehicle->slug,
                'stock_number' => $relatedVehicle->public_stock_number,
                'year' => $relatedVehicle->year,
                'price' => $relatedVehicle->formatted_price,
                'mileage' => $relatedVehicle->public_mileage,
                'image' => $relatedVehicle->main_image_url,
            ]);

        return Inertia::render('Inventory/Show', [
            'vehicle' => [
                'id' => $vehicle->id,
                'name' => $vehicle->name,
                'slug' => $vehicle->slug,
                'stock_number' => $vehicle->public_stock_number,
                'year' => $vehicle->year,
                'price' => $vehicle->formatted_price,
                'raw_price' => $vehicle->price_on_request ? null : $vehicle->price,
                'mileage' => $vehicle->public_mileage,
                'condition' => $vehicle->condition,
                'body_type' => $vehicle->body_type,
                'transmission' => $vehicle->transmission,
                'drivetrain' => $vehicle->drivetrain,
                'engine' => $vehicle->engine,
                'fuel_type' => $vehicle->fuel_type,
                'exterior_color' => $vehicle->exterior_color,
                'interior_color' => $vehicle->interior_color,
                'short_description' => $this->publicVehicleCopy($vehicle->short_description, $vehicle->name),
                'description' => $description,
                'description_html' => $descriptionHtml,
                'description_preview' => $descriptionPreview,
                'description_is_truncated' => $descriptionIsTruncated,
                'seo_title' => $this->publicVehicleCopy($vehicle->seo_title, $vehicle->name) ?: $vehicle->name.' for Sale in '.config('site.city').', '.config('site.state'),
                'seo_description' => $this->publicVehicleCopy($vehicle->seo_description, $vehicle->name) ?: sprintf(
                    '%s available from %s in %s, %s. View pricing, mileage, and available specifications.',
                    $vehicle->name,
                    config('site.short_name'),
                    config('site.city'),
                    config('site.state'),
                ),
                'features' => collect($vehicle->features ?? [])->filter(static fn ($feature): bool => ! PublicVehicleContent::isRestricted(json_encode($feature, JSON_UNESCAPED_UNICODE)))->values()->all(),
                'main_image' => $vehicle->main_image_url,
                'main_image_thumb' => $vehicle->main_image_thumb_url,
                'main_image_medium' => $vehicle->main_image_medium_url,
                'make' => $vehicle->make?->name,
                'model' => $vehicle->vehicleModel?->name,
                'images' => $vehicle->images
                    ->map(static fn ($image): array => [
                        'url' => $image->url,
                        'thumb_url' => $image->thumb_url,
                        'medium_url' => $image->medium_url,
                        'alt' => PublicVehicleContent::clean($image->alt) ?: $vehicle->name,
                        'sort_order' => $image->sort_order,
                        'is_main' => $image->is_main,
                    ])
                    ->values(),
            ],
            'relatedVehicles' => $relatedVehicles,
        ]);
    }

    private function publicVehicleCopy(?string $copy, string $vehicleName): ?string
    {
        if ($copy === null || $copy === '') {
            return $copy;
        }

        $copy = PublicVehicleContent::clean($copy);
        if ($copy === null) {
            return null;
        }

        if (str_contains($copy, 'with verified inventory details and dealer inspection.')) {
            return sprintf('Pre-owned %s listed by %s in %s, %s.', $vehicleName, config('site.short_name'), config('site.city'), config('site.state'));
        }

        $previousDealerText = '/(?:Msm Auto(?: LLC)?|Binghamton,?\s+NY|Marick Auto Sales|Delmar Auto Sale Inc\.?|Salisbury,?\s+MD|Meriden,?\s+CT|Delmar,?\s+MD)/i';
        $plainCopy = strip_tags($copy);
        $hasRetiredIdentity = collect(config('site.retired_identity_terms', []))
            ->contains(fn (string $term): bool => $term !== '' && stripos($plainCopy, $term) !== false);
        if (! $hasRetiredIdentity && preg_match($previousDealerText, $plainCopy) !== 1) {
            return $copy;
        }

        if (preg_match('/<(?:p|div|h[1-6]|ul|ol|li|a|strong|em|br|blockquote|table|thead|tbody|tr|th|td)\b[^>]*>/i', $copy) === 1) {
            return sprintf(
                '<p>This %s is listed in the current inventory at %s in %s, %s.</p><p>Contact our sales team for current availability and vehicle details.</p>',
                e($vehicleName),
                e(config('site.short_name')),
                e(config('site.city')),
                e(config('site.state')),
            );
        }

        return null;
    }

    public function inquiry(
        StoreVehicleInquiryRequest $request,
        Vehicle $vehicle,
        VehicleLeadService $vehicleLeadService,
        LeadSubmissionService $submissions,
    ): RedirectResponse {
        abort_unless($vehicle->is_active, 404);
        abort_unless($vehicle->status === Vehicle::STATUS_AVAILABLE, 404);

        $validated = $request->validated();

        $metaEvent = $submissions->accept($request, $validated, LeadFormType::VEHICLE_INQUIRY,
            fn () => $vehicleLeadService->createFromVehicle($vehicle, $validated), [
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'vehicle_id' => $vehicle->id,
                'stock_number' => $vehicle->public_stock_number,
                'content_name' => $vehicle->name,
                'value' => $vehicle->price_on_request ? null : $vehicle->price,
                'currency' => 'USD',
            ]);

        return back()->with([
            'success' => 'Your request has been sent. Our sales team will contact you soon.',
            'meta_event' => $metaEvent,
        ]);
    }
}
