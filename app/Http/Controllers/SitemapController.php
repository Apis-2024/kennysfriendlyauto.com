<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Vehicle;
use Illuminate\Http\Response;

final class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $canonical = static fn (string $path): string => 'https://'.config('site.domain').$path;
        $staticUrls = [
            [
                'loc' => $canonical('/'),
                'priority' => '1.0',
                'changefreq' => 'weekly',
                'lastmod' => now()->toDateString(),
            ],
            [
                'loc' => $canonical('/inventory'),
                'priority' => '0.9',
                'changefreq' => 'daily',
                'lastmod' => now()->toDateString(),
            ],
            [
                'loc' => $canonical('/warranty'),
                'priority' => '0.7',
                'changefreq' => 'monthly',
                'lastmod' => now()->toDateString(),
            ],
            [
                'loc' => $canonical('/guarantee'),
                'priority' => '0.7',
                'changefreq' => 'monthly',
                'lastmod' => now()->toDateString(),
            ],
            [
                'loc' => $canonical('/about'),
                'priority' => '0.6',
                'changefreq' => 'monthly',
                'lastmod' => now()->toDateString(),
            ],
            [
                'loc' => $canonical('/contact'),
                'priority' => '0.8',
                'changefreq' => 'monthly',
                'lastmod' => now()->toDateString(),
            ],
            [
                'loc' => $canonical('/privacy-policy'),
                'priority' => '0.3',
                'changefreq' => 'yearly',
                'lastmod' => now()->toDateString(),
            ],
            [
                'loc' => $canonical('/cookie-policy'),
                'priority' => '0.3',
                'changefreq' => 'yearly',
                'lastmod' => now()->toDateString(),
            ],
            [
                'loc' => $canonical('/terms'),
                'priority' => '0.3',
                'changefreq' => 'yearly',
                'lastmod' => now()->toDateString(),
            ],
        ];

        $staticUrls[] = ['loc' => $canonical('/our-team'), 'priority' => '0.6', 'changefreq' => 'monthly', 'lastmod' => now()->toDateString()];

        $vehicles = Vehicle::query()
            ->where('is_active', true)
            ->where('status', Vehicle::STATUS_AVAILABLE)
            ->orderByDesc('updated_at')
            ->get(['slug', 'updated_at']);

        $xml = view('sitemap', [
            'staticUrls' => $staticUrls,
            'vehicles' => $vehicles,
            'canonicalOrigin' => $canonical(''),
        ])->render();

        return response($xml, 200)
            ->header('Content-Type', 'application/xml');
    }
}
