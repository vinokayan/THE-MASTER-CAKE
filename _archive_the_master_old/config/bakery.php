<?php

return [
    'currency' => env('BAKERY_CURRENCY', 'IDR'),

    'inventory' => [
        'reservation_minutes' => (int) env('INVENTORY_RESERVATION_MINUTES', 15),
    ],

    'initial_admin' => [
        'name' => env('INITIAL_ADMIN_NAME', 'The Master Bakery Admin'),
        'email' => env('INITIAL_ADMIN_EMAIL', 'admin@themasterbakery.test'),
        'password' => env('INITIAL_ADMIN_PASSWORD', 'ChangeMe123!'),
    ],
];
