<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\Modules\EntityField;
use Okay\Entities\OrdersEntity;
use Okay\Entities\UsersEntity;
use Okay\Modules\Sviat\Analytics\Init\Init;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Колонки замовлення, з якими працює модуль, мусять з'являтися і на чистій установці, і при
 * оновленні з 1.0.x. Без них registerEntityField дає SQL-помилки, які ядро ковтає.
 */
class InitMigrationTest extends TestCase
{
    private const array ORDER_COLUMNS = [
        'cid' => 'varchar(100)',
        'sid' => 'varchar(100)',
        'analytics_sent' => 'tinyint(1)',
        'analytics_refund' => 'varchar(255)',
    ];

    public function testInstallCreatesEveryColumnTheModuleRegisters(): void
    {
        $init = new RecordingInit();
        $init->install();

        self::assertSame(self::ORDER_COLUMNS, $init->columns(OrdersEntity::class));
        self::assertSame(['cid' => 'varchar(100)'], $init->columns(UsersEntity::class));
    }

    public function testUpdateFrom10xCreatesTheSameColumns(): void
    {
        $init = new RecordingInit();
        $init->update_1_1_0();

        self::assertSame(self::ORDER_COLUMNS, $init->columns(OrdersEntity::class));
    }

    /**
     * Ядро не створює замовлення зі значенням для колонки модуля. NOT NULL без DEFAULT
     * у строгому sql_mode ламає оформлення; поблажливий режим ядра — лише налаштування.
     */
    public function testNotNullColumnsHaveADefault(): void
    {
        $init = new RecordingInit();
        $init->install();

        foreach ($init->fields() as $field) {
            if ($field->isNotNullable()) {
                self::assertNotNull($field->getDefault(), $field->getName() . ': NOT NULL без DEFAULT');
            }
        }
    }

    /**
     * Installer викликає update-методи до версії з module.json, тож метод з більшою версією
     * не виконається ніколи — так колонки й губилися.
     */
    public function testNoUpdateMethodIsNewerThanTheModule(): void
    {
        $manifest = json_decode((string) file_get_contents(
            dirname((string) new ReflectionClass(Init::class)->getFileName()) . '/module.json'
        ), true);
        $moduleVersion = $manifest['version'];

        foreach (new ReflectionClass(Init::class)->getMethods() as $method) {
            if (preg_match('~^update_(\d+)_(\d+)_(\d+)$~', $method->name, $m)) {
                self::assertTrue(
                    version_compare("$m[1].$m[2].$m[3]", $moduleVersion, '<='),
                    "{$method->name} новіший за версію модуля $moduleVersion і не виконається"
                );
            }
        }
    }
}

final class RecordingInit extends Init
{
    /** @var list<array{string, EntityField}> */
    public array $migrated = [];

    public function __construct()
    {
    }

    protected function setBackendMainController($className)
    {
    }

    protected function migrateEntityField($entityClassName, EntityField $field)
    {
        $this->migrated[] = [$entityClassName, $field];
    }

    /** @return list<EntityField> */
    public function fields(): array
    {
        return array_column($this->migrated, 1);
    }

    /** @return array<string, string> */
    public function columns(string $entity): array
    {
        $columns = [];
        foreach ($this->migrated as [$class, $field]) {
            if ($class === $entity) {
                $columns[$field->getName()] = $field->getType();
            }
        }

        return $columns;
    }
}
