<?php

namespace Modules\Sviat\Analytics;

use Closure;
use Okay\Core\EntityFactory;
use Okay\Core\Request;
use Okay\Modules\Sviat\Analytics\Extenders\BackendExtender;
use Okay\Modules\Sviat\Analytics\Helpers\RefundHelper;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;

/**
 * Хук статусу отримує замовлення, зібране з POST (`postOrder()`), а не рядок із
 * бази. Полів, яких немає у формі картки, там немає взагалі — status_id серед
 * них.
 *
 * Звертання до відсутньої властивості в PHP 8 друкує Warning просто в тіло
 * відповіді, після чого Response уже не може виставити жодного заголовка:
 * сторінка збереження замовлення сипле «headers already sent» і втрачає
 * редирект.
 */
class OrderStatusHookTest extends TestCase
{
    public function testHookSurvivesOrderWithoutStatusId(): void
    {
        $order = new \stdClass();
        $order->id = 42;
        // status_id немає навмисно — саме таким його віддає postOrder()

        $extender = $this->buildExtender();

        // PHPUnit не перетворює Warning на виняток у цій збірці, тож ловимо самі:
        // мовчазний тест тут доводив би лише те, що попередження не заважає
        // виконанню, а воно заважає — воно вже в тілі відповіді.
        set_error_handler(static function (int $severity, string $message): bool {
            throw new \ErrorException($message, 0, $severity);
        });

        try {
            $extender->updateOrderStatus(true, $order, 5);
        } finally {
            restore_error_handler();
        }

        $this->addToAssertionCount(1);
    }

    /** Замовлення без id хук не цікавить незалежно від решти. */
    public function testHookIgnoresOrderWithoutId(): void
    {
        $extender = $this->buildExtender();

        set_error_handler(static function (int $severity, string $message): bool {
            throw new \ErrorException($message, 0, $severity);
        });

        try {
            $extender->updateOrderStatus(true, new \stdClass(), 5);
            $extender->updateOrderStatus(false, (object)['id' => 1], 5);
        } finally {
            restore_error_handler();
        }

        $this->addToAssertionCount(1);
    }

    private function buildExtender(): BackendExtender
    {
        $refundHelper = $this->createStub(RefundHelper::class);
        // Порожній список статусів зупиняє хук одразу після перевірки переходу —
        // далі перевіряти нічого, а тест лишається про саму ту перевірку.
        $refundHelper->method('autoStatusIds')->willReturn([]);

        $entityFactory = $this->createStub(EntityFactory::class);
        // Справжній Request: у нього є метод method(), і заглушку з такою назвою
        // PHPUnit створити не може.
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
