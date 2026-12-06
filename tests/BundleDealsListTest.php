<?php

namespace Modules\Sviat\Analytics;

use Composer\Autoload\ClassLoader;
use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\Languages;
use Okay\Core\Request;
use Okay\Core\Router;
use Okay\Core\Routes\RouteFactory;
use Okay\Entities\BrandsEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Modules\Sviat\Analytics\Extenders\FrontExtender;
use Okay\Modules\Sviat\Analytics\Init\Init;
use Okay\Modules\Sviat\BundleDeals\Extenders\FrontExtender as BundleFrontExtender;
use Okay\Modules\Sviat\BundleDeals\Helpers\BundleOffersHelper;
use Okay\Modules\Sviat\BundleDeals\Services\BundleOrigins;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Товари блоку «Разом дешевше» (Sviat/BundleDeals) мусять бути в okay.products: без цього
 * add_to_cart із кнопки «Купити разом» не знайде товар і не спрацює. BundleDeals необов'язковий.
 */
class BundleDealsListTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedStatics = [];

    private mixed $savedSession = null;

    private bool $hadSession = false;

    private ?string $savedIncludePath = null;

    private ?string $routesStubDir = null;

    /** @var array<string, mixed> */
    private array $jsVars = [];

    protected function setUp(): void
    {
        $this->hadSession = isset($_SESSION);
        $this->savedSession = $_SESSION ?? null;
        foreach ([[Router::class, 'routes'], [Router::class, 'routeFactory'], [Router::class, 'languages'], [Request::class, 'subDir']] as [$class, $name]) {
            $this->savedStatics[$class . '::' . $name] = new ReflectionProperty($class, $name)->getValue();
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedStatics as $key => $value) {
            [$class, $name] = explode('::', $key);
            new ReflectionProperty($class, $name)->setValue(null, $value);
        }
        if ($this->hadSession) {
            $_SESSION = $this->savedSession;
        } else {
            unset($_SESSION);
        }
        if ($this->savedIncludePath !== null) {
            set_include_path($this->savedIncludePath);
        }
        if ($this->routesStubDir !== null) {
            @unlink($this->routesStubDir . '/Okay/Core/config/routes.php');
        }
    }

    public function testOffersGoToProductsUnderTheBundleList(): void
    {
        $extender = $this->extender();

        $extender->addBundleDealsList([
            'offers' => [$this->offer(11, 'Фільтр', 110, 5), $this->offer(12, 'Засіб', 120, 0)],
        ]);

        $products = $this->jsVars['products'] ?? [];
        self::assertCount(2, $products);
        self::assertSame(['Разом дешевше', 'Разом дешевше'], array_column($products, 'item_list_name'));
        self::assertSame([1, 2], array_column($products, 'index'));
        self::assertSame([110, 120], array_column($products, 'item_id'));
        self::assertSame(['Фільтр', 'Засіб'], array_column($products, 'item_name'));
        self::assertSame(['Bosch', null], array_column($products, 'item_brand'));
        self::assertSame('/product/p11', $products[0]->href);
        self::assertSame([100.0, 100.0], array_column($products, 'price'));
    }

    public function testNoOffersAddNothing(): void
    {
        $extender = $this->extender();

        $extender->addBundleDealsList(['offers' => []]);
        $extender->addBundleDealsList(null);

        self::assertArrayNotHasKey('products', $this->jsVars);
    }

    public function testInitRegistersTheListWithBundleDeals(): void
    {
        if (!class_exists(BundleOffersHelper::class)) {
            self::markTestSkipped('Sviat/BundleDeals не встановлено');
        }
        $init = new RecordingQueueInit();

        new ReflectionMethod(Init::class, 'registerBundleDealsList')->invoke($init);

        self::assertSame(
            [[[BundleOffersHelper::class, 'forProduct'], [FrontExtender::class, 'addBundleDealsList']]],
            $init->queued
        );
    }

    /** Окремий процес: клас хелпера позначено відсутнім до першого завантаження, як без файлів BundleDeals. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testInitSkipsTheListWithoutBundleDeals(): void
    {
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            $missing = new ReflectionProperty(ClassLoader::class, 'missingClasses');
            $missing->setValue($loader, [BundleOffersHelper::class => true] + $missing->getValue($loader));
        }
        $init = new RecordingQueueInit();

        new ReflectionMethod(Init::class, 'registerBundleDealsList')->invoke($init);

        self::assertSame([], $init->queued);
    }

    /** analytics.js упізнає запит блоку за полем BundleDeals і ставить ту саму назву списку, що й PHP. */
    public function testScriptUsesTheSameListNameAndBundleRequestKey(): void
    {
        $script = (string) file_get_contents(
            dirname((string) new ReflectionClass(FrontExtender::class)->getFileName(), 2) . '/design/js/analytics.js'
        );

        self::assertStringContainsString("'" . FrontExtender::BUNDLE_DEALS_LIST . "'", $script);
        if (!class_exists(BundleFrontExtender::class)) {
            self::markTestSkipped('Sviat/BundleDeals не встановлено');
        }
        self::assertStringContainsString("'" . BundleOrigins::POST_KEY . "'", $script);
        self::assertStringContainsString("'" . BundleFrontExtender::PRICE_KEY . "'", $script);
    }

    private function extender(): FrontExtender
    {
        $this->routeProducts();

        $design = $this->createStub(Design::class);
        $design->method('assignJsVar')->willReturnCallback(function ($name, $value): void {
            $this->jsVars[$name] = $value;
        });

        $brands = $this->createStub(BrandsEntity::class);
        $brands->method('cols')->willReturnSelf();
        $brands->method('find')->willReturn([(object) ['id' => 5, 'name' => 'Bosch']]);
        $categories = $this->createStub(CategoriesEntity::class);
        $categories->method('find')->willReturn([]);
        $factory = $this->createStub(EntityFactory::class);
        $factory->method('get')->willReturnMap([
            [BrandsEntity::class, $brands],
            [CategoriesEntity::class, $categories],
        ]);

        $extender = new ReflectionClass(FrontExtender::class)->newInstanceWithoutConstructor();
        new ReflectionProperty($extender, 'design')->setValue($extender, $design);
        new ReflectionProperty($extender, 'entityFactory')->setValue($extender, $factory);
        new ReflectionProperty($extender, 'route_name')->setValue($extender, 'product');
        new ReflectionProperty($extender, 'main_currency')->setValue($extender, 'UAH');

        return $extender;
    }

    private function offer(int $id, string $name, int $variantId, int $brandId): object
    {
        $variant = (object) ['id' => $variantId, 'product_id' => $id, 'sku' => 'S' . $id, 'price' => 100.0, 'compare_price' => 0.0];

        return (object) [
            'id' => $id,
            'name' => $name,
            'url' => 'p' . $id,
            'brand_id' => $brandId,
            'main_category_id' => 0,
            'variant' => $variant,
            'variants' => [$variantId => $variant],
            'bundle_percent' => 10,
        ];
    }

    /**
     * Роут товару без бази. Router::getRouteByName щоразу робить require_once 'Okay/Core/config/routes.php',
     * а роути ядра будують стратегії через БД; через include_path той самий відносний шлях веде на порожню заглушку.
     */
    private function routeProducts(): void
    {
        $this->routesStubDir = sys_get_temp_dir() . '/analytics-bundle-list-routes';
        if (!is_dir($this->routesStubDir . '/Okay/Core/config')) {
            mkdir($this->routesStubDir . '/Okay/Core/config', 0777, true);
        }
        file_put_contents($this->routesStubDir . '/Okay/Core/config/routes.php', '<?php return false;');
        $this->savedIncludePath = (string) set_include_path($this->routesStubDir . PATH_SEPARATOR . get_include_path());

        $languages = new ReflectionClass(Languages::class)->newInstanceWithoutConstructor();
        $list = [1 => (object) ['id' => 1, 'label' => 'ua']];
        new ReflectionProperty(Languages::class, 'languagesList')->setValue($languages, $list);
        new ReflectionProperty(Languages::class, 'mainLanguage')->setValue($languages, $list[1]);
        new ReflectionProperty(Languages::class, 'langId')->setValue($languages, 1);
        $routeFactory = $this->createStub(RouteFactory::class);
        $routeFactory->method('create')->willReturn(false);
        new ReflectionProperty(Router::class, 'routes')->setValue(null, ['product' => ['slug' => '/product/{$url}']]);
        new ReflectionProperty(Router::class, 'routeFactory')->setValue(null, $routeFactory);
        new ReflectionProperty(Router::class, 'languages')->setValue(null, $languages);
        new ReflectionProperty(Request::class, 'subDir')->setValue(null, '');
    }
}

final class RecordingQueueInit extends Init
{
    /** @var list<array{mixed, mixed}> */
    public array $queued = [];

    public function __construct()
    {
    }

    protected function registerQueueExtension($expandable, $extension)
    {
        $this->queued[] = [$expandable, $extension];
    }
}
