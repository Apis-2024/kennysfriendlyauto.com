<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Lead\StoreVehicleInquiryRequest;
use App\Models\Vehicle;
use App\Services\Lead\LeadSubmissionService;
use App\Services\Lead\VehicleLeadService;
use App\Support\LeadFormType;
use App\Support\PublicVehicleCopy;
use App\Support\VehicleDescriptionSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class VehicleController extends Controller
{
    public function show(Request $request, Vehicle $vehicle): Response
    {
        $catalogPreview = $request->attributes->getBoolean('catalog_preview');
        if ($catalogPreview) {
            abort_unless(str_starts_with((string) $vehicle->stock_number, (string) config('inventory.preview.stock_prefix')), 404);
        } else {
            abort_unless($vehicle->is_active, 404);
            abort_unless($vehicle->status === Vehicle::STATUS_AVAILABLE, 404);
        }

        $vehicle->load(['make', 'vehicleModel', 'images']);

        $relatedVehicles = Vehicle::query()
            ->with(['make', 'vehicleModel'])
            ->where('id', '!=', $vehicle->id)
            ->where('vehicle_make_id', $vehicle->vehicle_make_id)
            ->where('is_active', true)
            ->where('status', Vehicle::STATUS_AVAILABLE)
            ->when($catalogPreview, static fn ($query) => $query->whereRaw('1 = 0'))
            ->limit(3)
            ->get()
            ->map(static fn (Vehicle $relatedVehicle): array => [
                'id' => $relatedVehicle->id,
                'name' => $relatedVehicle->name,
                'slug' => $relatedVehicle->slug,
                'stock_number' => $relatedVehicle->stock_number,
                'year' => $relatedVehicle->year,
                'price' => $relatedVehicle->formatted_price,
                'mileage' => $relatedVehicle->formatted_mileage,
                'image' => $relatedVehicle->main_image_url,
            ]);

        return Inertia::render('Inventory/Show', [
            'catalogPreview' => $catalogPreview,
            'vehicle' => [
                'id' => $vehicle->id,
                'name' => $vehicle->name,
                'slug' => $vehicle->slug,
                'stock_number' => $vehicle->stock_number,
                'is_demo' => str_starts_with((string) $vehicle->stock_number, 'MS-DEMO-'),
                'year' => $vehicle->year,
                'price' => $vehicle->formatted_price,
                'raw_price' => $vehicle->price_on_request ? null : $vehicle->price,
                'price_on_request' => $vehicle->price_on_request,
                'mileage' => $vehicle->formatted_mileage,
                'condition' => $vehicle->condition,
                'body_type' => $vehicle->body_type,
                'transmission' => $vehicle->transmission,
                'drivetrain' => $vehicle->drivetrain,
                'engine' => $vehicle->engine,
                'fuel_type' => $vehicle->fuel_type,
                'exterior_color' => $vehicle->exterior_color,
                'interior_color' => $vehicle->interior_color,
                'short_description' => $this->publicVehicleCopy($vehicle->short_description, $vehicle->name),
                'description' => $this->publicVehicleCopy($vehicle->description, $vehicle->name),
                'description_html' => VehicleDescriptionSanitizer::sanitize($this->publicVehicleCopy($vehicle->description, $vehicle->name)),
                'seo_title' => $this->publicVehicleCopy($vehicle->seo_title, $vehicle->name) ?: $vehicle->name.' for Sale in '.config('site.city').', '.config('site.state'),
                'seo_description' => $this->publicVehicleCopy($vehicle->seo_description, $vehicle->name) ?: sprintf(
                    '%s available from %s in %s, %s. View pricing, mileage, and available specifications.',
                    $vehicle->name,
                    config('site.short_name'),
                    config('site.city'),
                    config('site.state'),
                ),
                'features' => collect($vehicle->features ?? [])->filter(static fn ($feature): bool => ! PublicVehicleCopy::restricted(is_string($feature) ? $feature : json_encode($feature)))->values()->all(),
                'main_image' => $vehicle->main_image_url,
                'make' => $vehicle->make?->name,
                'model' => $vehicle->vehicleModel?->name,
                'images' => $vehicle->images
                    ->map(fn ($image): array => [
                        'url' => $image->url,
                        'alt' => PublicVehicleCopy::clean($image->alt) ?: $vehicle->name,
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

        if (str_contains($copy, 'with verified inventory details and dealer inspection.')) {
            return sprintf('Pre-owned %s listed by %s in %s, %s.', $vehicleName, config('site.short_name'), config('site.city'), config('site.state'));
        }

        $previousDealerText = '/(?:Msm Auto|msmauto\.com|Binghamton|Conklin Road|Southern York Motors|Marick Auto Sales|Delmar Auto Sale Inc\.?|Salisbury,?\s+MD|Meriden,?\s+CT|Delmar,?\s+MD)/i';
        if (preg_match($previousDealerText, strip_tags($copy)) !== 1) {
            return PublicVehicleCopy::clean($copy);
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
                'stock_number' => $vehicle->stock_number,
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
