<?php

namespace Okay\Modules\Sviat\Analytics\Init;

use Okay\Modules\Sviat\Analytics\Controllers\AnalyticsController;

return [
    'Sviat_Analytics_purchase' => [
        'slug' => 'ajax/analytics/purchase/{$order_url}',
        'to_front' => true,
        'params' => [
            'controller' => AnalyticsController::class,
            'method' => 'purchase'
        ],
    ],
    'Sviat_Analytics_refund' => [
        'slug' => 'ajax/analytics/refund/',
        'params' => [
            'controller' => AnalyticsController::class,
            'method' => 'refund'
        ]
    ]
];
