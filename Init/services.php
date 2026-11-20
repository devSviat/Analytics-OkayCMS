<?php

namespace Okay\Modules\Sviat\Analytics\Init;

use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\OkayContainer\Reference\ServiceReference as SR;
use Okay\Core\Request;
use Okay\Core\Settings;
use Okay\Modules\Sviat\Analytics\Extenders\BackendExtender;
use Okay\Modules\Sviat\Analytics\Extenders\FrontExtender;
use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use Okay\Modules\Sviat\Analytics\Helpers\RefundHelper;
use Okay\Modules\Sviat\Analytics\Integration\VisitorIds;
use Okay\Modules\Sviat\Analytics\Security\AdminIdentity;

return [
    AdminIdentity::class => [
        'class' => AdminIdentity::class,
        'arguments' => [],
    ],
    BackendExtender::class => [
        'class' => BackendExtender::class,
        'arguments' => [
            new SR(EntityFactory::class),
            new SR(RefundHelper::class),
            new SR(Request::class),
            new SR(\Psr\Log\LoggerInterface::class),
            new SR(\Okay\Core\Design::class),
            new SR(\Okay\Core\Settings::class),
        ],
    ],
    RefundHelper::class => [
        'class' => RefundHelper::class,
        'arguments' => [
            new SR(EntityFactory::class),
            new SR(AnalyticsHelper::class),
            new SR(Settings::class),
        ],
    ],
    FrontExtender::class => [
        'class' => FrontExtender::class,
        'arguments' => [
            new SR(EntityFactory::class),
            new SR(Design::class),
            new SR(Settings::class),
            new SR(AnalyticsHelper::class),
            new SR(VisitorIds::class),
        ],
    ],
    AnalyticsHelper::class => [
        'class' => AnalyticsHelper::class,
        'arguments' => [
            new SR(Settings::class),
            new SR(\Psr\Log\LoggerInterface::class),
        ]
    ],
    VisitorIds::class => [
        'class' => VisitorIds::class,
        'arguments' => [
            new SR(Settings::class),
        ],
    ],
];
