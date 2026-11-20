<?php

namespace Modules\Sviat\Analytics;

use Closure;
use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Modules\Sviat\Analytics\Extenders\FrontExtender;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Канал замовлення в події purchase: сайт чи менеджер в адмінці.
 *
 * Замовлення з адмінки не мають сесії в GA4, тож без позначки вони падають
 * у Unassigned і змішуються з продажами сайту. IP пишуть лише кошик і
 * FastOrder, тому порожній IP і є ознакою ручного замовлення.
 */
class PurchaseChannelTest extends TestCase
{
    private function channel(array $order): string
    {
        $method = new ReflectionMethod(FrontExtender::class, 'orderChannel');

        return $method->invoke(null, (object) $order);
    }

    /** @return array<string, mixed> */
    private function tag(array $params, array $items, string $channel): array
    {
        $method = new ReflectionMethod(FrontExtender::class, 'tagChannel');

        return $method->invoke(null, $params, $items, $channel);
    }

    public function testOrderWithIpComesFromTheSite(): void
    {
        self::assertSame('web', $this->channel(['ip' => '203.0.113.7']));
    }

    public function testOrderWithoutIpWasCreatedByAManager(): void
    {
        self::assertSame('manager', $this->channel(['ip' => '']));
        self::assertSame('manager', $this->channel(['ip' => null]));
        self::assertSame('manager', $this->channel([]));
        self::assertSame('manager', $this->channel(['ip' => '  ']));
    }

    /**
     * Мітка сайту лишається «Online store», як у вже надісланих подіях:
     * інакше в історії GA4 той самий канал розпався б на два значення.
     */
    public function testWebOrderKeepsTheHistoricalAffiliation(): void
    {
        $tagged = $this->tag(['value' => 10.0], [['item_id' => '1']], 'web');

        self::assertSame('Online store', $tagged['params']['affiliation']);
        self::assertSame('web', $tagged['params']['order_channel']);
        self::assertSame('Online store', $tagged['items'][0]['affiliation']);
        self::assertSame(10.0, $tagged['params']['value']);
    }

    /**
     * Позначка потрібна і в кожній позиції: подієвого виміру affiliation у
     * GA4 немає, а Item affiliation є стандартним і працює без налаштувань.
     */
    public function testManagerOrderIsMarkedOnEventAndEveryItem(): void
    {
        $tagged = $this->tag([], [['item_id' => '1'], ['item_id' => '2']], 'manager');

        self::assertSame('Manager', $tagged['params']['affiliation']);
        self::assertSame('manager', $tagged['params']['order_channel']);
        self::assertSame(['Manager', 'Manager'], array_column($tagged['items'], 'affiliation'));
    }

    /**
     * Браузерний purchase бере позиції з okay.order_purchases. Без мітки в них
     * Item affiliation у GA4 лишався порожнім для більшості замовлень сайту.
     */
    public function testBrowserPurchaseItemsCarryOnlineStoreAffiliation(): void
    {
        $assigned = [];
        $design = $this->createStub(Design::class);
        $design->method('assignJsVar')->willReturnCallback(
            function ($var, $value) use (&$assigned): void {
                $assigned[$var] = $value;
            }
        );
        $entityFactory = $this->createStub(EntityFactory::class);

        $extender = (new ReflectionClass(FrontExtender::class))->newInstanceWithoutConstructor();
        Closure::bind(
            function () use ($design, $entityFactory): void {
                $this->design = $design;
                $this->entityFactory = $entityFactory;
                $this->main_currency = 'UAH';
            },
            $extender,
            FrontExtender::class
        )();

        $purchase = static fn (int $variantId): object => (object) [
            'variant_id' => $variantId,
            'product_name' => 'Item ' . $variantId,
            'variant_name' => '',
            'price' => 10,
            'undiscounted_price' => 10,
            'amount' => 1,
        ];
        $extender->setOrderPurchases([$purchase(1), $purchase(2)]);

        self::assertSame(
            ['Online store', 'Online store'],
            array_column((array) $assigned['order_purchases'], 'affiliation')
        );
    }
}
