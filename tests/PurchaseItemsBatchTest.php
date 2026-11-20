<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\EntityFactory;
use Okay\Entities\BrandsEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Entities\ProductsEntity;
use Okay\Modules\Sviat\Analytics\Extenders\FrontExtender;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Позиції події purchase збираються запитом на набір: масова зміна статусу шле
 * подію на кожне замовлення пачки, і три запити на позицію множились на неї.
 */
class PurchaseItemsBatchTest extends TestCase
{
    public function testEachEntityIsQueriedOnceForTheWholeOrder(): void
    {
        $calls = [];
        $items = $this->items([
            (object) ['product_id' => 1, 'variant_id' => 11, 'product_name' => 'A', 'amount' => 1, 'price' => 10, 'undiscounted_price' => 10, 'variant_name' => ''],
            (object) ['product_id' => 2, 'variant_id' => 21, 'product_name' => 'B', 'amount' => 1, 'price' => 20, 'undiscounted_price' => 20, 'variant_name' => ''],
            (object) ['product_id' => 1, 'variant_id' => 12, 'product_name' => 'A', 'amount' => 3, 'price' => 10, 'undiscounted_price' => 10, 'variant_name' => 'XL'],
        ], $calls);

        self::assertSame(['products' => 1, 'brands' => 1, 'categories' => 1], $calls);
        self::assertSame(['Bosch', null, 'Bosch'], array_map(fn($i) => $i['item_brand'] ?? null, $items));
        self::assertSame(['Пилососи', 'Праски', 'Пилососи'], array_column($items, 'item_category'));
    }

    /** Товар видалено після замовлення: позиція лишається, без бренда й категорії. */
    public function testDeletedProductStillGivesAnItem(): void
    {
        $calls = [];
        $items = $this->items([
            (object) ['product_id' => 99, 'variant_id' => 1, 'product_name' => 'Зник', 'amount' => 1, 'price' => 5, 'undiscounted_price' => 5, 'variant_name' => ''],
        ], $calls);

        self::assertCount(1, $items);
        self::assertArrayNotHasKey('item_brand', $items[0]);
        self::assertSame('', $items[0]['item_category']);
    }

    /**
     * @param object[] $purchases
     * @param array<string, int> $calls
     * @return array<int, array<string, mixed>>
     */
    private function items(array $purchases, array &$calls): array
    {
        $calls = ['products' => 0, 'brands' => 0, 'categories' => 0];

        $products = $this->createStub(ProductsEntity::class);
        $products->method('cols')->willReturnSelf();
        $products->method('find')->willReturnCallback(function () use (&$calls) {
            $calls['products']++;
            return [
                (object) ['id' => 1, 'brand_id' => 5, 'main_category_id' => 7],
                (object) ['id' => 2, 'brand_id' => 0, 'main_category_id' => 8],
            ];
        });

        $brands = $this->createStub(BrandsEntity::class);
        $brands->method('cols')->willReturnSelf();
        $brands->method('find')->willReturnCallback(function () use (&$calls) {
            $calls['brands']++;
            return [(object) ['id' => 5, 'name' => 'Bosch']];
        });

        $categories = $this->createStub(CategoriesEntity::class);
        $categories->method('find')->willReturnCallback(function () use (&$calls) {
            $calls['categories']++;
            return [(object) ['id' => 7, 'name' => 'Пилососи'], (object) ['id' => 8, 'name' => 'Праски']];
        });

        $factory = $this->createStub(EntityFactory::class);
        $factory->method('get')->willReturnMap([
            [ProductsEntity::class, $products],
            [BrandsEntity::class, $brands],
            [CategoriesEntity::class, $categories],
        ]);

        $extender = (new ReflectionClass(FrontExtender::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($extender, 'entityFactory'))->setValue($extender, $factory);

        return (new ReflectionMethod($extender, 'purchaseItems'))->invoke($extender, $purchases);
    }
}
