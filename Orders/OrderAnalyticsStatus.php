<?php

namespace Okay\Modules\Sviat\Analytics\Orders;

/** Стан покупки в GA4 для картки замовлення. */
final class OrderAnalyticsStatus
{
    /**
     * analytics_sent: 10 — покупку в GA4 надіслано, 0 — ні. 1 і 11 пишуть старші версії
     * модуля, і для таких замовлень покупка вже не шлеться; -1 у них означало «в GA4 не надіслано».
     */
    public const array GA4_SENT = [1, 10, 11];

    /** Значення analytics_sent, яке пише модуль цієї версії. */
    public const int SENT = 10;

    /**
     * Чи може сторінка замовлення позначити покупку надісланою: ті самі умови, за яких
     * analytics.js пушить purchase. Інакше позначка наперед — скажімо, на неоплаченому
     * замовленні з «після оплати» — зупинила б серверну відправку, а покупка не пішла б ніде.
     */
    public static function browserMayMark(object $order, bool $afterPayment): bool
    {
        if (in_array((int)($order->analytics_sent ?? 0), self::GA4_SENT, true)) {
            return false;
        }

        return !$afterPayment || !empty($order->paid);
    }

    /**
     * Рядок лише коли GA4 налаштовано: без нього «не надіслано» нічого не означає.
     *
     * @return array<'ga4', 'sent'|'after_payment'|'not_sent'>
     */
    public static function rows(object $order, bool $afterPayment, bool $ga4): array
    {
        if (!$ga4) {
            return [];
        }

        $sent = (int)($order->analytics_sent ?? 0);
        // З «після оплати» подія чекає на оплату: неоплачене замовлення ще не збій.
        $waiting = $afterPayment && empty($order->paid);

        return ['ga4' => in_array($sent, self::GA4_SENT, true) ? 'sent' : ($waiting ? 'after_payment' : 'not_sent')];
    }

    /** Повернення буває лише в GA4. */
    public static function refunded(object $order, bool $ga4): bool
    {
        return $ga4 && !empty($order->analytics_refund);
    }
}
