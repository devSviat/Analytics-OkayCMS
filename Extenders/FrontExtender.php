<?php

namespace Okay\Modules\Sviat\Analytics\Extenders;

use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\Modules\Extender\ExtensionInterface;
use Okay\Core\Request;
use Okay\Core\Router;
use Okay\Core\ServiceLocator;
use Okay\Core\Settings;
use Okay\Entities\BrandsEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Entities\CurrenciesEntity;
use Okay\Entities\OrdersEntity;
use Okay\Entities\ProductsEntity;
use Okay\Entities\PurchasesEntity;
use Okay\Entities\UsersEntity;
use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use Okay\Modules\Sviat\Analytics\Integration\VisitorIds;
use Okay\Modules\Sviat\Analytics\Orders\OrderAnalyticsStatus;

class FrontExtender implements ExtensionInterface
{
    /** item_list_name товарів блоку Sviat/BundleDeals; analytics.js ставить ту саму назву. */
    public const string BUNDLE_DEALS_LIST = 'Разом дешевше';

    private readonly ?string $clientId;
    private readonly ?string $sessionId;
    private readonly string $route_name;
    private readonly string $main_currency;
    private array $products = [];

    public function __construct(
        private readonly EntityFactory $entityFactory,
        private readonly Design $design,
        private readonly Settings $settings,
        private readonly AnalyticsHelper $analyticsHelper,
        VisitorIds $visitorIds,
    ) {
        $this->clientId = $visitorIds->clientId();
        $this->sessionId = $visitorIds->sessionId();
        $this->route_name = (string) Router::getCurrentRouteName();
        $this->main_currency = $this->entityFactory->get(CurrenciesEntity::class)->getMainCurrency()->code;
    }

    public function addProductList($products, $filter = []): void
    {
        if (!$products) return;
        $filterLists = [
            'featured_products' => ($this->route_name =='main') ? 'Mainpage Featured' : 'Featured',
            'new_products' => ($this->route_name =='main') ? 'Mainpage New' : 'New',
            'discounted_products' => ($this->route_name =='main') ? 'Mainpage Discounted' : 'Discounted',
        ];
        if (isset($filter['var']) && isset($filterLists[$filter['var']])) {
            $list = $filterLists[$filter['var']];
        } else if (isset($filter['brand_id']) && $this->route_name == 'brand') {
            $list = 'Brand';
        } else if (isset($filter['category_id']) && $this->route_name == 'category') {
//            if($this->design->getVar('is_all_pages')) $page = ' ALL';
//            else $page = ' page-'.$filter['page'];
            $list = ucwords(str_replace('/', ' / ', str_replace('-', ' ', $this->design->getVar('category')->path_url)));
        } else if (isset($filter['keyword']) && $filter['keyword'] !=='') {
            $list = 'Search Results';
        } else if (isset($filter['other_filter'])) {
            if (in_array('featured', $filter['other_filter']) && !in_array('discounted', $filter['other_filter']))
                $list = 'Bestsellers';
            else if (!in_array('featured', $filter['other_filter']) && in_array('discounted', $filter['other_filter']))
                $list = 'Discounted';
            else return;
        } else if (isset($filter['discounted']) && $filter['discounted']){
            $list = 'Discounted';
        } else if (isset($filter['featured']) && $filter['featured']){
            $list = 'Bestsellers';
        } else if ((null !== $this->design->getVar('page') && $this->route_name == 'products') || ($this->route_name =='search' && !isset($filter['keyword']))) {
            $list = 'All Products';
        } else {
            return;
        }
        $this->extendProductsJsVar($products, $list);
    }

    public function addBrowsedProductsList($products): void
    {
        if ($products && in_array($this->route_name, ['user', 'user_favorites', 'user_browsed']))
            $this->extendProductsJsVar($products, 'User Browsed Products');
    }

    public function addComparisonProductsList($comparison): void
    {
        if (!empty($comparison->products) && $this->route_name == 'comparison')
            $this->extendProductsJsVar($comparison->products, 'Comparison');
    }

    public function addRelatedProductsList($products): void
    {
        if ($products && $this->route_name == 'product')
            $this->extendProductsJsVar($products, 'Product Related');
        if ($products && $this->route_name == 'post')
            $this->extendProductsJsVar($products, 'Post Related');
    }

    public function addWishlistProductsList($wishlist): void
    {
        if (!empty($wishlist->products) && $this->route_name == 'wishlist') {
            $this->extendProductsJsVar($wishlist->products, 'Wishlist');
        } else if (!empty($wishlist->products) && in_array($this->route_name, ['user', 'user_favorites', 'user_browsed'])) {
            $this->extendProductsJsVar($wishlist->products, 'User Wishlist');
        }
    }

    /**
     * Queue на BundleOffersHelper::forProduct (Sviat/BundleDeals): товари блоку «Разом дешевше».
     * Без них add_to_cart з кнопки «Купити разом» не знайшов би кандидата в okay.products.
     *
     * @param mixed $bundle {offers}
     */
    public function addBundleDealsList($bundle): void
    {
        if (is_array($bundle) && !empty($bundle['offers'])) {
            $this->extendProductsJsVar(array_values($bundle['offers']), self::BUNDLE_DEALS_LIST);
        }
    }

    public function getAjaxFilterData($result)
    {
        $result->products = $_SESSION['common_js']['vars']['products'] ?? [];
        return $result;
    }

    public function addProduct($products, $product): void
    {
        if ($product->id) {
            $this->extendProductsJsVar([$product->id => $product], '');
        }
    }

    /** @var array<int, string|null> brandId => назва (null = бренда немає) */
    private array $brandNames = [];

    /** @var array<int, string|null> categoryId => назва */
    private array $categoryNames = [];

    /**
     * Один запит на список замість findOne() на кожен товар. Метод
     * викликається для кожного блока товарів, тож на головній множилося
     * ще й на кількість блоків.
     *
     * @param array<int|string, object> $products
     */
    private function primeLookups(array $products): void
    {
        $needBrands = $needCategories = [];
        foreach ($products as $product) {
            $brandId = (int) ($product->brand_id ?? 0);
            $categoryId = (int) ($product->main_category_id ?? 0);
            if ($brandId > 0 && !array_key_exists($brandId, $this->brandNames)) {
                $needBrands[$brandId] = $brandId;
            }
            if ($categoryId > 0 && !array_key_exists($categoryId, $this->categoryNames)) {
                $needCategories[$categoryId] = $categoryId;
            }
        }

        if ($needBrands !== []) {
            $brandsEntity = $this->entityFactory->get(BrandsEntity::class);
            $brandFilter = ['id' => array_values($needBrands), 'limit' => count($needBrands)];
            foreach ($brandsEntity->cols(['id', 'name'])->find($brandFilter) as $brand) {
                $this->brandNames[(int) $brand->id] = $brand->name;
            }
        }
        if ($needCategories !== []) {
            $categoriesEntity = $this->entityFactory->get(CategoriesEntity::class);
            $categoryFilter = ['id' => array_values($needCategories), 'limit' => count($needCategories)];
            foreach ($categoriesEntity->find($categoryFilter) as $category) {
                $this->categoryNames[(int) $category->id] = $category->name;
            }
        }

        // Не знайдені теж запам'ятовуємо, інакше товар без бренда б'є в БД щоразу.
        foreach ($needBrands as $id) {
            $this->brandNames[$id] ??= null;
        }
        foreach ($needCategories as $id) {
            $this->categoryNames[$id] ??= null;
        }
    }

    private function extendProductsJsVar($products, string $list): void
    {
        if (!in_array($this->route_name, ['user', 'user_favorites', 'user_browsed'])) {
            $browsedProductsIds = !empty($_COOKIE['browsed_products']) ? array_reverse(explode(',', $_COOKIE['browsed_products'])) : [];
            if (count($browsedProductsIds) >= 1) {
                $catalogBrowsedProductsIds = array_slice($browsedProductsIds, 0, 6);
                $userBrowsedProductsIds = array_slice($browsedProductsIds, 0, 16);
                if ($catalogBrowsedProductsIds == array_keys($products) || $userBrowsedProductsIds == array_keys($products)) {
                    return;
                }
            }
        }

        $this->primeLookups($products);

        foreach (array_values($products) as $i => $product) {
            $brand = $this->brandNames[(int) ($product->brand_id ?? 0)] ?? null;
            $categoryName = $this->categoryNames[(int) ($product->main_category_id ?? 0)] ?? null;
            $this->products[] = (object)[
                'item_list_name' => $list,
                'index' => $i + 1,
                'item_name' => $product->name,
                'product_id' => $product->variant->product_id,
                'item_id' => $product->variant->id,
                'sku' => $product->variant->sku,
                'item_brand' => $brand ?: null,
                'item_category' => $categoryName,
                'currency' => $this->main_currency,
                'price' => floatval($product->variant->price),
                'compare_price' => floatval($product->variant->compare_price),
                'href' => Router::generateUrl('product', ['url' => $product->url]),
                'variants' => $product->variants,
            ];
        }
        $this->design->assignJsVar('products', $this->products);
    }

    public function setPurchases(): void
    {
        $this->design->assignJsVar('main_currency', $this->main_currency);
        $brandsEntity = $this->entityFactory->get(BrandsEntity::class);
        $categoriesEntity = $this->entityFactory->get(CategoriesEntity::class);
        $purchases = [];
        $cart = $this->design->getVar('cart');
        if (null !== $cart_purchases = $cart->purchases) {
            foreach ($cart_purchases as $p) {
                $category = isset($p->product->main_category_id) ? $categoriesEntity->findOne(['id' => $p->product->main_category_id]) : null;
                $purchases[$p->variant_id] = [
                    'item_name' => $p->product_name,
                    'item_id' => $p->variant_id,
                    'product_id' => $p->product_id,
                    'item_category' => $category ? $category->name : '',
                    'item_brand' => isset($p->product->brand_id) ? $brandsEntity->col('name')->findOne(['id' => $p->product->brand_id]) : '',
                    'price' => floatval($p->variant->price),
                    'currency' => $this->main_currency,
                    'undiscounted_price' => isset($p->variant->undiscounted_price) ? floatval($p->variant->undiscounted_price) : '',
                    'item_variant' => $p->variant_name,
                    'quantity' => (int)$p->amount,
                    'sku' => $p->sku ?? ''
                ];
            }
        }
        $this->design->assignJsVar('cart_total', $cart->total_price);
        $this->design->assignJsVar('purchases', (object)$purchases);
    }

    public function setOrderPurchases($order_purchases): void
    {
        $this->design->assignJsVar('main_currency', $this->main_currency);
        if ($order_purchases) {
            $brandsEntity = $this->entityFactory->get(BrandsEntity::class);
            $categoriesEntity = $this->entityFactory->get(CategoriesEntity::class);
            $purchases = [];
            foreach ($order_purchases as $p) {
                $category = isset($p->product->main_category_id) ? $categoriesEntity->findOne(['id' => $p->product->main_category_id]) : null;
                $purchases[$p->variant_id] = [
                    'item_name' => $p->product_name,
                    'item_id' => $p->variant_id,
                    'item_category' => $category ? $category->name : '',
                    'item_brand' => isset($p->product->brand_id) ? $brandsEntity->col('name')->findOne(['id' => $p->product->brand_id]) : '',
                    'price' => floatval($p->price),
                    'undiscounted_price' => floatval($p->undiscounted_price),
                    'item_variant' => $p->variant_name,
                    'quantity' => (int)$p->amount,
                    // Браузерний purchase спрацьовує лише на сторінці подяки після замовлення з сайту.
                    'affiliation' => 'Online store',
                ];
            }
            $this->design->assignJsVar('order_purchases', (object)$purchases);
        }
    }

    public function set_cid($userId): void
    {
        $uri = explode('/', Request::getRequestUri());
        $event = "login";
        if (array_search('register', $uri))
            $event = 'sign_up';
        if (!$this->clientId) return;
        $usersEntity = $this->entityFactory->get(UsersEntity::class);
        $usersEntity->update($userId, ['cid' => $this->clientId]);
        $payload = [
            "client_id" => $this->clientId,
            "user_id" => (string)$userId,
            "user_properties" => [
                "user_id_dimension" => [
                    "value" => (string)$userId
                ]
            ],
            "events" => [
                [
                    "name" => $event
                ]
            ]
        ];
        if($this->sessionId){
            $payload['events'][0]['params']['session_id'] = $this->sessionId;
        }
        $this->analyticsHelper->mp_collect($payload);
    }

    public function post_cid($order)
    {
        if ($this->clientId)
            $order->cid = $this->clientId;
        if($this->sessionId)
            $order->sid = $this->sessionId;
        return $order;
    }

    /**
     * Хук OrdersEntity::markedPaid — замовлення щойно позначили оплаченим або зняли позначку.
     * Якщо замовлення вже немає, подію purchase втрачено по-справжньому, тож про це
     * треба сказати в лог.
     *
     * @param array|int $ids markedPaid() передає масив
     */
    public function sendAnalyticsPurchaseOnPaid($null, $ids, $state = false): void
    {
        // Зняття оплати — не покупка; без «після оплати» таке замовлення дошле перегляд картки.
        if (!$state) {
            return;
        }

        foreach ((array) $ids as $id) {
            $this->sendPurchase((int) $id, true, true);
        }
    }

    /**
     * Хук BackendOrdersHelper::findOrder — менеджер відкрив картку замовлення.
     * Тут «замовлення не знайдено» не подія, а клік по застарілому посиланню;
     * форма нового замовлення взагалі кличе findOrder(0). Тому мовчки.
     *
     * Це й повтор покупки, яку не вдалося надіслати: з «після оплати» оплачене замовлення
     * дошлеться саме тут, тож стан оплати береться справжній.
     */
    public function sendAnalyticsPurchaseOnOrderView($order, $orderId): void
    {
        $this->sendPurchase((int) $orderId, !empty($order->paid), false);
    }

    private function sendPurchase(int $id, bool $state, bool $logMissingOrder): void
    {
        if ($id <= 0) {
            return;
        }

        $ordersEntity = $this->entityFactory->get(OrdersEntity::class);
        $purchasesEntity = $this->entityFactory->get(PurchasesEntity::class);

        $order = $ordersEntity->findOne(['id' => $id]);

        // findOne() віддає false, якщо замовлення вже немає. У PHP 8 кожне
        // звернення до властивості false — це Warning, а він стає виводом і
        // забирає в сторінки можливість відправити заголовки.
        if (empty($order)) {
            if ($logMissingOrder) {
                ServiceLocator::getInstance()
                    ->getService(\Psr\Log\LoggerInterface::class)
                    ->warning('Analytics: замовлення ' . $id . ' не знайдено, подію purchase пропущено');
            }
            return;
        }

        if (in_array((int) $order->analytics_sent, OrderAnalyticsStatus::GA4_SENT, true) || ($this->settings->get('sviat__analytics__after_payment') && !$state)){
            return;
        }

        $purchases = $purchasesEntity->find(['order_id' => $id]);
        $currency = $this->main_currency;

        $items = $this->purchaseItems($purchases);

        $cid = (!empty($order->cid)) ? $order->cid : self::generateClientId();
        $order_timestamp = strtotime($order->date) * 1000000;
        $current_timestamp = microtime(true) * 1000000;
        $timestamp = ($current_timestamp - $order_timestamp < 72 * 60 * 60 * 1000000) ? $order_timestamp : $current_timestamp;

        $params = [
            'currency' => $currency,
            'transaction_id' => $order->id,
            'shipping' => round(floatval($order->delivery_price),2),
            'value' => round(floatval($order->total_price),2),
            // 'tax' => 1,
        ];
        if (!empty($order->sid)) {
            $params['session_id'] = (string) $order->sid;
        }
        $tagged = self::tagChannel($params, $items, self::orderChannel($order));

        $payload = [
            'client_id' => $cid,
            'timestamp_micros' => $timestamp,
            'events' => [
                [
                    'name' => 'purchase',
                    'params' => $tagged['params'] + ['items' => $tagged['items']],
                ],
            ],
        ];
        // Ядро не зберігає код купона в замовленні, тож empty() на відсутній
        // властивості мовчить. Параметр поїде сам, щойно поле з'явиться.
        if (!empty($order->coupon_code)) {
            $payload['events'][0]['params']['coupon'] = (string)$order->coupon_code;
        }
        if($order->user_id !== 0){
            $payload['user_id'] = (string)$order->user_id;
        }
        $sent = $this->analyticsHelper->mp_collect($payload);

        $ordersEntity->update($id, ['analytics_sent' => $sent ? OrderAnalyticsStatus::SENT : 0]);
    }

    /**
     * Позиції замовлення для події purchase. Товари, бренди й категорії
     * дістаються запитом на набір, а не на кожну позицію: масова зміна статусу
     * шле подію на кожне замовлення пачки.
     *
     * @param object[] $purchases
     * @return array<int, array<string, mixed>>
     */
    private function purchaseItems(array $purchases): array
    {
        $productIds = [];
        foreach ($purchases as $purchase) {
            if (($productId = (int) $purchase->product_id) > 0) {
                $productIds[$productId] = $productId;
            }
        }

        $products = [];
        if ($productIds !== []) {
            $found = $this->entityFactory->get(ProductsEntity::class)
                ->cols(['id', 'brand_id', 'main_category_id'])
                ->find(['id' => array_values($productIds), 'limit' => count($productIds)]);
            foreach ($found as $product) {
                $products[(int) $product->id] = $product;
            }
        }
        $this->primeLookups($products);

        $items = [];
        foreach ($purchases as $purchase) {
            $product = $products[(int) $purchase->product_id] ?? null;
            $brandId = (int) ($product->brand_id ?? 0);
            $categoryId = (int) ($product->main_category_id ?? 0);

            $items[] = self::buildPurchaseItem(
                $purchase,
                $brandId > 0 ? $this->brandNames[$brandId] : null,
                $categoryId > 0 ? (string) $this->categoryNames[$categoryId] : ''
            );
        }

        return $items;
    }

    /**
     * Один рядок items події purchase.
     *
     * Назви бренду й категорії приходять параметрами навмисно: у циклі вони
     * бралися зі змінних, які переживали ітерацію, і товар без категорії
     * підхоплював категорію попереднього.
     *
     * @return array<string, mixed>
     */
    private static function buildPurchaseItem($purchase, ?string $brandName, string $categoryName): array
    {
        $item = [
            'item_id' => (string)$purchase->variant_id,
            'item_name' => $purchase->product_name,
            'quantity' => $purchase->amount,
            'price' => round(floatval($purchase->price), 2),
        ];

        if (($discount = $purchase->undiscounted_price - $purchase->price) > 0) {
            $item['discount'] = round(floatval($discount), 2);
        }
        if (!empty($brandName)) {
            $item['item_brand'] = $brandName;
        }
        $item['item_category'] = $categoryName;
        if (!empty($purchase->variant_name)) {
            $item['item_variant'] = $purchase->variant_name;
        }

        return $item;
    }

    /**
     * IP пишуть лише кошик і FastOrder, тож замовлення без IP створив
     * менеджер в адмінці. Сесії в GA4 у нього немає.
     */
    private static function orderChannel(object $order): string
    {
        return trim((string) ($order->ip ?? '')) === '' ? 'manager' : 'web';
    }

    /**
     * «Online store» — мітка, з якою сайт уже ходив у GA4; нова з'являється
     * лише в ручних замовлень. Item affiliation — стандартний вимір GA4,
     * order_channel працює після реєстрації власного виміру.
     *
     * @param array<string, mixed> $params
     * @param array<int, array<string, mixed>> $items
     * @return array{params: array<string, mixed>, items: array<int, array<string, mixed>>}
     */
    private static function tagChannel(array $params, array $items, string $channel): array
    {
        $affiliation = $channel === 'manager' ? 'Manager' : 'Online store';

        foreach ($items as &$item) {
            $item['affiliation'] = $affiliation;
        }
        unset($item);

        $params['affiliation'] = $affiliation;
        $params['order_channel'] = $channel;

        return ['params' => $params, 'items' => $items];
    }

    private static function generateClientId(): string
    {
        return random_int(1000000000, 1999999999) . '.' . random_int(1000000000, 1999999999);
    }
}
