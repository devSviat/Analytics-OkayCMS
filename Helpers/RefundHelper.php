<?php

namespace Okay\Modules\Sviat\Analytics\Helpers;

use Okay\Core\EntityFactory;
use Okay\Core\Settings;
use Okay\Entities\BrandsEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Entities\CurrenciesEntity;
use Okay\Entities\OrdersEntity;
use Okay\Entities\ProductsEntity;
use Okay\Entities\PurchasesEntity;
use Okay\Modules\Sviat\Analytics\Orders\OrderAnalyticsStatus;

/**
 * Подія `refund` для GA4: збір payload, надсилання й позначка на замовленні.
 *
 * Винесено з AnalyticsController::refund(), щоб ту саму дію могла виконати і
 * кнопка в картці замовлення, і автоматика за статусом. Подія незворотна —
 * видалити її з властивості GA4 не можна, тому обидва шляхи мусять проходити
 * через одні й ті самі умови, а не через дві схожі копії.
 */
class RefundHelper
{
    public function __construct(
        private readonly EntityFactory $entityFactory,
        private readonly AnalyticsHelper $analyticsHelper,
        private readonly Settings $settings,
    ) {
    }

    /**
     * Чи можна взагалі слати повернення за цим замовленням.
     *
     * Ті самі умови, що гейтять ручну кнопку в картці замовлення
     * (Backend/design/html/order_custom_block.tpl) — свідомо ті самі, а не
     * схожі: інакше автоматика й кнопка розійшлися б у поведінці.
     *
     * `analytics_refund` тут і є захистом від повтору: заповнене — значить
     * подія вже пішла, і другої не буде ніколи.
     */
    public function isEligible(object $order): bool
    {
        if (empty($order->id) || !empty($order->analytics_refund)) {
            return false;
        }

        // Повернення без відповідної покупки в GA4 не має сенсу: подію нема до
        // чого прив'язати, а cid і sid — це і є та прив'язка.
        if (!in_array((int) $order->analytics_sent, OrderAnalyticsStatus::GA4_SENT, true)) {
            return false;
        }

        if (empty($order->cid) || empty($order->sid)) {
            return false;
        }

        return !$this->settings->get('sviat__analytics__after_payment') || !empty($order->paid);
    }

    /**
     * Статуси, при переході в які повернення надсилається саме.
     *
     * Порожній список означає «не надсилати автоматично» — і це стан за
     * замовчуванням: вмикати має бути свідомою дією.
     *
     * @return array<int>
     */
    public function autoStatusIds(): array
    {
        $raw = $this->settings->get('sviat__analytics__refund_status_ids');
        if (empty($raw)) {
            return [];
        }

        $ids = array_map(intval(...), explode(',', (string) $raw));

        return array_values(array_filter($ids));
    }

    /**
     * Збирає payload, шле його в GA4 і позначає замовлення.
     *
     * @param array<int, int> $items purchase_id => кількість; лише для 'partial'
     * @return bool false — складати не було з чого, подію не надіслано
     */
    public function send(object $order, string $mode = 'all', array $items = []): bool
    {
        $refundItems = $this->buildItems($order, $mode, $items);
        if (empty($refundItems['items'])) {
            return false;
        }

        // Позначка блокує повтор назавжди, тож без відправки (адреса розробки, немає ключа) її не ставимо.
        if (!$this->analyticsHelper->mp_collect($this->buildPayload($order, $refundItems))) {
            return false;
        }
        $this->markSent($order, $mode, $items);

        return true;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, value: float, shipping: float}
     */
    private function buildItems(object $order, string $mode, array $items): array
    {
        $purchasesEntity  = $this->entityFactory->get(PurchasesEntity::class);
        $brandsEntity     = $this->entityFactory->get(BrandsEntity::class);
        $categoriesEntity = $this->entityFactory->get(CategoriesEntity::class);
        $productsEntity   = $this->entityFactory->get(ProductsEntity::class);

        $purchases = $purchasesEntity->find(['order_id' => $order->id]);

        $refundItems = [];
        $totalValue = 0;
        $shipping = (!$order->separate_delivery && $order->delivery_price > 0)
            ? round(floatval($order->delivery_price), 2)
            : 0;

        foreach ($purchases as $purchase) {
            if ($mode == 'all' || isset($items[$purchase->id])) {
                $qty = ($mode === 'all') ? $purchase->amount : $items[$purchase->id];
                if ($qty <= 0 || $qty > $purchase->amount) {
                    continue;
                }
                $product = $productsEntity->findOne(['id' => $purchase->product_id]);
                $price = $purchase->price;
                $totalValue += $qty * $price;

                $data = [
                    'item_id' => (string)$purchase->variant_id,
                    'item_name' => $purchase->product_name,
                    'quantity' => $qty,
                    'price' => round(floatval($purchase->price), 2),
                ];
                if (($discount = $purchase->undiscounted_price - $purchase->price) > 0) {
                    $data['discount'] = round(floatval($discount), 2);
                }
                if (!empty($product->brand_id)) {
                    $data['item_brand'] = $brandsEntity->col('name')->findOne(['id' => $product->brand_id]);
                }
                if (!empty($product->main_category_id)) {
                    $category = $categoriesEntity->findOne(['id' => $product->main_category_id]);
                    $data['item_category'] = $category->name ?? '';
                }
                if (!empty($purchase->variant_name)) {
                    $data['item_variant'] = $purchase->variant_name;
                }
                $refundItems[] = $data;
            }
        }

        return ['items' => $refundItems, 'value' => $totalValue, 'shipping' => $shipping];
    }

    /** @return array<string, mixed> */
    private function buildPayload(object $order, array $built): array
    {
        $mainCurrencyCode = $this->entityFactory->get(CurrenciesEntity::class)->getMainCurrency()->code;

        // cid обов'язковий для Measurement Protocol; isEligible() його вимагає,
        // але send() лишається придатним і поза автоматикою.
        $cid = $order->cid ?? bin2hex(random_bytes(8));

        $payload = [
            'client_id' => (string)$cid,
            'timestamp_micros' => (string)(int)(microtime(true) * 1000000),
            'non_personalized_ads' => false,
            'events' => [
                [
                    'name' => 'refund',
                    'params' => [
                        'items' => $built['items'],
                        'currency' => $mainCurrencyCode,
                        'transaction_id' => $order->id,
                        'shipping' => $built['shipping'],
                        'value' => round(floatval($built['value']), 2),
                        'affiliation' => 'Online store',
                    ],
                ],
            ],
        ];

        if (!empty($order->sid)) {
            $payload['events'][0]['params']['session_id'] = (string) $order->sid;
        }
        if ($order->user_id != 0) {
            $payload['user_id'] = (string)$order->user_id;
        }

        return $payload;
    }

    private function markSent(object $order, string $mode, array $items): void
    {
        $log = [
            'mode'    => $mode,
            'sent_at' => date('Y-m-d H:i:s'),
        ];
        if ($mode === 'partial') {
            $log['items'] = $items;
        }

        $this->entityFactory->get(OrdersEntity::class)->update($order->id, [
            'analytics_refund' => json_encode($log, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
