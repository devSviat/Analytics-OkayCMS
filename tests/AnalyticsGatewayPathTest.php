<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\Settings;
use Okay\Modules\Sviat\Analytics\Backend\Controllers\AnalyticsAdmin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Шлях Google tag gateway: з нього тягнеться контейнер GTM замість
 * googletagmanager.com.
 *
 * Ціна помилки тут така сама, як у перемикача CDN: контейнер просто не
 * завантажиться, аналітика мовчки перестане збирати, а сайт лишиться на вигляд
 * здоровим. Тож усе, що не є шляхом у межах свого домену, не зберігається
 * і не затирає збереженого.
 */
class AnalyticsGatewayPathTest extends TestCase
{
    private function normalize(mixed $value): ?string
    {
        return (new \ReflectionMethod(AnalyticsAdmin::class, 'normalizeGatewayPath'))
            ->invoke(new AnalyticsAdmin(null, '', ''), $value);
    }

    #[DataProvider('acceptedPaths')]
    public function testPathIsNormalisedToLeadingSlashWithoutTrailingOne(mixed $posted, string $expected): void
    {
        self::assertSame($expected, $this->normalize($posted));
    }

    /** @return array<string, array{0: mixed, 1: string}> */
    public static function acceptedPaths(): array
    {
        return [
            'як у панелі CF'      => ['/gtag', '/gtag'],
            'без провідної косої' => ['gtag', '/gtag'],
            'з кінцевою косою'    => ['/gtag/', '/gtag'],
            'обидві косі'         => ['gtag/', '/gtag'],
            'пробіли по краях'    => ['  /gtag  ', '/gtag'],
            'вкладений шлях'      => ['/gtm/first-party', '/gtm/first-party'],
            // Шлях довільний: у панелі CF його вигадують, а не обирають зі списку.
            'довільне слово'      => ['/qwerty', '/qwerty'],
            'цифри й дефіс'       => ['/a1_b-c', '/a1_b-c'],
        ];
    }

    /**
     * Абсолютна адреса означала б інший третьосторонній домен — тобто рівно те,
     * від чого шлюз і рятує. Решта — те, з чого шлях не складається: значення
     * підставляється в рядок JS завантажувача без екранування.
     */
    #[DataProvider('rejectedValues')]
    public function testAnythingThatIsNotAnOwnDomainPathIsRejected(mixed $posted): void
    {
        self::assertNull($this->normalize($posted));
    }

    /** @return array<string, array{0: mixed}> */
    public static function rejectedValues(): array
    {
        return [
            'https'                => ['https://www.googletagmanager.com'],
            'без схеми, але з //'  => ['//evil.example/gtag'],
            'протокол усередині'   => ['/gtag?u=http://evil.example'],
            'пробіл усередині'     => ['/gt ag'],
            'одинарна лапка'       => ["/gt'-alert(1)-'ag"],
            'подвійна лапка'       => ['/gtag"'],
            'перехід рядка'        => ["/gt\nag"],
            'вихід угору'          => ['/../admin'],
            'масив'                => [['/gtag']],
        ];
    }

    /** Порожній шлях лишає завантаження з googletagmanager.com, а не ламає його. */
    public function testEmptyPathIsAValidStateMeaningThirdParty(): void
    {
        self::assertSame('', $this->normalize(''));
        self::assertSame('', $this->normalize('   '));
    }

    /**
     * Відхилене значення не затирає збережене: порожнє на його місці мовчки повернуло б
     * контейнер на googletagmanager.com, а сторінка казала б «збережено».
     */
    #[DataProvider('rejectedValues')]
    public function testRejectedValueKeepsTheSavedPathAndIsReported(mixed $posted): void
    {
        [$settings, $rejected] = $this->save('gateway', $posted);

        self::assertSame([], $settings);
        self::assertArrayHasKey('gtm_gateway_path', $rejected);
    }

    /** Шлюз без шляху — той самий googletagmanager.com під іншою назвою: це помилка, а не вибір. */
    public function testGatewayWithoutPathIsRejected(): void
    {
        foreach (['', '   ', null] as $posted) {
            [$settings, $rejected] = $this->save('gateway', $posted);
            self::assertSame([], $settings);
            self::assertArrayHasKey('gtm_gateway_path', $rejected);
        }
    }

    public function testValidPathIsSavedWithoutError(): void
    {
        [$settings, $rejected] = $this->save('gateway', 'gtag/');

        self::assertSame([
            'sviat__analytics__gtm_gateway_path' => '/gtag',
            'sviat__analytics__gtm_first_party' => 0,
        ], $settings);
        self::assertSame([], $rejected);
    }

    /** googletagmanager.com — це порожній шлях і вимкнений CDN. */
    public function testGoogleClearsPathAndCdn(): void
    {
        self::assertSame([[
            'sviat__analytics__gtm_gateway_path' => '',
            'sviat__analytics__gtm_first_party' => 0,
        ], []], $this->save('google', '/gtag'));
    }

    /** CDN не чіпає збережений шлях: повернення на шлюз не вимагає вписувати його заново. */
    public function testCdnKeepsSavedPath(): void
    {
        self::assertSame([['sviat__analytics__gtm_first_party' => 1], []], $this->save('cdn', 'whatever'));
    }

    /** Поля немає в POST або значення невідоме — збережене не чіпаємо. */
    public function testMissingOrUnknownSourceChangesNothing(): void
    {
        self::assertSame([[], []], $this->save(null, '/gtag'));
        self::assertSame([[], []], $this->save('elsewhere', '/gtag'));
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>} записані
     *         налаштування і відхилені поля
     */
    private function save(mixed $source, mixed $path): array
    {
        $written = [];

        $settings = $this->createStub(Settings::class);
        $settings->method('set')->willReturnCallback(function ($param, $value) use (&$written) {
            $written[$param] = $value;
        });

        $admin = new AnalyticsAdmin(null, '', '');
        new \ReflectionProperty($admin, 'settings')->setValue($admin, $settings);
        new \ReflectionMethod(AnalyticsAdmin::class, 'saveGtmSource')->invoke($admin, $source, $path);

        return [$written, new \ReflectionProperty($admin, 'rejected')->getValue($admin)];
    }
}
