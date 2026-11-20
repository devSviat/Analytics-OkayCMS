<?php

namespace Modules\Sviat\Analytics;

use Okay\Modules\Sviat\Analytics\Extenders\FrontExtender;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Рядок items події purchase, яку модуль шле в GA4 Measurement Protocol.
 *
 * Це єдине джерело даних про покупку на сервері: подію не можна ні виправити,
 * ні видалити з властивості. Тож кожне поле збирається з того замовлення, а не
 * з чогось, що лишилось поруч.
 */
class PurchaseItemTest extends TestCase
{
    /** @return array<string, mixed> */
    private function build(array $purchase, ?string $brand, string $category): array
    {
        $method = new ReflectionMethod(FrontExtender::class, 'buildPurchaseItem');

        return $method->invoke(null, (object) $purchase, $brand, $category);
    }

    /** @return array<string, mixed> */
    private static function purchase(array $overrides = []): array
    {
        return $overrides + [
            'variant_id' => 42,
            'product_name' => 'Пилосос',
            'amount' => 2,
            'price' => 1500.0,
            'undiscounted_price' => 1500.0,
            'variant_name' => '',
        ];
    }

    public function testMandatoryFieldsAreTakenFromThePurchase(): void
    {
        $item = $this->build(self::purchase(), null, 'Пилососи');

        self::assertSame('42', $item['item_id'], 'GA4 чекає item_id рядком');
        self::assertSame('Пилосос', $item['item_name']);
        self::assertSame(2, $item['quantity']);
        self::assertSame(1500.0, $item['price']);
        self::assertSame('Пилососи', $item['item_category']);
    }

    /**
     * Головна причина, чому збірка винесена в окремий метод: у циклі назва
     * категорії переживала ітерацію, і товар без категорії їхав у GA4 з
     * категорією попереднього товару в тому ж замовленні.
     */
    public function testCategoryComesOnlyFromItsOwnArgument(): void
    {
        $first = $this->build(self::purchase(['variant_id' => 1]), null, 'Пилососи');
        $second = $this->build(self::purchase(['variant_id' => 2]), null, '');

        self::assertSame('Пилососи', $first['item_category']);
        self::assertSame('', $second['item_category'], 'категорія сусіднього товару сюди потрапити не може');
    }

    public function testBrandIsOmittedWhenThereIsNone(): void
    {
        self::assertArrayNotHasKey('item_brand', $this->build(self::purchase(), null, ''));
        self::assertArrayNotHasKey('item_brand', $this->build(self::purchase(), '', ''));
        self::assertSame('Bosch', $this->build(self::purchase(), 'Bosch', '')['item_brand']);
    }

    /** Знижка — лише додатна: інакше в GA4 поїхала б націнка зі знаком мінус. */
    public function testDiscountIsSentOnlyWhenThePriceWasActuallyLowered(): void
    {
        $discounted = $this->build(self::purchase(['undiscounted_price' => 1800.0]), null, '');
        self::assertSame(300.0, $discounted['discount']);

        self::assertArrayNotHasKey('discount', $this->build(self::purchase(), null, ''));
        self::assertArrayNotHasKey(
            'discount',
            $this->build(self::purchase(['undiscounted_price' => 1200.0]), null, '')
        );
    }

    public function testVariantIsOmittedWhenTheProductHasNoVariants(): void
    {
        self::assertArrayNotHasKey('item_variant', $this->build(self::purchase(), null, ''));
        self::assertSame(
            '2 л',
            $this->build(self::purchase(['variant_name' => '2 л']), null, '')['item_variant']
        );
    }
}
