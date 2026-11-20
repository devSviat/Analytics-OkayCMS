<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\EntityFactory;
use Okay\Core\Settings;
use Okay\Modules\Sviat\Analytics\Helpers\AnalyticsHelper;
use Okay\Modules\Sviat\Analytics\Helpers\RefundHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Умови, за яких повернення взагалі можна надіслати.
 *
 * Подія `refund` у GA4 незворотна — видалити її з властивості не можна. Тому
 * рішення «слати чи ні» винесене в один метод: ним користуються і ручна кнопка
 * в картці замовлення, і автоматика за статусом. Дві схожі копії умов рано чи
 * пізно розійшлись би.
 */
class RefundEligibilityTest extends TestCase
{
    /** @dataProvider eligibleProvider */
    #[DataProvider('eligibleProvider')]
    public function testOrderIsEligible(array $order): void
    {
        self::assertTrue($this->helper()->isEligible((object) $order));
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function eligibleProvider(): array
    {
        return [
            'позначка старших версій' => [self::order(['analytics_sent' => 11])],
            // Покупку з давньою позначкою 1 модуль вважає надісланою (OrderAnalyticsStatus::GA4_SENT).
            'давня позначка 1'   => [self::order(['analytics_sent' => 1])],
            'лише GA4'           => [self::order(['analytics_sent' => 10])],
            'повернення порожнє рядком' => [self::order(['analytics_refund' => ''])],
        ];
    }

    /** @dataProvider rejectedProvider */
    #[DataProvider('rejectedProvider')]
    public function testOrderIsRejected(array $order): void
    {
        self::assertFalse($this->helper()->isEligible((object) $order));
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function rejectedProvider(): array
    {
        return [
            // Повернення без покупки прив'язати нема до чого.
            'purchase не надсилали' => [self::order(['analytics_sent' => 0])],
            'старша позначка «не в GA4»' => [self::order(['analytics_sent' => -1])],
            // cid і sid — це і є прив'язка до сесії покупця в GA4.
            'немає cid'             => [self::order(['cid' => ''])],
            'немає sid'             => [self::order(['sid' => null])],
            // Головний запобіжник від повтору.
            'повернення вже надіслано' => [self::order(['analytics_refund' => '{"mode":"all"}'])],
            'немає id'                 => [self::order(['id' => 0])],
        ];
    }

    /**
     * Замовлення без оплати проходить, лише поки вимкнено «рахувати після
     * оплати». Увімкнений прапорець — і неоплачене відсікається.
     */
    public function testUnpaidOrderIsRejectedWhenAfterPaymentIsOn(): void
    {
        $unpaid = (object) self::order(['paid' => 0]);

        self::assertTrue($this->helper()->isEligible($unpaid), 'прапорець вимкнено — оплата не має значення');
        self::assertFalse($this->helper(['sviat__analytics__after_payment' => 1])->isEligible($unpaid));
    }

    public function testPaidOrderPassesWithAfterPaymentOn(): void
    {
        $paid = (object) self::order(['paid' => 1]);

        self::assertTrue($this->helper(['sviat__analytics__after_payment' => 1])->isEligible($paid));
    }

    /** Порожній список статусів = автоматика вимкнена. Це стан за замовчуванням. */
    public function testNoStatusesConfiguredMeansNeverAutomatic(): void
    {
        self::assertSame([], $this->helper()->autoStatusIds());
        self::assertSame([], $this->helper(['sviat__analytics__refund_status_ids' => ''])->autoStatusIds());
    }

    public function testConfiguredStatusesAreParsedAsIntegers(): void
    {
        $helper = $this->helper(['sviat__analytics__refund_status_ids' => '5,7']);

        self::assertSame([5, 7], $helper->autoStatusIds());
    }

    /** Сміття в налаштуванні не має перетворюватись на статус 0. */
    public function testGarbageInTheSettingIsDropped(): void
    {
        $helper = $this->helper(['sviat__analytics__refund_status_ids' => '5,,0,abc,7']);

        self::assertSame([5, 7], $helper->autoStatusIds());
    }

    /** @return array<string, mixed> */
    private static function order(array $overrides = []): array
    {
        return $overrides + [
            'id'               => 42,
            'analytics_sent'   => 11,
            'cid'              => 'GA1.1.123.456',
            'sid'              => '1712345678',
            'analytics_refund' => null,
            'paid'             => 0,
        ];
    }

    /** @param array<string, mixed> $settings */
    private function helper(array $settings = []): RefundHelper
    {
        $fakeSettings = new class ($settings) extends Settings {
            /** @param array<string, mixed> $values */
            public function __construct(private array $values)
            {
                // Батьківський конструктор тягне Database і QueryFactory —
                // для рішення «слати чи ні» вони не потрібні.
            }

            public function get($param)
            {
                return $this->values[$param] ?? null;
            }
        };

        return new RefundHelper(
            (new \ReflectionClass(EntityFactory::class))->newInstanceWithoutConstructor(),
            (new \ReflectionClass(AnalyticsHelper::class))->newInstanceWithoutConstructor(),
            $fakeSettings
        );
    }
}
