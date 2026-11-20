<?php

namespace Okay\Modules\Sviat\Analytics\Settings;

/** Звідки вітрина бере контейнер GTM. Зберігається в gtm_first_party і gtm_gateway_path. */
enum GtmSource: string
{
    case Google = 'google';
    case Gateway = 'gateway';
    case Cdn = 'cdn';
}
