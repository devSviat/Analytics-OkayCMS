<?php

namespace Modules\Sviat\Analytics;

require_once __DIR__ . '/Support/MpStubServer.php';

use Modules\Sviat\Analytics\Support\MpStubServer;
use Okay\Core\Settings;
use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * «Не надіслано» лише коли запит точно не дійшов до Google: тоді замовлення лишається без позначки й
 * дошлеться при відкритті картки. Будь-що інше вважається надісланим, бо повтор дав би дубль покупки.
 */
class MpCollectDeliveryTest extends TestCase
{
    private const string SECRET = 'not-a-real-secret';

    /** @var array<string, string|false> */
    private array $env = [];

    private ?MpStubServer $server = null;

    protected function setUp(): void
    {
        foreach (['APP_ENV', 'PRODUCTION_DOMAIN'] as $name) {
            $this->env[$name] = getenv($name);
        }
        putenv('APP_ENV=prod');
        putenv('PRODUCTION_DOMAIN=');
    }

    protected function tearDown(): void
    {
        $this->server?->stop();
        foreach ($this->env as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }

    /** @return iterable<string, array{int, int, int, bool}> */
    public static function outcomes(): iterable
    {
        yield '2xx' => [0, 300, 204, true];
        yield '4xx: повтор не виправить' => [0, 300, 400, true];
        yield '5xx' => [0, 300, 503, false];
        yield '429' => [0, 300, 429, false];
        yield 'DNS' => [6, 0, 0, false];
        yield 'з\'єднання' => [7, 0, 0, false];
        yield 'TLS' => [60, 0, 0, false];
        yield 'таймаут до відправки тіла' => [28, 0, 0, false];
        yield 'таймаут після відправленого тіла: ризик дубля' => [28, 300, 0, true];
    }

    #[DataProvider('outcomes')]
    public function testOutcome(int $errno, int $uploaded, int $httpCode, bool $delivered): void
    {
        self::assertSame($delivered, AnalyticsHelper::delivered($errno, $uploaded, $httpCode));
    }

    /** @return iterable<string, array{int, bool}> */
    public static function responses(): iterable
    {
        yield '204' => [204, true];
        yield '400' => [400, true];
        yield '503' => [503, false];
        yield '429' => [429, false];
    }

    #[DataProvider('responses')]
    public function testHttpResponseDecides(int $status, bool $sent): void
    {
        $this->server = MpStubServer::start();
        $log = self::logger();

        $result = new AnalyticsHelper(self::settings(), $log, $this->server->url($status))->mp_collect(self::purchase());

        self::assertSame($sent, $result);
        self::assertCount(1, $this->server->requests(), 'запит дійшов до підміни');
        if ($sent) {
            self::assertSame([], $log->lines);
        } else {
            self::assertCount(1, $log->lines);
            self::assertStringStartsWith('warning: ', $log->lines[0]);
            self::assertStringContainsString('purchase', $log->lines[0]);
            self::assertStringContainsString('transaction_id 42', $log->lines[0]);
            self::assertStringContainsString('HTTP ' . $status, $log->lines[0]);
            self::assertStringNotContainsString(self::SECRET, $log->lines[0]);
        }
    }

    public function testRefusedConnectionIsNotSent(): void
    {
        $log = self::logger();
        $endpoint = 'http://127.0.0.1:' . MpStubServer::freePort() . '/mp/collect';

        self::assertFalse(new AnalyticsHelper(self::settings(), $log, $endpoint)->mp_collect(self::purchase()));
        self::assertCount(1, $log->lines);
        self::assertStringContainsString('curl errno ' . CURLE_COULDNT_CONNECT, $log->lines[0]);
    }

    /** @return array<string, mixed> */
    private static function purchase(): array
    {
        return ['client_id' => '1.2', 'events' => [['name' => 'purchase', 'params' => ['transaction_id' => 42]]]];
    }

    private static function settings(): Settings
    {
        return new class extends Settings {
            public function __construct()
            {
            }

            public function get($param)
            {
                return match ($param) {
                    'sviat__analytics__ga_api_secret' => MpCollectDeliveryTest::secret(),
                    'sviat__analytics__ga_measurement_id' => 'G-TEST0000',
                    default => null,
                };
            }
        };
    }

    public static function secret(): string
    {
        return self::SECRET;
    }

    private static function logger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->lines[] = $level . ': ' . $message;
            }
        };
    }
}
