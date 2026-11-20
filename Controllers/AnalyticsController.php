<?php

namespace Okay\Modules\Sviat\Analytics\Controllers;

use Okay\Controllers\AbstractController;
use Okay\Core\Managers;
use Okay\Core\Response;
use Okay\Core\Settings;
use Okay\Entities\ManagersEntity;
use Okay\Entities\OrdersEntity;
use Okay\Modules\Sviat\Analytics\Helpers\RefundHelper;
use Okay\Modules\Sviat\Analytics\Orders\OrderAnalyticsStatus;
use Okay\Modules\Sviat\Analytics\Security\AdminIdentity;
use Okay\Modules\Sviat\Analytics\Security\RequestOrigin;

class AnalyticsController extends AbstractController
{
    /**
     * Кнопка повернення живе в картці замовлення, тож і право те саме, що в
     * менеджера на замовлення.
     */
    private const string PERMISSION = 'orders';

    /**
     * Позначка «покупку в GA4 надіслано» зі сторінки замовлення.
     *
     * Адреса замовлення — єдиний ключ: сторінку відкриває будь-хто, хто її знає, без сесії.
     * Тож маршрут лише піднімає позначку і лише тоді, коли браузер справді мав слати
     * подію: опустити її і викликати дубль покупки неможливо, а наперед позначити
     * неоплачене замовлення — теж.
     */
    public function purchase(OrdersEntity $ordersEntity, Settings $settings, $order_url): never
    {
        $status = $this->markPurchaseSent($ordersEntity, $settings, (string) $order_url);
        $this->response->setContent('', RESPONSE_TEXT)->setStatusCode($status);
        $this->response->sendContent();
        exit;
    }

    /** @return int HTTP-статус відповіді; 204 — позначку поставлено */
    public function markPurchaseSent(OrdersEntity $ordersEntity, Settings $settings, string $orderUrl): int
    {
        // POST і свій Origin: GET ходить за посиланням і картинкою з будь-якого сайту.
        // Токена CSRF немає, бо в стоку його не друкує жодна тема; так само ядро форку
        // захищає зміну оплати на цій же сторінці.
        if (!$this->request->method('post')) {
            return 405;
        }
        if (!RequestOrigin::isFromThisSite()) {
            return 403;
        }

        $order = $orderUrl === '' ? null : $ordersEntity->findOne(['url' => $orderUrl]);
        if (empty($order->id)) {
            return 404;
        }

        if (!OrderAnalyticsStatus::browserMayMark($order, (bool) $settings->get('sviat__analytics__after_payment'))) {
            return 409;
        }

        $ordersEntity->update((int) $order->id, ['analytics_sent' => OrderAnalyticsStatus::SENT]);

        return 204;
    }

    public function refund(
        Response $response,
        RefundHelper $refundHelper,
        AdminIdentity $adminIdentity,
        Managers $managers,
        ManagersEntity $managersEntity
    ) {
        if (!$this->isAllowed($adminIdentity, $managers, $managersEntity)) {
            return;
        }

        $orderId = (int)$this->request->post('order_id');
        $mode    = (string)$this->request->post('refund_mode');

        $items = [];
        $postedItems = $this->request->post('items');
        if (is_array($postedItems)) {
            foreach ($postedItems as $item) {
                if (isset($item['id'], $item['amount'])) {
                    $items[(int)$item['id']] = (int)$item['amount'];
                }
            }
        }

        $order = $this->entityFactory->get(OrdersEntity::class)->findOne(['id' => $orderId]);
        if (empty($order)) {
            // Без цього кожне звернення до властивості false нижче дає Warning,
            // а він стає виводом: відповідь ендпоінта перестає бути JSON, і
            // заголовки вже не відправити.
            $this->response->setStatusCode(404);
            $this->response->setContent(json_encode(['error' => 'order not found']), RESPONSE_JSON);
            return;
        }

        if (!$refundHelper->send($order, $mode, $items)) {
            $response->setContent('Refund not sent', RESPONSE_TEXT)->setStatusCode(400)->sendContent();
            return;
        }

        $response->setContent('OK', RESPONSE_TEXT)->setStatusCode(200)->sendContent();
        exit();
    }

    /**
     * Маршрут оголошений з to_front, тобто запит іде через вітрину повз
     * авторизацію backend/index.php. Без перевірки будь-хто міг вкидати
     * вигадані повернення в наш GA4 нашим же api_secret — а видалити подію з
     * властивості не можна, вона одразу псує звітність по виручці. Різниця
     * відповідей 404 і 200 ще й дозволяла перелічувати наявні замовлення.
     *
     * Перевіряються дві різні речі. *Хто* — це AdminIdentity: рушії зберігають
     * бекендову сесію по-різному. *Звідки* — RequestOrigin разом із вимогою
     * POST: кука адмінки має SameSite=Lax, тож міжсайтовий POST її не несе, а
     * top-level GET-навігація несе.
     */
    private function isAllowed(
        AdminIdentity $adminIdentity,
        Managers $managers,
        ManagersEntity $managersEntity
    ): bool {
        if (!$this->request->method('post')) {
            $this->response->setStatusCode(405);
            $this->response->setContent(json_encode(['error' => 'Method Not Allowed']), RESPONSE_JSON);
            return false;
        }

        if (!RequestOrigin::isFromThisSite()) {
            $this->response->setStatusCode(403);
            $this->response->setContent(json_encode(['error' => 'Forbidden']), RESPONSE_JSON);
            return false;
        }

        $adminLogin = $adminIdentity->login();
        if (empty($adminLogin)) {
            $this->response->setStatusCode(401);
            $this->response->setContent(json_encode(['error' => 'Unauthorized']), RESPONSE_JSON);
            return false;
        }

        $manager = $managersEntity->get($adminLogin);
        if (empty($manager) || !$managers->access(self::PERMISSION, $manager)) {
            $this->response->setStatusCode(403);
            $this->response->setContent(json_encode(['error' => 'Access denied']), RESPONSE_JSON);
            return false;
        }

        return true;
    }
}
