<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\Google\GoogleReviewsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public function __invoke(Request $request, GoogleReviewsService $googleReviews): Response
    {
        $catalogPreview = $request->attributes->getBoolean('catalog_preview');
        if (! $catalogPreview
            && app()->environment('local')
            && (bool) config('inventory.preview.enabled')
            && in_array($request->ip(), ['127.0.0.1', '::1'], true)
            && ! Vehicle::query()->where('is_active', true)->where('status', Vehicle::STATUS_AVAILABLE)->exists()
            && Vehicle::query()->where('stock_number', 'like', config('inventory.preview.stock_prefix').'%')->exists()) {
            $catalogPreview = true;
        }
        $vehicleQuery = static fn () => Vehicle::query()->when(
            $catalogPreview,
            static fn ($query) => $query->where('stock_number', 'like', config('inventory.preview.stock_prefix').'%'),
            static fn ($query) => $query->where('is_active', true)->where('status', Vehicle::STATUS_AVAILABLE),
        );
        $scopeVehicles = static function ($query) use ($catalogPreview): void {
            $query->when(
                $catalogPreview,
                static fn ($previewQuery) => $previewQuery->where('stock_number', 'like', config('inventory.preview.stock_prefix').'%'),
                static fn ($publicQuery) => $publicQuery->where('is_active', true)->where('status', Vehicle::STATUS_AVAILABLE),
            );
        };

        $totalVehicles = $vehicleQuery()->count();

        $featuredVehicles = $vehicleQuery()
            ->with(['make', 'vehicleModel'])
            ->orderByDesc('is_featured')
            ->latest()
            ->limit(6)
            ->get()
            ->map(static fn (Vehicle $vehicle): array => [
                'id' => $vehicle->id,
                'name' => $vehicle->name,
                'slug' => $vehicle->slug,
                'stock_number' => $vehicle->stock_number,
                'is_demo' => str_starts_with((string) $vehicle->stock_number, 'MS-DEMO-'),
                'year' => $vehicle->year,
                'condition' => ucfirst((string) $vehicle->condition),
                'price' => $vehicle->formatted_price,
                'mileage' => $vehicle->formatted_mileage,
                'image' => $vehicle->main_image_url,
                'make' => $vehicle->make?->name,
                'model' => $vehicle->vehicleModel?->name,
                'body_type' => $vehicle->body_type,
                'transmission' => $vehicle->transmission,
                'drivetrain' => $vehicle->drivetrain,
                'engine' => $vehicle->engine,
                'exterior_color' => $vehicle->exterior_color,
                'image_large' => $vehicle->main_image_url,
                'image_medium' => $vehicle->main_image_medium_url,
                'image_thumb' => $vehicle->main_image_thumb_url,
            ])
            ->values();

        $vehicleCategories = $vehicleQuery()
            ->whereIn('body_type', ['sedan', 'suv', 'truck', 'coupe', 'hatchback', 'van', 'wagon', 'convertible'])
            ->selectRaw('body_type, COUNT(*) as vehicle_count')
            ->groupBy('body_type')
            ->orderByDesc('vehicle_count')
            ->orderBy('body_type')
            ->get()
            ->map(static fn (Vehicle $vehicle): array => [
                'type' => $vehicle->body_type,
                'count' => (int) $vehicle->vehicle_count,
            ])
            ->values();

        return Inertia::render('Home', [
            'totalVehicles' => $totalVehicles,
            'catalogPreview' => $catalogPreview,
            'featuredVehicles' => $featuredVehicles,
            'vehicleCategories' => $vehicleCategories,
            'googleReviews' => $googleReviews->getSummary(),
            'makes' => VehicleMake::query()
                ->where('is_active', true)
                ->whereHas('vehicles', $scopeVehicles)
                ->orderBy('name')
                ->get(['name', 'slug']),
            'models' => VehicleModel::query()
                ->with('make:id,slug')
                ->where('is_active', true)
                ->whereHas('vehicles', $scopeVehicles)
                ->orderBy('name')
                ->get()
                ->map(static fn (VehicleModel $model): array => [
                    'name' => $model->name,
                    'slug' => $model->slug,
                    'make_slug' => $model->make?->slug,
                ])
                ->values(),
            'years' => $vehicleQuery()
                ->whereNotNull('year')
                ->distinct()
                ->orderByDesc('year')
                ->pluck('year')
                ->values(),
        ]);
    }
}
