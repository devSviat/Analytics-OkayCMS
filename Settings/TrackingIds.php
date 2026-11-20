<?php

namespace Okay\Modules\Sviat\Analytics\Settings;

/**
 * Формати ідентифікаторів, які вітрина друкує в JS і в адреси.
 *
 * Кожен метод повертає нормалізоване значення, '' для порожнього поля або null,
 * якщо значення не схоже на ідентифікатор і зберігати його не можна.
 */
final class TrackingIds
{
    private const string GTM = '~^GTM-[A-Z0-9]{4,12}$~';
    private const string MEASUREMENT_ID = '~^G-[A-Z0-9]{4,16}$~';
    private const string API_SECRET = '~^[A-Za-z0-9_-]{10,64}$~';

    public static function gtm(mixed $value): ?string
    {
        return self::match(self::GTM, $value, true);
    }

    public static function measurementId(mixed $value): ?string
    {
        return self::match(self::MEASUREMENT_ID, $value, true);
    }

    /** Секрет іде в адресу запиту до GA4, тож лише символи, що не потребують кодування. */
    public static function apiSecret(mixed $value): ?string
    {
        return self::match(self::API_SECRET, $value, false);
    }

    private static function match(string $pattern, mixed $value, bool $uppercase): ?string
    {
        if ($value === null) {
            return '';
        }
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if ($uppercase) {
            $value = strtoupper($value);
        }

        return preg_match($pattern, $value) === 1 ? $value : null;
    }
}
