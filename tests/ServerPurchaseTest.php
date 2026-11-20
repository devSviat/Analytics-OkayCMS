<?php

namespace Modules\Sviat\Analytics;

require_once __DIR__ . '/Support/MpStubServer.php';

use Modules\Sviat\Analytics\Support\MpStubServer;
use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\Settings;
use Okay\Entities\CurrenciesEntity;
use Okay\Entities\OrdersEntity;
use Okay\Entities\PurchasesEntity;
use Okay\Modules\Sviat\Analytics\Extenders\FrontExtender;
use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use Okay\Modules\Sviat\Analytics\Helpers\RefundHelper;
use Okay\Modules\Sviat\Analytics\Integration\VisitorIds;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Серверний purchase: позначка оплати, перегляд картки як повтор і позначка «надіслано» лише за фактом
 * відправки. Google підмінено локальним сервером.
 */
class ServerPurchaseTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $env = [];

    private MpStubServer $server;

    /** @var array<int, object> */
    private array $orders = [];

    /** @var list<array{int, array<string, mixed>}> */
    private array $updates = [];

    protected function setUp(): void
    {
        foreach (['APP_ENV', 'PRODUCTION_DOMAIN'] as $name) {
            $this->env[$name] = getenv($name);
        }
        putenv('APP_ENV=prod');
        putenv('PRODUCTION_DOMAIN=');
        $this->server = MpStubServer::start();
        $this->orders = [1 => self::order(1), 2 => self::order(2)];
    }

    protected function tearDown(): void
    {
        $this->server->stop();
        foreach ($this->env as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }

    public function testEveryOrderMarkedPaidIsSent(): void
    {
        $this->extender()->sendAnalyticsPurchaseOnPaid(null, [1, 2], true);

        self::assertSame(['1', '2'], $this->sentTransactions());
        self::assertSame([[1, ['analytics_sent' => 10]], [2, ['analytics_sent' => 10]]], $this->updates);
    }

    public function testUnmarkingPaymentSendsNothing(): void
    {
        $this->extender()->sendAnalyticsPurchaseOnPaid(null, [1], false);

        self::assertSame([], $this->sentTransactions());
        self::assertSame([], $this->updates);
    }

    /** З «після оплати» перегляд картки дошле оплачене замовлення, а неоплачене — ні. */
    public function testOrderViewRetriesPaidOrderWithAfterPayment(): void
    {
        $extender = $this->extender(afterPayment: true);

        $extender->sendAnalyticsPurchaseOnOrderView((object) ['paid' => 0], 1);
        self::assertSame([], $this->sentTransactions(), 'неоплачене чекає');

        $extender->sendAnalyticsPurchaseOnOrderView((object) ['paid' => 1], 1);
        self::assertSame(['1'], $this->sentTransactions());
    }

    /** Google відповів 503: позначки «надіслано» немає, і наступний перегляд картки пробує знову. */
    public function testFailedSendStaysUnsentAndRetries(): void
    {
        $this->extender(status: 503)->sendAnalyticsPurchaseOnOrderView(null, 1);
        self::assertSame([[1, ['analytics_sent' => 0]]], $this->updates);

        $this->extender()->sendAnalyticsPurchaseOnOrderView(null, 1);
        self::assertSame(['1', '1'], $this->sentTransactions());
        self::assertSame([1, ['analytics_sent' => 10]], $this->updates[1]);
    }

    public function testSessionIdOnlyWhenKnown(): void
    {
        $this->orders[2]->sid = '';
        $this->extender()->sendAnalyticsPurchaseOnPaid(null, [1, 2], true);

        $params = array_map(static fn(array $r): array => $r['body']['events'][0]['params'], $this->server->requests());
        self::assertSame('1700000000', $params[0]['session_id'] ?? null);
        self::assertArrayNotHasKey('session_id', $params[1]);
    }

    public function testRefundWithoutSessionHasNoSessionId(): void
    {
        $order = (object) ['id' => 1, 'cid' => '1.2', 'sid' => null, 'user_id' => 0, 'separate_delivery' => 0, 'delivery_price' => 0];

        self::assertTrue(new RefundHelper($this->entityFactory(), $this->analytics(204), $this->settings(false))->send($order));
        self::assertArrayNotHasKey('session_id', $this->server->requests()[0]['body']['events'][0]['params']);
    }

    private function extender(bool $afterPayment = false, int $status = 204): FrontExtender
    {
        $settings = $this->settings($afterPayment);

        return new FrontExtender(
            $this->entityFactory(),
            $this->createStub(Design::class),
            $settings,
            $this->analytics($status, $settings),
            new VisitorIds($settings),
        );
    }

    private function analytics(int $status, ?Settings $settings = null): AnalyticsHelper
    {
        return new AnalyticsHelper($settings ?? $this->settings(false), new NullLogger(), $this->server->url($status));
    }

    /** @return list<string> */
    private function sentTransactions(): array
    {
        return array_map(
            static fn(array $r): string => (string) $r['body']['events'][0]['params']['transaction_id'],
            $this->server->requests()
        );
    }

    private function entityFactory(): EntityFactory
    {
        $orders = $this->createStub(OrdersEntity::class);
        $orders->method('findOne')->willReturnCallback(fn(array $filter) => $this->orders[$filter['id']] ?? false);
        $orders->method('update')->willReturnCallback(function ($id, $data) {
            $this->updates[] = [$id, $data];
            $this->orders[$id]->analytics_sent = $data['analytics_sent'] ?? $this->orders[$id]->analytics_sent;

            return $id;
        });

        $purchases = $this->createStub(PurchasesEntity::class);
        $purchases->method('find')->willReturn([(object) [
            'id' => 1, 'product_id' => 0, 'variant_id' => 19, 'product_name' => 'Item', 'variant_name' => '',
            'amount' => 1, 'price' => 100, 'undiscounted_price' => 100,
        ]]);

        $currencies = $this->createStub(CurrenciesEntity::class);
        $currencies->method('getMainCurrency')->willReturn((object) ['code' => 'UAH']);

        $any = $this->createStub(\Okay\Core\Entity\Entity::class);

        $factory = $this->createStub(EntityFactory::class);
        $factory->method('get')->willReturnCallback(fn(string $class) => match ($class) {
            OrdersEntity::class => $orders,
            PurchasesEntity::class => $purchases,
            CurrenciesEntity::class => $currencies,
            default => $any,
        });

        return $factory;
    }

    private function settings(bool $afterPayment): Settings
    {
        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(static fn(string $name) => match ($name) {
            'sviat__analytics__ga_api_secret' => 'not-a-real-secret',
            'sviat__analytics__ga_measurement_id' => 'G-TEST0000',
            'sviat__analytics__after_payment' => $afterPayment ? 1 : 0,
            default => null,
        });

        return $settings;
    }

    private static function order(int $id): object
    {
        return (object) [
            'id' => $id, 'cid' => '1.2', 'sid' => '1700000000', 'analytics_sent' => 0, 'paid' => 0, 'user_id' => 0,
            'date' => date('Y-m-d H:i:s'), 'delivery_price' => 0, 'total_price' => 100, 'ip' => '203.0.113.1',
        ];
    }
}
