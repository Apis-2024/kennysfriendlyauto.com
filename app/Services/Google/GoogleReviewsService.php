<?php

declare(strict_types=1);

namespace App\Services\Google;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class GoogleReviewsService
{
    /**
     * Fetch live Google Business Profile summary and reviews on-demand via Places API (New).
     * Complies with Google Maps Platform Terms / Places API Policies: only the Place ID is stored;
     * ratings, counts, and review text are never persisted or cached.
     * Never exposes API credentials or invents ratings/reviews when unavailable.
     *
     * @return array{
     *     status: 'live'|'fallback',
     *     rating: float|null,
     *     user_rating_count: int|null,
     *     google_maps_url: string,
     *     attribution: string,
     *     reviews: list<array{
     *         author_name: string,
     *         author_url: string|null,
     *         author_avatar_url: string|null,
     *         rating: int,
     *         relative_time: string|null,
     *         text: string,
     *         source_url: string
     *     }>
     * }
     */
    public function getSummary(): array
    {
        $mapsUrl = (string) config('site.maps_url');
        $fallback = [
            'status' => 'fallback',
            'rating' => null,
            'user_rating_count' => null,
            'google_maps_url' => $mapsUrl,
            'attribution' => 'Reviews on Google',
            'reviews' => [],
        ];

        $enabled = (bool) config('services.google_places.enabled', false);
        $apiKey = trim((string) config('services.google_places.api_key', ''));
        $placeId = trim((string) config('services.google_places.place_id', ''));

        if (! $enabled || $apiKey === '' || $placeId === '') {
            return $fallback;
        }

        try {
            $response = Http::timeout(4)
                ->withHeaders([
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => 'id,displayName,rating,userRatingCount,googleMapsUri,reviews',
                ])
                ->get(sprintf('https://places.googleapis.com/v1/places/%s', rawurlencode($placeId)), [
                    'languageCode' => 'en',
                ]);

            if (! $response->successful()) {
                Log::warning('Google Places reviews request failed.', [
                    'status' => $response->status(),
                    'place_id' => $placeId,
                ]);

                return $fallback;
            }

            $payload = $response->json();
            if (! is_array($payload)) {
                return $fallback;
            }

            $rating = isset($payload['rating']) && is_numeric($payload['rating']) ? round((float) $payload['rating'], 1) : null;
            $count = isset($payload['userRatingCount']) && is_numeric($payload['userRatingCount']) ? (int) $payload['userRatingCount'] : null;
            $placeUrl = is_string($payload['googleMapsUri'] ?? null) && str_starts_with($payload['googleMapsUri'], 'https://')
                ? $payload['googleMapsUri']
                : $mapsUrl;

            $rawReviews = is_array($payload['reviews'] ?? null) ? $payload['reviews'] : [];
            $reviews = [];

            foreach ($rawReviews as $review) {
                if (! is_array($review)) {
                    continue;
                }

                $text = trim((string) ($review['text']['text'] ?? $review['originalText']['text'] ?? ''));
                $stars = isset($review['rating']) && is_numeric($review['rating']) ? max(1, min(5, (int) $review['rating'])) : 0;
                if ($text === '' || $stars < 1) {
                    continue;
                }

                $author = is_array($review['authorAttribution'] ?? null) ? $review['authorAttribution'] : [];
                $authorName = trim((string) ($author['displayName'] ?? 'Google Reviewer')) ?: 'Google Reviewer';
                $authorUrl = is_string($author['uri'] ?? null) && str_starts_with($author['uri'], 'https://')
                    ? $author['uri']
                    : null;
                $authorAvatarUrl = is_string($author['photoUri'] ?? null) && str_starts_with($author['photoUri'], 'https://')
                    ? $author['photoUri']
                    : null;
                $sourceUrl = is_string($review['googleMapsUri'] ?? null) && str_starts_with($review['googleMapsUri'], 'https://')
                    ? $review['googleMapsUri']
                    : null;

                // Places policy requires direct access to each source review on Google Maps.
                if ($sourceUrl === null) {
                    continue;
                }

                $reviews[] = [
                    'author_name' => $authorName,
                    'author_url' => $authorUrl,
                    'author_avatar_url' => $authorAvatarUrl,
                    'rating' => $stars,
                    'relative_time' => is_string($review['relativePublishTimeDescription'] ?? null)
                        ? trim($review['relativePublishTimeDescription'])
                        : null,
                    'text' => $text,
                    'source_url' => $sourceUrl,
                ];

                if (count($reviews) >= 5) {
                    break;
                }
            }

            if ($rating === null && $reviews === []) {
                return $fallback;
            }

            return [
                'status' => 'live',
                'rating' => $rating,
                'user_rating_count' => $count,
                'google_maps_url' => $placeUrl,
                'attribution' => 'Reviews from Google Maps',
                'reviews' => $reviews,
            ];
        } catch (Throwable $exception) {
            Log::warning('Google Places reviews request threw an exception.', [
                'place_id' => $placeId,
                'exception' => $exception::class,
            ]);

            return $fallback;
        }
    }
}
