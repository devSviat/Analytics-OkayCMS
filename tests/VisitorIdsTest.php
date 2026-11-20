<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\Settings;
use Okay\Modules\Sviat\Analytics\Integration\VisitorIds;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * client_id і сесія з cookie GA4 йдуть у varchar(100) і в Measurement Protocol, тож проходить лише
 * значення формату GA4; усе інше — null, ніби cookie немає.
 */
class VisitorIdsTest extends TestCase
{
    private const string STREAM_COOKIE = '_ga_TEST0000';

    /** @var array<string, mixed> */
    private array $cookies = [];

    protected function setUp(): void
    {
        $this->cookies = $_COOKIE;
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->cookies;
    }

    /** @return iterable<string, array{mixed, ?string}> */
    public static function clientIds(): iterable
    {
        yield 'домен першого рівня' => ['GA1.1.1234567890.1700000000', '1234567890.1700000000'];
        yield 'www' => ['GA1.2.1234567890.1700000000', '1234567890.1700000000'];
        yield 'немає cookie' => [null, null];
        yield 'розмітка' => ['GA1.1.<script>x', null];
        yield 'хвіст після id' => ['GA1.1.123.456.789', null];
        yield 'інша версія' => ['GA2.1.123.456', null];
        yield 'довге значення' => ['GA1.1.' . str_repeat('1', 150) . '.1', null];
        yield 'масив замість рядка' => [['GA1.1.1.1'], null];
    }

    #[DataProvider('clientIds')]
    public function testClientId(mixed $cookie, ?string $expected): void
    {
        if ($cookie !== null) {
            $_COOKIE['_ga'] = $cookie;
        }

        self::assertSame($expected, self::ids()->clientId());
    }

    /** @return iterable<string, array{mixed, ?string}> */
    public static function sessionIds(): iterable
    {
        yield 'GS2' => ['GS2.1.s1700000001$o14$g0$t1700000001$j60$l0$h123456789', '1700000001'];
        yield 'GS2 лише з id' => ['GS2.1.s1700000001', '1700000001'];
        yield 'GS1' => ['GS1.1.1700000001.14.0.1700000001.0.0.123456789', '1700000001'];
        yield 'немає cookie' => [null, null];
        yield 'сміття' => ['hello', null];
        yield 'розмітка після id' => ['GS2.1.s1700000001<script>', null];
        yield 'довгий id' => ['GS2.1.s' . str_repeat('9', 150) . '$o1', null];
        yield 'масив замість рядка' => [['GS2.1.s1'], null];
    }

    #[DataProvider('sessionIds')]
    public function testSessionId(mixed $cookie, ?string $expected): void
    {
        if ($cookie !== null) {
            $_COOKIE[self::STREAM_COOKIE] = $cookie;
        }

        self::assertSame($expected, self::ids()->sessionId());
    }

    /** Cookie потоку визначає Measurement ID: cookie іншого потоку цьому сайту не належить. */
    public function testSessionCookieOfAnotherStreamIsIgnored(): void
    {
        $_COOKIE['_ga_OTHER0000'] = 'GS2.1.s1700000001$o1';

        self::assertNull(self::ids()->sessionId());
        self::assertNull(self::ids('')->sessionId(), 'без Measurement ID сесії немає');
    }

    private static function ids(string $measurementId = 'G-TEST0000'): VisitorIds
    {
        return new VisitorIds(new class ($measurementId) extends Settings {
            public function __construct(private readonly string $measurementId)
            {
            }

            public function get($param)
            {
                return $param === 'sviat__analytics__ga_measurement_id' ? $this->measurementId : null;
            }
        });
    }
}
