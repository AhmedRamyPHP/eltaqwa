<?php

return [
    'name' => env('SHOP_NAME', 'التقوى ستور'),
    'whatsapp_number' => env('WHATSAPP_NUMBER'),
    'order_limit' => 5,
    'order_limit_minutes' => 10,
    'max_quantity' => 50,

    'wholesale' => [
        'min_quantity' => 12,
        'max_quantity' => 5000,
        'tiers' => [
            12 => 5,
            25 => 10,
            50 => 15,
            100 => 20,
            250 => 25,
        ],
    ],
];