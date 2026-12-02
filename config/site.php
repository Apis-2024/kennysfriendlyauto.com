<?php

declare(strict_types=1);

$googlePlaceId = env('GOOGLE_PLACES_PLACE_ID', env('GOOGLE_PLACE_ID'));
$localTeamDemo = env('APP_ENV') === 'local' && (bool) env('TEAM_DEMO_ENABLED', false);
$teamPreview = require __DIR__.'/team_preview.php';

return [
    'name' => env('SITE_PUBLIC_NAME', "Kenny's Friendly Auto"),
    'short_name' => env('SITE_SHORT_NAME', "Kenny's"),
    'tagline' => env('SITE_TAGLINE') ?: 'A friendly place to start your next drive.',
    'domain' => env('SITE_DOMAIN', 'kennysfriendlyauto.com'),

    'phone' => env('SITE_PHONE', '+1 (585) 928-2480'),
    'phone_tel' => env('SITE_PHONE_TEL', '+15859282480'),

    'email' => env('SITE_EMAIL') ?: 'sales@kennysfriendlyauto.com',

    'address' => env('SITE_ADDRESS', '191 Wellsville St, Bolivar, NY 14715, USA'),
    'google_place_id' => $googlePlaceId,
    'maps_url' => env('SITE_MAPS_URL', 'https://www.google.com/maps/place/Kenny%27s+Friendly+Services/@42.0672646,-78.1571665,17z/data=!4m6!3m5!1s0x89d20e4cd179ce11:0x224c0030c455d26d!8m2!3d42.0672646!4d-78.1571665!16s%2Fg%2F1tkp0rzy'),
    'maps_directions_url' => env('SITE_MAPS_DIRECTIONS_URL', 'https://www.google.com/maps/dir/?api=1&destination=Kenny%27s+Friendly+Services%2C+191+Wellsville+St%2C+Bolivar%2C+NY+14715'),
    // Google currently lists this point as Kenny's Friendly Services.
    'maps_embed_url' => env('SITE_MAPS_EMBED_URL') ?: 'https://www.google.com/maps?q=Kenny%27s+Friendly+Services%2C+191+Wellsville+St%2C+Bolivar%2C+NY+14715&output=embed',

    'city' => env('SITE_CITY', 'Bolivar'),
    'state' => env('SITE_STATE', 'NY'),
    'state_name' => env('SITE_STATE_NAME', 'New York'),
    'zip' => env('SITE_ZIP', '14715'),
    'country' => env('SITE_COUNTRY', 'USA'),

    'business_hours' => env('SITE_BUSINESS_HOURS') ?: 'Mon-Fri 9:00 AM-5:00 PM; Sat-Sun Closed',
    'opening_hours' => [['days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'], 'opens' => '09:00', 'closes' => '17:00']],

    'logo' => env('SITE_LOGO') ?: '/images/brand/kennys-friendly-auto-logo.svg',

    'legal_updated' => 'November 29, 2026',

    // Temporary people appear only on a local development server.
    'team' => $localTeamDemo ? $teamPreview['members'] : [],
    'team_demo' => $localTeamDemo,
];
