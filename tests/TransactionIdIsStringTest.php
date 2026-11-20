<?php

namespace Modules\Sviat\Analytics;

use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * transaction_id у Measurement Protocol — рядок. Із PHP 8.1 PDO MySQL віддає
 * INT-колонки як int, тож $order->id їхав у JSON числом, і GA4 записував
 * серверні purchase і refund без номера транзакції: з серпня 2026, після
 * переходу образу з PHP 8.0 на 8.5, — жодної з номером.
 */
class TransactionIdIsStringTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function normalize(array $payload): array
    {
        return new ReflectionMethod(AnalyticsHelper::class, 'normalizePayload')->invoke(null, $payload);
    }

    public function testIntegerTransactionIdBecomesAString(): void
    {
        $payload = self::normalize(['events' => [['name' => 'purchase', 'params' => ['transaction_id' => 1234]]]]);

        self::assertSame('1234', $payload['events'][0]['params']['transaction_id']);
        self::assertStringContainsString('"transaction_id":"1234"', json_encode($payload));
    }

    public function testEveryEventInTheBatchIsNormalized(): void
    {
        $payload = self::normalize(['events' => [
            ['name' => 'purchase', 'params' => ['transaction_id' => 1]],
            ['name' => 'refund', 'params' => ['transaction_id' => 2]],
        ]]);

        self::assertSame(['1', '2'], array_map(
            static fn (array $event): string => $event['params']['transaction_id'],
            $payload['events']
        ));
    }

    public function testEventsWithoutTransactionIdAreLeftAlone(): void
    {
        $original = ['client_id' => '1.2', 'events' => [['name' => 'login'], ['name' => 'x', 'params' => ['value' => 10.5]]]];

        self::assertSame($original, self::normalize($original));
    }
}
