<?php

namespace Okay\Modules\Sviat\Analytics\Init;

use Okay\Admin\Helpers\BackendOrdersHelper;
use Okay\Core\BrowsedProducts;
use Okay\Core\Comparison;
use Okay\Core\Design;
use Okay\Core\Modules\AbstractInit;
use Okay\Core\Modules\EntityField;
use Okay\Core\ServiceLocator;
use Okay\Core\Settings;
use Okay\Core\WishList;
use Okay\Entities\OrdersEntity;
use Okay\Entities\UsersEntity;
use Okay\Helpers\CatalogHelper;
use Okay\Helpers\MainHelper;
use Okay\Helpers\OrdersHelper;
use Okay\Helpers\ProductsHelper;
use Okay\Helpers\RelatedProductsHelper;
use Okay\Helpers\UserHelper;
use Okay\Modules\Sviat\Analytics\Extenders\BackendExtender;
use Okay\Modules\Sviat\Analytics\Extenders\FrontExtender;
use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use Okay\Modules\Sviat\BundleDeals\Helpers\BundleOffersHelper;
use Okay\Requests\CartRequest;

class Init extends AbstractInit
{
    public function install(): void
    {
        $this->setBackendMainController('AnalyticsAdmin');
        $this->migrateFields();
    }

    /**
     * Установки 1.0.x не мають колонок sid і analytics_refund: тодішній install()
     * їх не створював.
     */
    public function update_1_1_0(): void
    {
        $this->migrateFields();
    }

    /** migrateEntityField() додає лише відсутню колонку, тож повторний виклик безпечний. */
    private function migrateFields(): void
    {
        $cidField = new EntityField('cid')->setTypeVarchar(100);
        $this->migrateEntityField(UsersEntity::class, $cidField);
        $this->migrateEntityField(OrdersEntity::class, $cidField);
        $this->migrateEntityField(OrdersEntity::class, new EntityField('sid')->setTypeVarchar(100));
        $this->migrateEntityField(OrdersEntity::class, new EntityField('analytics_sent')->setTypeTinyInt(1, false)->setDefault(0));
        $this->migrateEntityField(OrdersEntity::class, new EntityField('analytics_refund')->setTypeVarchar(255));
    }

    /** Sviat/BundleDeals необов'язковий: без нього ланки немає. */
    private function registerBundleDealsList(): void
    {
        if (class_exists(BundleOffersHelper::class)) {
            $this->registerQueueExtension(
                [BundleOffersHelper::class, 'forProduct'],
                [FrontExtender::class, 'addBundleDealsList']
            );
        }
    }

    public function init(): void
    {
        $this->addPermission('sviat__analytics');
        $this->registerBackendController('AnalyticsAdmin');
        $this->addBackendControllerPermission('AnalyticsAdmin', 'sviat__analytics');
        $this->registerEntityField(UsersEntity::class, 'cid');
        $this->registerEntityField(OrdersEntity::class, 'cid');
        $this->registerEntityField(OrdersEntity::class, 'sid');
        $this->registerEntityField(OrdersEntity::class, 'analytics_sent');
        $this->registerEntityField(OrdersEntity::class, 'analytics_refund');

        $this->addBackendBlock('order_custom_block', 'order_custom_block.tpl');
        $this->addFrontBlock('front_after_head_content', 'code_after_head.tpl');
        $locator = ServiceLocator::getInstance();
        $locator->getService(Design::class)->assign(
            'sviat_analytics_live',
            AnalyticsHelper::eventsAllowed(AnalyticsHelper::sendFromCopy($locator->getService(Settings::class)))
        );
        $this->addFrontBlock('front_start_body_content', 'code_start_body.tpl');

        $this->registerQueueExtension(
            [OrdersEntity::class, 'markedPaid'],
            [FrontExtender::class, 'sendAnalyticsPurchaseOnPaid']
        );

        // Окремий метод, а не той самий: звідси findOrder() приходить і з id = 0
        // (форма нового замовлення), і з id видаленого замовлення — про це в лог
        // писати нема чого. З markedPaid те саме означало б втрачену подію.
        $this->registerQueueExtension(
            [BackendOrdersHelper::class, 'findOrder'],
            [FrontExtender::class, 'sendAnalyticsPurchaseOnOrderView']
        );
        // Після відправки на перегляді: картка показує вже оновлений стан.
        $this->registerQueueExtension(
            [BackendOrdersHelper::class, 'findOrder'],
            [BackendExtender::class, 'assignOrderStatus']
        );

        $this->registerQueueExtension(
            [ProductsHelper::class, 'getList'],
            [FrontExtender::class, 'addProductList']
        );

        $this->registerBundleDealsList();

        $this->registerQueueExtension(
            [BrowsedProducts::class, 'get'],
            [FrontExtender::class, 'addBrowsedProductsList']
        );

        $this->registerQueueExtension(
            [Comparison::class, 'get'],
            [FrontExtender::class, 'addComparisonProductsList']
        );

        $this->registerQueueExtension(
            [RelatedProductsHelper::class, 'getRelatedProductsList'],
            [FrontExtender::class, 'addRelatedProductsList']
        );

        $this->registerQueueExtension(
            [WishList::class, 'get'],
            [FrontExtender::class, 'addWishlistProductsList']
        );

        $this->registerChainExtension(
            [CatalogHelper::class, 'getAjaxFilterData'],
            [FrontExtender::class, 'getAjaxFilterData']
        );

        $this->registerQueueExtension(
            [ProductsHelper::class, 'attachProductData'],
            [FrontExtender::class, 'addProduct']
        );

        $this->registerQueueExtension(
            [MainHelper::class, 'commonAfterControllerProcedure'],
            [FrontExtender::class, 'setPurchases']
        );

        $this->registerQueueExtension(
            [OrdersHelper::class, 'getOrderPurchasesList'],
            [FrontExtender::class, 'setOrderPurchases']
        );

        $this->registerQueueExtension(
            [UserHelper::class, 'login'],
            [FrontExtender::class, 'set_cid']
        );

        $this->registerQueueExtension(
            [UserHelper::class, 'register'],
            [FrontExtender::class, 'set_cid']
        );

        $this->registerChainExtension(
            [CartRequest::class, 'postOrder'],
            [FrontExtender::class, 'post_cid']
        );

        // Автоматичне повернення в GA4 за статусом. Обидва шляхи зміни статусу:
        // картка замовлення й масова дія зі списку — другий не викликає перший.
        $this->registerQueueExtension(
            [BackendOrdersHelper::class, 'updateOrderStatus'],
            [BackendExtender::class, 'updateOrderStatus']
        );
        $this->registerQueueExtension(
            [BackendOrdersHelper::class, 'changeStatus'],
            [BackendExtender::class, 'changeStatus']
        );
        $this->registerQueueExtension(
            [BackendOrdersHelper::class, 'delete'],
            [BackendExtender::class, 'refundDeleted']
        );
    }
}
