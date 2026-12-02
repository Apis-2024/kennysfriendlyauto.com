<?php

return [
    'import_source' => env('VEHICLE_IMPORT_SOURCE') ?: public_path('vehicles-source'),
    'image_quality' => 84,
    'prices' => [],
    'disclosures' => [],
    'preview' => [
        'enabled' => (bool) env('CATALOG_PREVIEW_ENABLED', false),
        'token' => env('CATALOG_PREVIEW_TOKEN'),
        'stock_prefix' => 'MS-DEMO-',
    ],
];
