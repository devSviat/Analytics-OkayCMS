<?php

namespace Modules\Sviat\Analytics;

use Closure;
use Okay\Core\EntityFactory;
use Okay\Core\Request;
use Okay\Entities\OrdersEntity;
use Okay\Modules\Sviat\Analytics\Extenders\BackendExtender;
use Okay\Modules\Sviat\Analytics\Helpers\RefundHelper;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;

/**
 * Видалене замовлення лишало свою покупку в GA4 назавжди: видалення не
 * проходить через статус, тож автоматичне повернення його не бачило. Хук
 * стоїть до самого видалення — пізніше рядків замовлення й позицій уже немає.
 */
class RefundOnDeleteTest extends TestCase
{
    /** @var list<int> */
    private array $sent = [];

    public function testEligibleDeletedOrdersAreRefunded(): void
    {
        $extender = $this->buildExtender([
            (object) ['id' => 1, 'eligible' => true],
            (object) ['id' => 2, 'eligible' => false],
            (object) ['id' => 3, 'eligible' => true],
        ]);

        $extender->refundDeleted(null, [1, 2, 3]);

        self::assertSame([1, 3], $this->sent);
    }

    /**
     * Видалення — не статус: налаштування «статуси для повернення» тут не
     * питають, бо покупка видаленого замовлення неправдива за будь-якого статусу.
     */
    public function testRefundDoesNotDependOnConfiguredStatuses(): void
    {
        $extender = $this->buildExtender([(object) ['id' => 7, 'eligible' => true]], autoStatusIds: []);

        $extender->refundDeleted(null, [7]);

        self::assertSame([7], $this->sent);
    }

    public function testSingleIdAndEmptyInputAreHandled(): void
    {
        $extender = $this->buildExtender([(object) ['id' => 5, 'eligible' => true]]);

        $extender->refundDeleted(null, []);
        $extender->refundDeleted(null, null);
        self::assertSame([], $this->sent);

        $extender->refundDeleted(null, 5);
        self::assertSame([5], $this->sent);
    }

    /**
     * @param list<object> $orders
     * @param list<int> $autoStatusIds
     */
    private function buildExtender(array $orders, array $autoStatusIds = [5]): BackendExtender
    {
        $refundHelper = $this->createStub(RefundHelper::class);
        $refundHelper->method('autoStatusIds')->willReturn($autoStatusIds);
        $refundHelper->method('isEligible')->willReturnCallback(static fn (object $o): bool => $o->eligible);
        $refundHelper->method('send')->willReturnCallback(function (object $o): bool {
            $this->sent[] = $o->id;
            return true;
        });

        $ordersEntity = $this->createStub(OrdersEntity::class);
        $ordersEntity->method('noLimit')->willReturnSelf();
        $ordersEntity->method('find')->willReturnCallback(
            static fn (array $filter): array => array_values(array_filter(
                $orders,
                static fn (object $o): bool => in_array($o->id, (array) $filter['id'], true)
            ))
        );

        $entityFactory = $this->createStub(EntityFactory::class);
        $entityFactory->method('get')->willReturn($ordersEntity);

        $_POST = [];
        $request = new Request();
        $logger = new NullLogger();

        $extender = (new ReflectionClass(BackendExtender::class))->newInstanceWithoutConstructor();
        Closure::bind(
            function () use ($entityFactory, $refundHelper, $request, $logger) {
                $this->entityFactory = $entityFactory;
                $this->refundHelper = $refundHelper;
                $this->request = $request;
                $this->logger = $logger;
            },
            $extender,
            BackendExtender::class
        )();

        return $extender;
    }
}
