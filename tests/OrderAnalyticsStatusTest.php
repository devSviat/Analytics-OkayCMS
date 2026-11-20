<?php

namespace Modules\Sviat\Analytics;

use Okay\Modules\Sviat\Analytics\Orders\OrderAnalyticsStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Що картка замовлення каже про покупку в GA4: лише коли GA4 налаштовано, і чесний стан. */
class OrderAnalyticsStatusTest extends TestCase
{
    private static function order(int $sent, int $paid = 1, int $refund = 0): object
    {
        return (object)['analytics_sent' => $sent, 'paid' => $paid, 'analytics_refund' => $refund];
    }

    public function testNothingIsShownWithoutGa4(): void
    {
        self::assertSame([], OrderAnalyticsStatus::rows(self::order(10), false, false));
    }

    /** 10 пише ця версія; 1 і 11 — старші, і для них покупка вже не шлеться, тож теж «надіслано». */
    #[DataProvider('sentFlags')]
    public function testSentFlags(int $flag, string $state): void
    {
        self::assertSame(['ga4' => $state], OrderAnalyticsStatus::rows(self::order($flag), false, true));
    }

    /** @return array<string, array{int, string}> */
    public static function sentFlags(): array
    {
        return [
            'надіслано'               => [10, 'sent'],
            'стара позначка 1'        => [1, 'sent'],
            'стара позначка 11'       => [11, 'sent'],
            'не надіслано'            => [0, 'not_sent'],
            'стара позначка «не GA4»' => [-1, 'not_sent'],
        ];
    }

    /** «Після оплати»: неоплачене замовлення ще чекає, це не збій. */
    public function testUnpaidOrderWaitsWhenSendingAfterPayment(): void
    {
        self::assertSame(['ga4' => 'after_payment'], OrderAnalyticsStatus::rows(self::order(0, paid: 0), true, true));
        self::assertSame(['ga4' => 'not_sent'], OrderAnalyticsStatus::rows(self::order(0, paid: 1), true, true));
        self::assertSame(['ga4' => 'sent'], OrderAnalyticsStatus::rows(self::order(10, paid: 0), true, true));
    }

    public function testRefundIsShownOnlyWithGa4(): void
    {
        self::assertTrue(OrderAnalyticsStatus::refunded(self::order(10, refund: 1), true));
        self::assertFalse(OrderAnalyticsStatus::refunded(self::order(10, refund: 1), false));
        self::assertFalse(OrderAnalyticsStatus::refunded(self::order(10), true));
    }
}
