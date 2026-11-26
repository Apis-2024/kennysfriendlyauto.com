<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

final class VehicleImage extends Model
{
    protected $fillable = [
        'vehicle_id',
        'path',
        'alt',
        'sort_order',
        'is_main',
    ];

    protected $casts = [
        'vehicle_id' => 'integer',
        'sort_order' => 'integer',
        'is_main' => 'boolean',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function getUrlAttribute(): string
    {
        if ($this->path === null || $this->path === '') {
            return asset('images/placeholders/product-placeholder.jpg');
        }

        if (str_starts_with($this->path, 'http://') || str_starts_with($this->path, 'https://')) {
            return $this->path;
        }

        if (str_starts_with($this->path, 'images/')) {
            return is_file(public_path($this->path))
                ? asset($this->path)
                : asset('images/placeholders/product-placeholder.jpg');
        }

        return Storage::disk('public')->exists($this->path)
            ? Storage::disk('public')->url($this->path)
            : asset('images/placeholders/product-placeholder.jpg');
    }

    public function getThumbUrlAttribute(): string
    {
        return $this->variantUrl('thumb');
    }

    public function getMediumUrlAttribute(): string
    {
        return $this->variantUrl('medium');
    }

    private function variantUrl(string $variant): string
    {
        if (! $this->path || str_starts_with($this->path, 'http://') || str_starts_with($this->path, 'https://')) {
            return $this->url;
        }

        $variantPath = str_replace('/large/', "/{$variant}/", $this->path);

        if (str_starts_with($this->path, 'images/')) {
            return is_file(public_path($variantPath)) ? asset($variantPath) : $this->url;
        }

        return Storage::disk('public')->exists($variantPath)
            ? Storage::disk('public')->url($variantPath)
            : $this->url;
    }
}
