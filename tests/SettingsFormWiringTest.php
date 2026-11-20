<?php

namespace Modules\Sviat\Analytics;

use Okay\Modules\Sviat\Analytics\Backend\Controllers\AnalyticsAdmin;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Поле, яке є у формі, але не в SETTINGS контролера, зберігається нікуди: форма
 * приймає POST, редіректить із «збережено», а перемикач повертається у вихідний
 * стан. Помилки при цьому немає ніде.
 *
 * Зворотний бік теж помилка: ключ у SETTINGS без поля у формі затирає значення
 * порожнім щоразу, коли сторінку зберігають.
 */
class SettingsFormWiringTest extends TestCase
{
    /** Поля, які контролер розбирає окремо, а не через SETTINGS. */
    private const HANDLED_APART = [
        'session_id', 'gtm_id', 'gtm_source', 'gtm_gateway_path', 'ga_measurement_id', 'ga_api_secret', 'clear_ga_api_secret',
        'refund_status_ids',
    ];

    /** session_id до налаштувань не належить: це токен форми. */
    private const NOT_A_SETTING = ['session_id'];

    public function testEveryFormFieldIsSavedByTheController(): void
    {
        $inForm = self::formFields();

        self::assertNotEmpty($inForm, 'полів не знайшлося — зламався сам збір, а не форма');

        foreach ($inForm as $name) {
            self::assertContains(
                $name,
                self::controllerSettings(),
                sprintf('поле %s є у формі, але контролер його не зберігає', $name)
            );
        }
    }

    public function testEverySavedSettingHasAFieldInTheForm(): void
    {
        foreach (self::controllerSettings() as $name) {
            self::assertContains(
                $name,
                self::formFields(),
                sprintf('%s зберігається контролером, але поля в формі немає — значення затреться', $name)
            );
        }
    }

    /** @return list<string> */
    private static function formFields(): array
    {
        $tpl = dirname((string) (new ReflectionClass(AnalyticsAdmin::class))->getFileName(), 2)
            . '/design/html/analytics.tpl';

        preg_match_all('/name="([a-z_]+)(\[\])?"/', (string) file_get_contents($tpl), $m);

        return array_values(array_diff(array_unique($m[1]), self::HANDLED_APART));
    }

    /**
     * HANDLED_APART вимикає перевірку для поля, тож сам список має бути чесним:
     * без цього досить дописати туди назву — і поле мовчки нікуди не збережеться.
     */
    public function testFieldsHandledApartAreActuallyReadByTheController(): void
    {
        $source = (string) file_get_contents(
            (string) (new ReflectionClass(AnalyticsAdmin::class))->getFileName()
        );

        foreach (array_diff(self::HANDLED_APART, self::NOT_A_SETTING) as $name) {
            self::assertStringContainsString(
                sprintf("post('%s')", $name),
                $source,
                sprintf('%s значиться як оброблене окремо, але контролер його не читає', $name)
            );
        }
    }

    /** @return list<string> */
    private static function controllerSettings(): array
    {
        return (new ReflectionClass(AnalyticsAdmin::class))->getConstant('SETTINGS');
    }
}
