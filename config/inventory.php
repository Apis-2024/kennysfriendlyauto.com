<?php

return [
    // Enable only after importing and reviewing Kenny's own feed / dealer sheet.
    'dealer_data_verified' => env('INVENTORY_DEALER_DATA_VERIFIED', false),
    'photos_reviewed' => env('INVENTORY_PHOTOS_REVIEWED', false),
    'import_source' => env('VEHICLE_IMPORT_SOURCE') ?: public_path('vehicles-source'),
    'image_quality' => 84,
    'prices' => [
        '2023 Porsche Panamera Turbo S' => 99999,
        '2019 BMW M4 Coupe Competition Package' => 30999,
        '2005 Aston Martin DB9 Coupe' => 29999,
        '2022 Ford F-250 Super Duty Lariat 4x4' => 44999,
        '2017 Range Rover Supercharged' => 21999,
        '2022 Ford Mustang Shelby GT500' => 69999,
        '2025 Porsche Panamera Turbo E-Hybrid' => 110000,
        '2007 Ford Mustang Saleen S281 Extreme Coupe' => 42000,
        '2023 Porsche Macan GTS' => 53999,
        '2020 Porsche Macan S' => 19999,
        '2023 BMW M850i xDrive Coupe' => 41999,
        '2020 Rolls-Royce Wraith' => 64999,
        '2019 Ford F-150 Raptor SuperCrew' => 24999,
        '2021 Ford F-350 Super Duty XLT 4x4' => 34999,
        '2023 Ford F-150 Raptor' => 45000,
    ],
    'disclosures' => [
        '2020 Rolls-Royce Wraith' => 'WATERFLOOD!!',
    ],
];
