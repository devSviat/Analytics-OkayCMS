<?php

namespace Okay\Modules\Sviat\Analytics\Backend\Controllers;

use Okay\Admin\Controllers\IndexAdmin;
use Okay\Entities\OrderStatusEntity;
use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use Okay\Modules\Sviat\Analytics\Settings\GtmSource;
use Okay\Modules\Sviat\Analytics\Settings\TrackingIds;

class AnalyticsAdmin extends IndexAdmin
{
    /** Перемикачі, які сторінка зберігає як є. */
    private const array SETTINGS = [
        'ga_debug_mode',
        'after_payment',
        // На робочому сайті поля немає, тож збереження форми там лишає перемикач вимкненим.
        'send_from_copy',
    ];

    /** @var array<string, string> поле => відхилене значення */
    private array $rejected = [];

    public function fetch()
    {
        // Сток 4.5.3 звіряє session_id лише після контролера, тож підроблений POST
        // устиг би переписати налаштування; перевіряємо до збереження.
        if ($this->request->method('post') && $this->request->checkSession()) {
            foreach (self::SETTINGS as $key) {
                $this->settings->set('sviat__analytics__' . $key, $this->request->post($key));
            }

            $this->saveValidated('gtm_id', $this->request->post('gtm_id'), TrackingIds::gtm(...));
            $this->saveGtmSource($this->request->post('gtm_source'), $this->request->post('gtm_gateway_path'));
            $this->saveValidated('ga_measurement_id', $this->request->post('ga_measurement_id'), TrackingIds::measurementId(...));
            $this->saveApiSecret($this->request->post('ga_api_secret'), $this->request->post('clear_ga_api_secret'));
            $this->settings->set('sviat__analytics__refund_status_ids', $this->normalizeStatusIds($this->request->post('refund_status_ids')));

            if ($this->rejected === []) {
                $this->design->assign('message_success', 'saved');
            }
        }

        $this->design->assign('rejected', $this->rejected);
        $this->design->assign('gtm_source', $this->currentGtmSource()->value);
        $this->design->assign('ga_api_secret_is_set', !empty($this->settings->get('sviat__analytics__ga_api_secret')));
        $this->design->assign('order_statuses', $this->entityFactory->get(OrderStatusEntity::class)->find());
        $this->design->assign('refund_status_ids', $this->selectedStatusIds());
        $this->design->assign('analytics_off_reason', AnalyticsHelper::offReason(getenv()));

        $this->response->setContent($this->design->fetch('analytics.tpl'));
    }

    /**
     * Відхилене значення не затирає збережене: порожнє на його місці мовчки
     * вимкнуло б аналітику, а сторінка казала б «збережено».
     *
     * @param callable(mixed): ?string $normalize
     */
    private function saveValidated(string $key, mixed $posted, callable $normalize): void
    {
        // Поля немає в POST: форма його не надсилала, тож і міняти нічого.
        if ($posted === null) {
            return;
        }

        $value = $normalize($posted);
        if ($value === null) {
            $this->reject($key, $posted);
            return;
        }

        $this->settings->set('sviat__analytics__' . $key, $value);
    }

    /**
     * Поле секрету завжди приходить порожнім: значення в HTML не друкується.
     * Тож порожнє означає «не змінювати», а стерти можна лише окремою галочкою.
     */
    private function saveApiSecret(mixed $posted, mixed $clear): void
    {
        if (!empty($clear)) {
            $this->settings->set('sviat__analytics__ga_api_secret', '');
            return;
        }

        $secret = TrackingIds::apiSecret($posted);
        if ($secret === '') {
            return;
        }
        if ($secret === null) {
            // Що саме ввели, не показуємо: це міг бути справжній секрет з одруком.
            $this->rejected['ga_api_secret'] = '';
            return;
        }

        $this->settings->set('sviat__analytics__ga_api_secret', $secret);
    }

    private function saveGtmSource(mixed $source, mixed $path): void
    {
        $source = is_string($source) ? GtmSource::tryFrom($source) : null;
        if ($source === GtmSource::Gateway) {
            $normalized = $this->normalizeGatewayPath($path);
            // Шлюз без шляху — це той самий googletagmanager.com, тільки під іншою назвою.
            if ($normalized === null || $normalized === '') {
                $this->reject('gtm_gateway_path', $path);
                return;
            }
            $this->settings->set('sviat__analytics__gtm_gateway_path', $normalized);
        } elseif ($source === GtmSource::Google) {
            $this->settings->set('sviat__analytics__gtm_gateway_path', '');
        } elseif ($source === null) {
            return;
        }

        $this->settings->set('sviat__analytics__gtm_first_party', $source === GtmSource::Cdn ? 1 : 0);
    }

    private function currentGtmSource(): GtmSource
    {
        return match (true) {
            !empty($this->settings->get('sviat__analytics__gtm_first_party')) => GtmSource::Cdn,
            !empty($this->settings->get('sviat__analytics__gtm_gateway_path')) => GtmSource::Gateway,
            default => GtmSource::Google,
        };
    }

    private function reject(string $key, mixed $posted): void
    {
        $this->rejected[$key] = is_scalar($posted) ? trim((string) $posted) : '';
    }

    /**
     * Статуси, при переході в які повернення надсилається саме.
     *
     * Порожній список — стан за замовчуванням: подія в GA4 незворотна, тож
     * вмикати автоматику має бути свідомою дією.
     *
     * @return array<int>
     */
    private function selectedStatusIds(): array
    {
        $raw = $this->settings->get('sviat__analytics__refund_status_ids');

        return $raw === null || $raw === ''
            ? []
            : array_values(array_filter(array_map(intval(...), explode(',', (string) $raw))));
    }

    private function normalizeStatusIds(mixed $posted): string
    {
        if (!is_array($posted)) {
            return '';
        }

        $ids = array_values(array_unique(array_filter(array_map(intval(...), $posted))));

        return implode(',', $ids);
    }

    /**
     * Шлях Google tag gateway: з нього тягнеться контейнер замість
     * googletagmanager.com.
     *
     * Приймається лише шлях у межах свого домену. Абсолютна адреса тут означала б
     * інший третьосторонній домен — тобто рівно те, від чого шлюз і рятує, — тож
     * така не зберігається взагалі.
     *
     * @return string|null шлях; '' — свідомо порожнє поле; null — значення відхилено
     */
    private function normalizeGatewayPath(mixed $posted): ?string
    {
        if (!is_scalar($posted)) {
            return null;
        }

        $path = trim((string) $posted);
        if ($path === '') {
            return '';
        }

        // Значення їде в рядок JS завантажувача, тож лапка чи керівний символ
        // там - уже не одрук. Друга коса на початку - адреса чужого домену.
        if (str_starts_with($path, '//') || !preg_match('~^[A-Za-z0-9/_-]+$~', $path)) {
            return null;
        }

        return '/' . trim($path, '/');
    }
}
