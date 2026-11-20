<?php

namespace Modules\Sviat\Analytics;

require_once __DIR__ . '/Support/TemplateSmarty.php';

use Modules\Sviat\Analytics\Support\TemplateSmarty;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * analytics.js їде в спільному footer-бандлі. Глобальна змінна, яку він читає
 * на верхньому рівні й яку шаблон не оголосив, кидає ReferenceError і зупиняє
 * решту бандла - скрипти інших модулів не запускаються.
 *
 * JS-оточення в наборі немає, тож тест рендерить справжній шаблон і звіряє
 * оголошені змінні зі змінними, які скрипт читає поза обробниками.
 */
class HeadScriptGlobalsTest extends TestCase
{
    private const string MODULE_DIR = '/Okay/Modules/Sviat/Analytics';

    /** Читаються на верхньому рівні analytics.js на будь-якій сторінці. */
    private const array TOP_LEVEL_GLOBALS = ['route_name', 'controller', 'ga4_analytics'];

    #[DataProvider('modeProvider')]
    public function testEveryTopLevelGlobalIsDeclared(bool $live): void
    {
        $declared = self::declaredVars($this->render($live, 'main', 'MainController'));

        foreach (self::TOP_LEVEL_GLOBALS as $name) {
            self::assertContains($name, $declared, "analytics.js читає {$name}, а шаблон його не оголосив");
        }
    }

    /** @return array<string, array{bool}> */
    public static function modeProvider(): array
    {
        return ['аналітика активна' => [true], 'копія сайту' => [false]];
    }

    /**
     * На копії маршрут порожній: так жодна гілка за маршрутом не доходить до
     * order_* і не смикає ендпоінт purchase, а самих order_* там немає.
     */
    public function testCopySkipsRouteBranchesEvenOnOrderPage(): void
    {
        $html = $this->render(false, 'order', 'OrderController');

        self::assertMatchesRegularExpression("~var route_name = '';~", $html);
        self::assertStringNotContainsString('order_url', $html);
    }

    public function testLiveKeepsRealRoute(): void
    {
        $html = $this->render(true, 'product', 'ProductController');

        self::assertStringContainsString("var route_name = 'product';", $html);
        self::assertStringContainsString("var controller = 'ProductController';", $html);
    }

    /** Список у тесті має відповідати скрипту, інакше перевірка нічого не тримає. */
    public function testListedGlobalsAreReallyReadAtTopLevel(): void
    {
        $js = file_get_contents(self::root() . self::MODULE_DIR . '/design/js/analytics.js');
        self::assertIsString($js);

        self::assertStringContainsString("\nif (route_name === 'product')", $js);
        self::assertStringContainsString("\nif (ga4_analytics && ['order', 'cart'].indexOf(route_name) < 0)", $js);
        self::assertStringContainsString("\nif (ga4_analytics && controller == 'CartController'", $js);
        self::assertStringContainsString("\nif (ga4_analytics && route_name === 'order' && order_url", $js);
    }

    /** @return list<string> */
    private static function declaredVars(string $html): array
    {
        preg_match_all('~\bvar\s+([A-Za-z_$][\w$]*)~', $html, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * Адмінка без autoescape, а ID контейнера потрапляє в рядок JS і в адресу iframe. Значення з
     * бази старших версій не проходило перевірки формату, тож вивід мусить бути екранований сам.
     */
    public function testContainerIdIsEscapedOnOutput(): void
    {
        $evil = "GTM-X');alert(1)//\"></iframe><script>alert(2)</script>";
        $head = $this->render(true, 'main', 'MainController', $evil);
        $body = $this->render(true, 'main', 'MainController', $evil, 'code_start_body.tpl');

        self::assertStringContainsString("var ga4_analytics = true;", $head);
        self::assertDoesNotMatchRegularExpression("~(?<!\\\\)'\\);alert\\(1\\)~", $head);
        self::assertStringNotContainsString('<script>alert(2)', $head);
        self::assertStringNotContainsString('"></iframe><script>', $body);
        self::assertStringContainsString('ns.html?id=GTM-X', $body);
    }

    private function render(bool $live, string $routeName, string $controller, string $gtmId = '', string $template = 'code_after_head.tpl'): string
    {
        $smarty = TemplateSmarty::create(
            [self::root() . self::MODULE_DIR . '/design/html'],
            sys_get_temp_dir() . '/okaycms-analytics-head-tpl-' . getmypid()
        );
        $smarty->assign('sviat_analytics_live', $live);
        $smarty->assign('settings', (object)[
            'sviat__analytics__gtm_id' => $gtmId,
            'sviat__analytics__gtm_first_party' => '',
            'sviat__analytics__gtm_gateway_path' => '',
        ]);
        $smarty->assign('route_name', $routeName);
        $smarty->assign('controller', $controller);
        $smarty->assign('order', null);
        $smarty->assign('cart', null);

        return $smarty->fetch($template);
    }

    private static function root(): string
    {
        return dirname(__DIR__, 4);
    }
}
