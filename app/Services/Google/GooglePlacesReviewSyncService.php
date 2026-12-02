<?php

declare(strict_types=1);

namespace App\Services\Google;

use RuntimeException;

/**
 * Compatibility boundary for the former database sync command.
 * Google Places review content is fetched on demand and is never persisted.
 */
final readonly class GooglePlacesReviewSyncService
{
    public function sync(): int
    {
        throw new RuntimeException(
            'Persistent Google Places review sync is disabled. The homepage fetches fresh review data on demand.',
        );
    }
}
