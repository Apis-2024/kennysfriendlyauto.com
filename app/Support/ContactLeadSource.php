<?php

declare(strict_types=1);

namespace App\Support;

final class ContactLeadSource
{
    /**
     * Canonical list of allowed lead origin identifiers across all pages and components.
     *
     * @var list<string>
     */
    public const ALLOWED = [
        'hero',
        'home_hero',
        'home_empty_inventory',
        'home_about',
        'home_story',
        'home_faq',
        'home_final',
        'home_vehicle',
        'header',
        'mobile_menu',
        'mobile_sticky',
        'footer',
        'contact',
        'cta_band',
        'location',
        'our_team',
        'about',
        'warranty',
        'guarantee',
        'buyer_information',
        'inventory',
        'inventory_empty',
        'inventory_card',
        'vehicle_detail',
        'vehicle_sticky',
    ];

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return self::ALLOWED;
    }
}
