<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\EntityFactory;
use Okay\Core\Settings;
use Okay\Entities\CurrenciesEntity;
use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use Okay\Modules\Sviat\Analytics\Helpers\RefundHelper;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * `(string)microtime(true) * 1000000` множить уже рядок, тож у JSON ішло
 * число з плаваючою комою (1.7e+15), а не ціле число мікросекунд.
 */
class RefundTimestampTest extends TestCase
{
    public function testTimestampMicrosIsAnIntegerString(): void
    {
        $currencies = $this->createStub(CurrenciesEntity::class);
        $currencies->method('getMainCurrency')->willReturn((object) ['code' => 'UAH']);
        $entityFactory = $this->createStub(EntityFactory::class);
        $entityFactory->method('get')->willReturn($currencies);

        $helper = new RefundHelper(
            $entityFactory,
            new ReflectionClass(AnalyticsHelper::class)->newInstanceWithoutConstructor(),
            new ReflectionClass(Settings::class)->newInstanceWithoutConstructor(),
        );

        $before = (int) (microtime(true) * 1000000);
        $payload = new ReflectionMethod(RefundHelper::class, 'buildPayload')->invoke(
            $helper,
            (object) ['id' => 7, 'cid' => '1.2', 'sid' => '', 'user_id' => 0],
            ['items' => [], 'shipping' => 0, 'value' => 10],
        );
        $after = (int) (microtime(true) * 1000000);

        $micros = $payload['timestamp_micros'];
        self::assertIsString($micros);
        self::assertMatchesRegularExpression('/^\d{16}$/', $micros);
        self::assertGreaterThanOrEqual($before, (int) $micros);
        self::assertLessThanOrEqual($after, (int) $micros);
        self::assertMatchesRegularExpression('/"timestamp_micros":"\d{16}"/', json_encode($payload));
    }
}
