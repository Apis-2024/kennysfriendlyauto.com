<?php

declare(strict_types=1);

return [
    // Confirmed deployment identity; independent of the selected DB connection/URL.
    'production' => [
        'database' => 'kennys_auto',
        'username' => 'kennys_auto',
        'addresses' => ['127.0.0.1', '::1'],
        'port' => 5432,
    ],
];
