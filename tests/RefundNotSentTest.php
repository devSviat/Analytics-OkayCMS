<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\EntityFactory;
use Okay\Core\Settings;
use Okay\Entities\CurrenciesEntity;
use Okay\Entities\OrdersEntity;
use Okay\Entities\PurchasesEntity;
use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use Okay\Modules\Sviat\Analytics\Helpers\RefundHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Позначка «повернення надіслано» ховає кнопку й зупиняє автоматику назавжди. Тому її
 * ставимо лише тоді, коли подія справді пішла: копія сайту чи порожній ключ
 * її не відправляють, і позначка там загубила б повернення.
 */
class RefundNotSentTest extends TestCase
{
    private string|false $appEnv = false;

    protected function setUp(): void
    {
        $this->appEnv = getenv('APP_ENV');
    }

    protected function tearDown(): void
    {
        putenv($this->appEnv === false ? 'APP_ENV' : 'APP_ENV=' . $this->appEnv);
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function dropped(): iterable
    {
        yield 'copy of the site' => ['dev', 'not-a-real-secret'];
        yield 'no api secret' => ['prod', null];
    }

    #[DataProvider('dropped')]
    public function testDroppedRefundIsNotMarkedSent(string $appEnv, ?string $secret): void
    {
        $updates = [];
        $orders = $this->createStub(OrdersEntity::class);
        $orders->method('update')->willReturnCallback(function ($id, $data) use (&$updates) { $updates[] = $id; return $id; });

        $purchases = $this->createStub(PurchasesEntity::class);
        $purchases->method('find')->willReturn([(object) [
            'id' => 1, 'product_id' => 9, 'variant_id' => 19, 'product_name' => 'Item', 'variant_name' => '',
            'amount' => 1, 'price' => 100, 'undiscounted_price' => 100,
        ]]);

        $currencies = $this->createStub(CurrenciesEntity::class);
        $currencies->method('getMainCurrency')->willReturn((object) ['code' => 'UAH']);

        $any = $this->createStub(\Okay\Core\Entity\Entity::class);
        $factory = $this->createStub(EntityFactory::class);
        $factory->method('get')->willReturnCallback(fn ($class) => match ($class) {
            OrdersEntity::class => $orders,
            PurchasesEntity::class => $purchases,
            CurrenciesEntity::class => $currencies,
            default => $any,
        });

        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(static fn (string $name) => match ($name) {
            'sviat__analytics__ga_api_secret' => $secret,
            'sviat__analytics__ga_measurement_id' => 'G-TEST0000',
            default => null,
        });
        putenv('APP_ENV=' . $appEnv);

        $order = (object) ['id' => 42, 'cid' => '1.2', 'sid' => '3', 'user_id' => 0, 'separate_delivery' => 0, 'delivery_price' => 0];
        $sent = new RefundHelper($factory, new AnalyticsHelper($settings), $settings)->send($order);

        self::assertFalse($sent);
        self::assertSame([], $updates, 'позначка без відправки загубила б повернення назавжди');
    }
}
