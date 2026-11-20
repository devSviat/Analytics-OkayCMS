<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\Settings;
use Okay\Modules\Sviat\Analytics\Backend\Controllers\AnalyticsAdmin;
use Okay\Modules\Sviat\Analytics\Settings\TrackingIds;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ID GTM і Measurement ID друкуються на вітрині в JS. Адмінка без autoescape, тож формат
 * перевіряється при збереженні, а хибне значення не затирає збереженого.
 */
class TrackingIdsTest extends TestCase
{
    #[DataProvider('validGtm')]
    public function testValidGtmIdIsNormalised(mixed $posted, string $expected): void
    {
        self::assertSame($expected, TrackingIds::gtm($posted));
    }

    /** @return array<string, array{mixed, string}> */
    public static function validGtm(): array
    {
        return [
            'як у GTM'           => ['GTM-AB12CD3', 'GTM-AB12CD3'],
            'малими й з пробілом' => ['  gtm-ab12cd3 ', 'GTM-AB12CD3'],
            'порожнє вимикає'    => ['', ''],
        ];
    }

    #[DataProvider('invalidGtm')]
    public function testInvalidGtmIdIsRejected(mixed $posted): void
    {
        self::assertNull(TrackingIds::gtm($posted));
    }

    /** @return array<string, array{mixed}> */
    public static function invalidGtm(): array
    {
        return [
            'без префікса'   => ['AB12CD3'],
            'лапка'          => ["GTM-AB12'-alert(1)-'"],
            'тег'            => ['GTM-AB</script>'],
            'Measurement ID' => ['G-AB12CD34EF'],
            'масив'          => [['GTM-AB12CD3']],
        ];
    }

    public function testMeasurementId(): void
    {
        self::assertSame('G-AB12CD34EF', TrackingIds::measurementId(' g-ab12cd34ef '));
        self::assertSame('', TrackingIds::measurementId(''));
        self::assertNull(TrackingIds::measurementId('GTM-AB12CD3'));
        self::assertNull(TrackingIds::measurementId("G-AB12'"));
        self::assertNull(TrackingIds::measurementId('UA-12345-1'));
    }

    public function testApiSecret(): void
    {
        self::assertSame('test-secret_0000', TrackingIds::apiSecret(' test-secret_0000 '));
        self::assertSame('', TrackingIds::apiSecret(''));
        self::assertSame('', TrackingIds::apiSecret(null));
        self::assertNull(TrackingIds::apiSecret('short'));
        self::assertNull(TrackingIds::apiSecret('test0000aB3dE6fGh9&debug=1debug=1'));
    }

    public function testInvalidIdKeepsSavedValueAndIsReported(): void
    {
        [$written, $rejected] = $this->saveValidated('gtm_id', 'GTM-<b>', TrackingIds::gtm(...));

        self::assertSame([], $written);
        self::assertSame(['gtm_id' => 'GTM-<b>'], $rejected);
    }

    public function testValidIdIsSaved(): void
    {
        [$written, $rejected] = $this->saveValidated('ga_measurement_id', 'g-ab12cd34ef', TrackingIds::measurementId(...));

        self::assertSame(['sviat__analytics__ga_measurement_id' => 'G-AB12CD34EF'], $written);
        self::assertSame([], $rejected);
    }

    /** Поле секрету завжди приходить порожнім: порожнє — «не змінювати», а не «стерти». */
    public function testEmptySecretKeepsTheSavedOne(): void
    {
        foreach (['', '   ', null] as $posted) {
            self::assertSame([[], []], $this->saveSecret($posted));
        }
    }

    /** Відхилений секрет не зберігається і не показується назад у HTML. */
    public function testInvalidSecretIsRejectedWithoutEcho(): void
    {
        self::assertSame([[], ['ga_api_secret' => '']], $this->saveSecret('bad secret with spaces'));
    }

    public function testNewSecretIsSaved(): void
    {
        self::assertSame(
            [['sviat__analytics__ga_api_secret' => 'test-secret_0000'], []],
            $this->saveSecret('test-secret_0000')
        );
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function saveValidated(string $key, mixed $posted, callable $normalize): array
    {
        return $this->call('saveValidated', $key, $posted, $normalize);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function saveSecret(mixed $posted): array
    {
        return $this->call('saveApiSecret', $posted, null);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function call(string $method, mixed ...$args): array
    {
        $written = [];
        $settings = $this->createStub(Settings::class);
        $settings->method('set')->willReturnCallback(function ($param, $value) use (&$written) {
            $written[$param] = $value;
        });

        $admin = new AnalyticsAdmin(null, '', '');
        new \ReflectionProperty($admin, 'settings')->setValue($admin, $settings);
        new \ReflectionMethod(AnalyticsAdmin::class, $method)->invoke($admin, ...$args);

        return [$written, new \ReflectionProperty($admin, 'rejected')->getValue($admin)];
    }
}
