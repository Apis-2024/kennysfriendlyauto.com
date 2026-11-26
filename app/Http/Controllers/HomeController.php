<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\GoogleReview;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $featuredVehicles = Vehicle::query()
            ->with(['make', 'vehicleModel'])
            ->where('is_active', true)
            ->where('status', Vehicle::STATUS_AVAILABLE)
            ->orderByDesc('is_featured')
            ->latest()
            ->limit(6)
            ->get()
            ->map(static fn (Vehicle $vehicle): array => [
                'id' => $vehicle->id,
                'name' => $vehicle->name,
                'slug' => $vehicle->slug,
                'stock_number' => $vehicle->public_stock_number,
                'year' => $vehicle->year,
                'price' => $vehicle->formatted_price,
                'mileage' => $vehicle->public_mileage,
                'image' => $vehicle->main_image_url,
                'make' => $vehicle->make?->name,
                'model' => $vehicle->vehicleModel?->name,
                'image_large' => $vehicle->main_image_url,
                'image_medium' => $vehicle->main_image_medium_url,
                'image_thumb' => $vehicle->main_image_thumb_url,
            ])
            ->values();

        $vehicleCategories = Vehicle::query()
            ->where('is_active', true)
            ->where('status', Vehicle::STATUS_AVAILABLE)
            ->whereIn('body_type', ['sedan', 'suv', 'truck', 'coupe', 'hatchback', 'van', 'wagon', 'convertible'])
            ->selectRaw('body_type, COUNT(*) as vehicle_count')
            ->groupBy('body_type')
            ->orderByDesc('vehicle_count')
            ->limit(4)
            ->get()
            ->map(static fn (Vehicle $vehicle): array => [
                'type' => $vehicle->body_type,
                'count' => (int) $vehicle->vehicle_count,
            ])
            ->values();

        $reviews = GoogleReview::query()
            ->where('is_active', true)
            ->where('rating', '>=', 4)
            ->orderByDesc('published_at')
            ->orderBy('sort_order')
            ->limit(6)
            ->get()
            ->map(static fn (GoogleReview $review): array => [
                'id' => $review->id,
                'author_name' => $review->author_name,
                'author_url' => $review->author_url,
                'author_photo_url' => $review->author_photo_url,
                'rating' => $review->rating,
                'text' => $review->text,
                'date' => $review->published_at?->format('M d, Y') ?? $review->relative_time_description,
            ])
            ->values();

        return Inertia::render('Home', [
            'featuredVehicles' => $featuredVehicles,
            'vehicleCategories' => $vehicleCategories,
            'reviews' => $reviews,
        ]);
    }
}
