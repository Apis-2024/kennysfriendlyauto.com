<?php

declare(strict_types=1);

use App\Support\PublicBrand;

$publicName = PublicBrand::name(env('SITE_NAME', "Kenny's Friendly Services"));

return [
    'name' => $publicName,
    'short_name' => PublicBrand::name(env('SITE_SHORT_NAME', "Kenny's")),
    'legal_name' => env('SITE_LEGAL_NAME'),
    'financing_notice' => 'Direct Purchase Only — Full Payment Required at Time of Sale.',
    'tagline' => env('SITE_TAGLINE', 'A friendly start to your next drive in Bolivar, New York'),
    'domain' => env('SITE_DOMAIN', 'kennysfriendlyauto.com'),
    'phone' => env('SITE_PHONE', '+1 (585) 928-2480'),
    'phone_tel' => env('SITE_PHONE_TEL', '+15859282480'),
    'email' => env('SITE_EMAIL', 'sales@kennysfriendlyauto.com'),
    'address' => env('SITE_ADDRESS', '191 Wellsville St, Bolivar, NY 14715, USA'),
    'maps_url' => env('SITE_MAPS_URL', 'https://maps.app.goo.gl/YhhgUXfCWmFvCMpP7'),
    'maps_embed_url' => env('SITE_MAPS_EMBED_URL', 'https://www.google.com/maps?q=191+Wellsville+St,+Bolivar,+NY+14715&output=embed'),
    'city' => env('SITE_CITY', 'Bolivar'),
    'state' => env('SITE_STATE', 'NY'),
    'zip' => env('SITE_ZIP', '14715'),
    'country' => env('SITE_COUNTRY', 'USA'),
    'business_hours' => 'Mon–Fri 9:00 AM–5:00 PM; Sat–Sun Closed (local time)',
    'opening_hours' => [
        ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'], 'opens' => '09:00', 'closes' => '17:00'],
        ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Saturday', 'Sunday'], 'opens' => '00:00', 'closes' => '00:00'],
    ],
    'logo' => env('SITE_LOGO', '/images/brand/kennys-logo.svg'),
    // Presentation filtering only: inventory records and original photographs remain untouched.
    'retired_identity_terms' => ['Selective Wheels', 'selectivewheelspa.com', 'Windber', '318 Spruce', '15963', '814-247-0858', '18142470858', 'ChIJs3rIth0Fy4kRSU8lUr3jMfM', 'MSM Auto', 'Marick Auto', 'Cars For Less', 'Binghamton', '645 Conklin', 'Meriden', '13903', '42.1008278', '-75.8591742'],
    'retired_identity_values' => ['state' => ['PA']],
    // Generated portraits, role-based profiles; original owner files remain untouched.
    'team' => collect([
        ['Vehicle sales', 'Ask about a listing and the details you want to compare.', 'vehicle-sales.webp'],
        ['Visit planning', 'Start a conversation about seeing a vehicle in person.', 'visit-planning.webp'],
        ['Vehicle details', 'Explore photos, specifications and available vehicle information.', 'vehicle-details.webp'],
        ['Inventory support', 'Check current availability before making the trip.', 'inventory-support.webp'],
        ['Purchase documents', 'Ask which documents to review before your decision.', 'purchase-documents.webp'],
        ['Customer questions', 'Tell us what you are looking for and what matters to you.', 'customer-questions.webp'],
        ['Customer follow-up', 'Share your questions and the best way to reach you.', 'customer-follow-up.webp'],
        ['Delivery questions', 'Discuss your destination and any transport questions.', 'delivery-questions.webp'],
    ])->map(static fn (array $member, int $index): array => [
        'name' => $member[0], 'role' => 'Here to help', 'biography' => $member[1],
        'image' => '/images/kennys/team/'.$member[2], 'image_alt' => 'Team portrait',
        'is_active' => true, 'display_order' => $index + 1,
    ])->all(),
];
