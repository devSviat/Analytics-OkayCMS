<?php

namespace Okay\Modules\Sviat\Analytics\Helpers;

use Okay\Core\Settings;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final readonly class AnalyticsHelper
{
    private const string ENDPOINT = 'https://www.google-analytics.com/mp/collect';

    /** @param string $endpoint інша адреса — лише для тестів */
    public function __construct(
        private Settings $settings,
        private LoggerInterface $logger = new NullLogger(),
        private string $endpoint = self::ENDPOINT,
    ) {
    }

    /**
     * @return bool false — подію не надіслано: вимкнено для копії, немає ключа або запит точно не дійшов до Google
     */
    public function mp_collect(array $payload): bool
    {
        $api_secret = $this->settings->get('sviat__analytics__ga_api_secret');
        $measurement_id = $this->settings->get('sviat__analytics__ga_measurement_id');
        $debug_mode = $this->settings->get('sviat__analytics__ga_debug_mode');
        if ($debug_mode) {
            $payload['events'][0]['params']['debug_mode'] = 1;
        }
        $payload = self::normalizePayload($payload);
        // Копія робочої бази несе живий ключ: подія зі стенду завищила б дохід у GA4.
        if (!self::eventsAllowed(self::sendFromCopy($this->settings))) {
            return false;
        }
        if (!empty($api_secret) && !empty($measurement_id)) {
            $curl = curl_init();
            $url = $this->endpoint . '?' . http_build_query([
                'api_secret' => $api_secret,
                'measurement_id' => $measurement_id,
            ]);
            $data = json_encode($payload, JSON_UNESCAPED_UNICODE);
            curl_setopt_array($curl, [
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_URL => $url,
                CURLOPT_HTTPHEADER => ['Content-Type:application/json', "Content-Length:" . strlen($data)],
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $data,
                // Виклик блокує запит користувача, а з відповіді потрібен лише код:
                // без межі одна недоступність Google підвішувала б сторінку до
                // таймауту fpm. Тим паче що автоматика за статусом шле подію на
                // кожне замовлення в пачці.
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 5,
                // У api_secret їде ключ доступу до нашої властивості GA4, тож
                // сертифікат перевіряємо: вимкнена перевірка робить його
                // здобиччю будь-якого посередника.
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            curl_exec($curl);
            $errno = curl_errno($curl);
            $httpCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $uploaded = (int) curl_getinfo($curl, CURLINFO_SIZE_UPLOAD_T);
            if (self::delivered($errno, $uploaded, $httpCode)) {
                return true;
            }
            $this->logger->warning(sprintf(
                'Analytics: подію %s (transaction_id %s) не надіслано в GA4: curl errno %d, HTTP %d',
                (string) ($payload['events'][0]['name'] ?? '?'),
                (string) ($payload['events'][0]['params']['transaction_id'] ?? '-'),
                $errno,
                $httpCode
            ));
            return false;
        }
        return false;
    }

    /**
     * Чи вважати подію надісланою. MP на зміст запиту помилок не повертає, тож «не надіслано» — лише коли запит
     * точно не дійшов: збій curl до відправки тіла (DNS, з'єднання, TLS) або 5xx/429 від Google.
     * Таймаут після відправленого тіла — надіслано: повтор там ризикує дублем покупки, а втрату не видно.
     */
    public static function delivered(int $errno, int $uploadedBytes, int $httpCode): bool
    {
        if ($errno !== 0) {
            return $uploadedBytes > 0;
        }

        return $httpCode < 500 && $httpCode !== 429;
    }

    /**
     * Чи можна слати події з цього процесу. Вирішують лише явні змінні оточення, не адреса сайту:
     * за reverse proxy PHP бачить внутрішню адресу (127.0.0.1, ім'я контейнера), і робочий сайт вгадувався б як копія.
     *
     * @param bool $sendFromCopy перемикач у налаштуваннях модуля: свідомо надсилати з копії, щоб перевірити аналітику
     */
    public static function eventsAllowed(bool $sendFromCopy = false): bool
    {
        return $sendFromCopy || self::offReason(getenv()) === null;
    }

    public static function sendFromCopy(Settings $settings): bool
    {
        return !empty($settings->get('sviat__analytics__send_from_copy'));
    }

    /**
     * Чому події не йдуть, для попередження в адмінці.
     *
     * @param array<string, string> $env
     * @return 'local'|'stage'|null null — події йдуть
     */
    public static function offReason(array $env): ?string
    {
        return match (true) {
            ($env['APP_ENV'] ?? '') === 'dev' => 'local',
            !self::isLiveEnvironment($env) => 'stage',
            default => null,
        };
    }

    /**
     * APP_ENV=dev задає локальний docker-стек, PRODUCTION_DOMAIN — стенд розробки. Обидва зазвичай несуть
     * копію робочої бази з живим ключем. Без цих змінних (звичайний хостинг) оточення вважається живим.
     *
     * @param array<string, string> $env
     */
    public static function isLiveEnvironment(array $env): bool
    {
        return ($env['APP_ENV'] ?? '') !== 'dev' && trim($env['PRODUCTION_DOMAIN'] ?? '') === '';
    }

    /**
     * GA4 вимагає transaction_id рядком, а PDO із PHP 8.1 віддає id як int.
     * Число GA4 приймає без помилки, але записує транзакцію без номера.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function normalizePayload(array $payload): array
    {
        foreach ($payload['events'] ?? [] as $i => $event) {
            if (isset($event['params']['transaction_id'])) {
                $payload['events'][$i]['params']['transaction_id'] = (string) $event['params']['transaction_id'];
            }
        }

        return $payload;
    }
}
