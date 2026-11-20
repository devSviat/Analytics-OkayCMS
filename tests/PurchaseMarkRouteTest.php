<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\Request;
use Okay\Core\Settings;
use Okay\Entities\OrdersEntity;
use Okay\Modules\Sviat\Analytics\Controllers\AnalyticsController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Маршрут позначки покупки відкритий без сесії: ключем є лише адреса замовлення.
 * Позначка 10 зупиняє серверну покупку, 0 після серверної дає дубль, тож маршрут мусить
 * приймати лише POST зі своєї сторінки й лише піднімати позначку там, де браузер
 * справді шле purchase.
 */
class PurchaseMarkRouteTest extends TestCase
{
    private const string SITE = 'https://shop.example';

    /** @var array<string, mixed> */
    private array $serverBackup;

    /** @var list<array{int, array<string, mixed>}> */
    private array $updates = [];

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
        Request::setProtocol('https');
        Request::setDomain('shop.example');
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        Request::setProtocol('');
        Request::setDomain('');
    }

    public function testLegitimateCallFromTheOrderPageRaisesTheMarker(): void
    {
        self::assertSame(204, $this->call('POST', self::SITE, $this->order(0)));
        self::assertSame([[42, ['analytics_sent' => 10]]], $this->updates);
    }

    /** @return iterable<string, array{string, ?string, ?object, bool, int}> */
    public static function rejected(): iterable
    {
        $order = (object) ['id' => 42, 'url' => 'abc', 'analytics_sent' => 0, 'paid' => 0];

        yield 'GET за посиланням або картинкою' => ['GET', self::SITE, $order, false, 405];
        yield 'POST з чужого сайту' => ['POST', 'https://evil.example', $order, false, 403];
        yield 'POST без Origin і Referer' => ['POST', null, $order, false, 403];
        yield 'чуже або вигадане замовлення' => ['POST', self::SITE, null, false, 404];
        yield 'вже надіслано сервером' => ['POST', self::SITE, (object) (['analytics_sent' => 10] + (array) $order), false, 409];
        yield 'стара позначка 11' => ['POST', self::SITE, (object) (['analytics_sent' => 11] + (array) $order), false, 409];
        yield 'неоплачене з «після оплати»' => ['POST', self::SITE, $order, true, 409];
    }

    #[DataProvider('rejected')]
    public function testForgedOrUnneededCallChangesNothing(string $method, ?string $origin, ?object $order, bool $afterPayment, int $status): void
    {
        self::assertSame($status, $this->call($method, $origin, $order, $afterPayment));
        self::assertSame([], $this->updates);
    }

    public function testPaidOrderWithAfterPaymentIsMarked(): void
    {
        self::assertSame(204, $this->call('POST', self::SITE, $this->order(0, paid: 1), true));
        self::assertCount(1, $this->updates);
    }

    /** Старі версії писали -1 («у GA4 не надіслано») — браузер шле purchase і для них. */
    public function testLegacyNotSentMarkerIsRaised(): void
    {
        self::assertSame(204, $this->call('POST', self::SITE, $this->order(-1)));
    }

    private function order(int $sent, int $paid = 0): object
    {
        return (object) ['id' => 42, 'url' => 'abc', 'analytics_sent' => $sent, 'paid' => $paid];
    }

    private function call(string $method, ?string $origin, ?object $order, bool $afterPayment = false): int
    {
        unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER']);
        if ($origin !== null) {
            $_SERVER['HTTP_ORIGIN'] = $origin;
        }

        $orders = $this->createStub(OrdersEntity::class);
        $orders->method('findOne')->willReturnCallback(
            static fn(array $filter) => $order !== null && ($filter['url'] ?? null) === $order->url ? $order : false
        );
        $orders->method('update')->willReturnCallback(function ($id, $data) {
            $this->updates[] = [$id, $data];
            return $id;
        });

        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(
            static fn(string $key) => $key === 'sviat__analytics__after_payment' ? ($afterPayment ? '1' : '') : null
        );

        $controller = (new ReflectionClass(AnalyticsController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($controller, 'request'))->setValue($controller, new class ($method) extends Request {
            public function __construct(private readonly string $httpMethod)
            {
            }

            public function method($method = null)
            {
                return $method === null ? $this->httpMethod : strtolower((string) $method) === strtolower($this->httpMethod);
            }
        });

        return $controller->markPurchaseSent($orders, $settings, 'abc');
    }
}
