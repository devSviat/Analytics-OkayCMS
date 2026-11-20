<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\Request;
use Okay\Core\Settings;
use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Копія робочої бази на локальному стенді чи стенді розробки несе живий ключ GA4. Адреса сайту там
 * не завжди виказує копію (у консолі адреси немає, стенд може мати справжній домен), тож оточення
 * каже прямо: APP_ENV=dev задає локальний стек, PRODUCTION_DOMAIN — стенд розробки. Без цих змінних
 * (звичайний хостинг) аналітика працює як раніше.
 */
class LiveEnvironmentTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $saved = [];
    private ?string $savedHost = null;

    protected function setUp(): void
    {
        foreach (['APP_ENV', 'PRODUCTION_DOMAIN'] as $name) {
            $this->saved[$name] = getenv($name);
        }
        // Порожній домен Request бере з HTTP_HOST, а інші тести його лишають: консоль — це без хоста.
        $this->savedHost = $_SERVER['HTTP_HOST'] ?? null;
        unset($_SERVER['HTTP_HOST']);
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
        Request::setDomain('');
        if ($this->savedHost !== null) {
            $_SERVER['HTTP_HOST'] = $this->savedHost;
        }
    }

    /** @return iterable<string, array{array<string, string>, bool}> */
    public static function environments(): iterable
    {
        yield 'production stack' => [['APP_ENV' => 'prod', 'PRODUCTION_DOMAIN' => ''], true];
        yield 'plain hosting, no variables' => [[], true];
        yield 'local stack' => [['APP_ENV' => 'dev'], false];
        yield 'stage: production domain is set' => [['APP_ENV' => 'prod', 'PRODUCTION_DOMAIN' => 'example.com'], false];
        yield 'blank production domain is not stage' => [['APP_ENV' => 'prod', 'PRODUCTION_DOMAIN' => '  '], true];
    }

    #[DataProvider('environments')]
    public function testEnvironmentDecides(array $env, bool $live): void
    {
        self::assertSame($live, AnalyticsHelper::isLiveEnvironment($env));
    }

    /** У консолі адреси немає: саме так локальний `make scheduler` міг надіслати живу покупку. */
    public function testNothingIsSentFromConsoleOnLocalStack(): void
    {
        putenv('APP_ENV=dev');
        putenv('PRODUCTION_DOMAIN');
        Request::setDomain('');

        self::assertFalse(AnalyticsHelper::eventsAllowed());
        self::assertFalse(new AnalyticsHelper($this->settings())->mp_collect(['client_id' => '1', 'events' => [['name' => 'purchase', 'params' => []]]]));
    }

    public function testProductionConsoleStillSends(): void
    {
        putenv('APP_ENV=prod');
        putenv('PRODUCTION_DOMAIN=');
        Request::setDomain('');

        self::assertTrue(AnalyticsHelper::eventsAllowed());
    }

    /**
     * Адреса сайту нічого не вирішує: reverse proxy без `proxy_set_header Host` передає PHP внутрішню адресу,
     * і робочий сайт, який вгадували б за нею, мовчки перестав би слати події.
     */
    public function testProductionBehindProxyWithInternalHostSends(): void
    {
        putenv('APP_ENV=prod');
        putenv('PRODUCTION_DOMAIN=');

        foreach (['127.0.0.1:8080', 'localhost', 'php-fpm', 'shop.local'] as $host) {
            Request::setDomain($host);
            self::assertTrue(AnalyticsHelper::eventsAllowed(), $host);
        }
    }

    /** Перемикач у налаштуваннях модуля вмикає події на копії; за замовчуванням вимкнений. */
    public function testSwitchAllowsEventsFromCopy(): void
    {
        putenv('APP_ENV=dev');
        Request::setDomain('');

        self::assertFalse(AnalyticsHelper::eventsAllowed());
        self::assertTrue(AnalyticsHelper::eventsAllowed(sendFromCopy: true));
        self::assertFalse(AnalyticsHelper::sendFromCopy($this->settings()), 'не задано — вимкнено');
    }

    /** На робочому сайті перемикача немає: збереження форми там не може його ввімкнути. */
    public function testSwitchIsShownOnlyOnCopies(): void
    {
        $template = (string) file_get_contents(__DIR__ . '/../../../../Okay/Modules/Sviat/Analytics/Backend/design/html/analytics.tpl');
        $if = strpos($template, '{if $analytics_off_reason}', (int) strpos($template, '<form'));
        $field = strpos($template, 'name="send_from_copy"');

        self::assertNotFalse($if);
        self::assertGreaterThan($if, $field);
        self::assertLessThan(strpos($template, '{/if}', $field), $field);
    }

    /** Без живого оточення GTM і піксель у вітрину не вставляються: інакше браузер шле події сам. */
    public function testStorefrontTagsDependOnLiveFlag(): void
    {
        $module = __DIR__ . '/../../../../Okay/Modules/Sviat/Analytics/design/html/';
        foreach (['code_after_head.tpl', 'code_start_body.tpl'] as $file) {
            self::assertStringStartsWith('{if $sviat_analytics_live}', ltrim((string) file_get_contents($module . $file)), $file);
        }
    }

    private function settings(): Settings
    {
        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(static fn(string $name) => match ($name) {
            'sviat__analytics__ga_api_secret' => 'not-a-real-secret',
            'sviat__analytics__ga_measurement_id' => 'G-TEST0000',
            default => null,
        });

        return $settings;
    }
}
