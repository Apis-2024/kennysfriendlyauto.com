<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Lead\StoreContactLeadRequest;
use App\Models\Vehicle;
use App\Services\Lead\ContactLeadFormTypeResolver;
use App\Services\Lead\ContactLeadService;
use App\Services\Lead\LeadSubmissionService;
use App\Support\LeadFormType;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class ContactController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Contact');
    }

    public function store(
        StoreContactLeadRequest $request,
        ContactLeadService $contactLeadService,
        ContactLeadFormTypeResolver $formTypeResolver,
        LeadSubmissionService $submissions
    ): RedirectResponse {
        $validated = $request->validated();
        $vehicle = isset($validated['vehicle_id']) ? Vehicle::query()->with(['make', 'vehicleModel'])->where('is_active', true)->where('status', Vehicle::STATUS_AVAILABLE)->find($validated['vehicle_id']) : null;
        if (isset($validated['vehicle_id']) && ! $vehicle) {
            abort(404);
        }
        if ($vehicle) {
            $validated['vehicle_name'] = $vehicle->name;
            $validated['vehicle_year'] = $vehicle->year;
            $validated['vehicle_make'] = $vehicle->make?->name;
            $validated['vehicle_model'] = $vehicle->vehicleModel?->name;
            $validated['stock_number'] = $vehicle->public_stock_number;
            $validated['vin'] = $vehicle->vin;
            $validated['vehicle_url'] = url('/inventory/'.$vehicle->slug);
            $validated['subject'] = 'Vehicle inquiry: '.$vehicle->name;
        }

        $formType = $vehicle ? LeadFormType::VEHICLE_INQUIRY : $formTypeResolver->resolve($validated['subject'] ?? null);
        $pagePath = parse_url((string) $request->headers->get('referer'), PHP_URL_PATH) ?: $request->path();

        $metaEvent = $submissions->accept($request, $validated, $formType, fn () => $contactLeadService->create($validated), [
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'subject' => $validated['subject'] ?? null,
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'] ?? null,
            'source' => $validated['source'] ?? 'contact',
            'page_type' => $vehicle ? 'vehicle_detail' : ($pagePath === '/' ? 'home' : 'contact'),
            'vehicle_id' => $vehicle?->id,
            'content_name' => $vehicle?->name,
            'stock_number' => $vehicle?->public_stock_number,
            'value' => $vehicle?->price_on_request ? null : $vehicle?->price,
            'currency' => $vehicle ? 'USD' : null,
            'event_source_url' => $validated['vehicle_url'] ?? $request->headers->get('referer'),
        ]);

        return back()->with([
            'success' => 'Your message has been sent. Our team will contact you soon.',
            'meta_event' => $metaEvent,
        ]);
    }
}
