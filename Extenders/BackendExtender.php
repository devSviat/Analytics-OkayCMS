<?php

namespace Okay\Modules\Sviat\Analytics\Extenders;

use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\Settings;
use Okay\Core\Modules\Extender\ExtensionInterface;
use Okay\Core\Request;
use Okay\Entities\OrdersEntity;
use Okay\Modules\Sviat\Analytics\Helpers\RefundHelper;
use Okay\Modules\Sviat\Analytics\Orders\OrderAnalyticsStatus;
use Psr\Log\LoggerInterface;

/**
 * Автоматичне повернення в GA4 при переході замовлення в обраний статус і при
 * видаленні замовлення.
 *
 * Статус міняється двома незалежними шляхами, і другий не викликає перший:
 * картка замовлення йде через updateOrderStatus(), масова дія зі списку — через
 * changeStatus(). Підписка лише на один із них лишила б половину змін без
 * події, і помітно це стало б аж по кривій статистиці.
 */
class BackendExtender implements ExtensionInterface
{
    public function __construct(
        private readonly EntityFactory $entityFactory,
        private readonly RefundHelper $refundHelper,
        private readonly Request $request,
        private readonly LoggerInterface $logger,
        private readonly Design $design,
        private readonly Settings $settings,
    ) {
    }

    /**
     * Картка замовлення.
     *
     * Тут стояла перевірка на справжній перехід — `$order->status_id` проти
     * нового статусу. Вона не працювала жодного разу: сюди приходить не рядок
     * із бази, а об'єкт, зібраний із POST у BackendOrdersRequest::postOrder(),
     * і status_id серед його полів немає взагалі. Замість перевірки виходив
     * Warning просто в тіло відповіді, після якого Response уже не виставляв
     * заголовків — сторінка збереження втрачала редирект.
     *
     * Від повторної події захищає не перехід, а прапорець analytics_refund на
     * самому замовленні: RefundHelper::isEligible() відсіює те, що вже
     * відправлено. Той самий захист несе й масовий шлях, де переходу не видно
     * взагалі.
     *
     * @param bool   $result       результат самого оновлення статусу
     * @param object $order        замовлення в тому вигляді, як його склала форма
     * @param int    $newStatusId  статус, у який переходимо
     */
    public function updateOrderStatus($result, $order, $newStatusId): void
    {
        if (!$result || empty($order->id)) {
            return;
        }

        $this->sendIfConfigured((int) $newStatusId, [(int) $order->id]);
    }

    /**
     * Масова зміна статусу зі списку замовлень.
     *
     * Переходу тут не видно: до екстендера рядки вже оновлені, а історію
     * (ok_order_history) масова дія не пише взагалі — updateHistory()
     * викликається лише з картки. Тому єдиний запобіжник від повтору —
     * analytics_refund, який перевіряє RefundHelper::isEligible().
     *
     * @param null  $result
     * @param mixed $ids масив id, як його передав контролер списку
     */
    public function changeStatus($result, $ids): void
    {
        if (!is_array($ids) || empty($ids)) {
            return;
        }

        // Новий статус лежить у тому ж POST, з якого його прочитав хелпер.
        $newStatusId = (int) $this->request->post('change_status_id', 'integer');

        $this->sendIfConfigured($newStatusId, array_map(intval(...), $ids));
    }

    /**
     * @param array<int> $orderIds
     */
    private function sendIfConfigured(int $newStatusId, array $orderIds): void
    {
        if ($newStatusId <= 0 || empty($orderIds)) {
            return;
        }

        if (!in_array($newStatusId, $this->refundHelper->autoStatusIds(), true)) {
            return;
        }

        $this->refundOrders($orderIds, ['status_id' => $newStatusId]);
    }

    /**
     * BackendOrdersHelper::delete() — хук викликається до видалення, поки рядок
     * замовлення й позиції ще в базі. Налаштовані статуси тут не питаються:
     * покупка видаленого замовлення неправдива за будь-якого статусу.
     *
     * @param null  $result
     * @param mixed $ids масив id зі списку замовлень або один id
     */
    public function refundDeleted($result, $ids): void
    {
        $orderIds = array_values(array_filter(array_map(intval(...), (array) $ids)));
        if ($orderIds === []) {
            return;
        }

        $this->refundOrders($orderIds, ['reason' => 'order deleted']);
    }

    /**
     * @param array<int> $orderIds
     * @param array<string, mixed> $logContext
     */
    private function refundOrders(array $orderIds, array $logContext): void
    {
        /** @var OrdersEntity $ordersEntity */
        $ordersEntity = $this->entityFactory->get(OrdersEntity::class);
        // noLimit: масова дія не обмежена сотнею, а дефолт Entity — 100.
        $orders = $ordersEntity->noLimit()->find(['id' => $orderIds]);

        $sent = 0;
        foreach ($orders as $order) {
            if ($this->refundHelper->isEligible($order) && $this->refundHelper->send($order)) {
                $sent++;
            }
        }

        // Подію з GA4 не видалити, тож масова відправка має лишати слід: інакше
        // сплеск повернень у звіті нема з чим звірити.
        if ($sent > 0) {
            $this->logger->info('Sviat/Analytics: refund events sent automatically', $logContext + [
                'orders' => $sent,
            ]);
        }
    }

    /**
     * Стан покупки й повернення для картки замовлення.
     *
     * Рядок перечитується з бази: sendAnalyticsPurchaseOnOrderView() на цьому ж хуку міг щойно надіслати
     * покупку, а об'єкт замовлення про це не знає.
     */
    public function assignOrderStatus($order, $orderId): void
    {
        if (empty($order->id)) {
            return;
        }
        $fresh = $this->entityFactory->get(OrdersEntity::class)->findOne(['id' => (int)$order->id]) ?: $order;
        $ga4 = trim((string)$this->settings->get('sviat__analytics__ga_measurement_id')) !== '';
        $this->design->assign('sviat__analytics_order', [
            'rows' => OrderAnalyticsStatus::rows($fresh, (bool)$this->settings->get('sviat__analytics__after_payment'), $ga4 || trim((string)$this->settings->get('sviat__analytics__gtm_id')) !== ''),
            'refunded' => OrderAnalyticsStatus::refunded($fresh, $ga4),
            'canRefund' => $ga4 && $this->refundHelper->isEligible($fresh),
        ]);
    }
}
