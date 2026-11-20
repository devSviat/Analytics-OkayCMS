<?php

namespace Okay\Modules\Sviat\Analytics\Integration;

use Okay\Core\Settings;

/**
 * Стабільний контракт для модулів, яким потрібні client_id і сесія GA4 відвідувача, щоб передати їх
 * у свій запис. Усе поза Integration\ може змінитися; сигнатури цього класу — ні.
 *
 * Брати лише коли модуль активний: class_exists(VisitorIds::class) і Modules::isActiveModule('Sviat', 'Analytics');
 * вимкнений модуль не реєструє сервісів. Значення беруться з cookie поточного запиту.
 */
final readonly class VisitorIds
{
    public function __construct(private Settings $settings)
    {
    }

    /**
     * client_id із cookie `_ga` (`GA1.<глибина домену>.<число>.<час>`).
     *
     * @return string|null `<число>.<час>`; null — cookie немає або вона не такого формату
     */
    public function clientId(): ?string
    {
        return self::match('/^GA1\.\d{1,2}\.(\d{1,20}\.\d{1,20})$/', $_COOKIE['_ga'] ?? null);
    }

    /**
     * session_id із cookie потоку `_ga_<Measurement ID без "G-">`: `GS2.1.s<id>$o…` або старий `GS1.1.<id>.…`.
     *
     * @return string|null null — Measurement ID не задано, cookie немає або вона не такого формату
     */
    public function sessionId(): ?string
    {
        $stream = substr((string) $this->settings->get('sviat__analytics__ga_measurement_id'), 2);
        if ($stream === '') {
            return null;
        }

        return self::match('/^GS[12]\.\d{1,2}\.s?(\d{1,20})(?:[.$]|$)/', $_COOKIE['_ga_' . $stream] ?? null);
    }

    // Значення пишуться в varchar(100) і йдуть у Measurement Protocol, тож чуже cookie не проходить зовсім.
    private static function match(string $pattern, mixed $cookie): ?string
    {
        return is_string($cookie) && preg_match($pattern, $cookie, $m) ? $m[1] : null;
    }
}
