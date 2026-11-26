<?php

declare(strict_types=1);
use App\Support\PublicBrand;

return [
    'notification_email' => env('LEAD_NOTIFICATION_EMAIL'),
    'notification_from_name' => PublicBrand::name(env('LEAD_NOTIFICATION_FROM_NAME', env('SITE_NAME', "Kenny's Friendly Services"))),
];
