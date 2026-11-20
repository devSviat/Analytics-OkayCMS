<?php

namespace Modules\Sviat\Analytics;

use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\Request;
use Okay\Core\Response;
use Okay\Core\Settings;
use Okay\Entities\OrderStatusEntity;
use Okay\Modules\Sviat\Analytics\Backend\Controllers\AnalyticsAdmin;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * Збереження сторінки налаштувань: секрет, який у форму не повертається, і запит
 * без чинного session_id.
 */
class SettingsSaveTest extends TestCase
{
    private const string SECRET_KEY = 'sviat__analytics__ga_api_secret';

    /** @var array<string, mixed> */
    private array $stored = [];

    public function testEmptySecretFieldKeepsTheSavedSecret(): void
    {
        $this->stored[self::SECRET_KEY] = 'saved_secret_0001';

        $this->save(['ga_api_secret' => '']);

        self::assertSame('saved_secret_0001', $this->stored[self::SECRET_KEY]);
    }

    public function testClearCheckboxDeletesTheSavedSecret(): void
    {
        $this->stored[self::SECRET_KEY] = 'saved_secret_0001';

        $this->save(['ga_api_secret' => '', 'clear_ga_api_secret' => '1']);

        self::assertSame('', $this->stored[self::SECRET_KEY]);
    }

    /** Галочка й новий ключ разом: галочка виграє, як у решті модулів із секретами. */
    public function testClearWinsOverANewSecret(): void
    {
        $this->stored[self::SECRET_KEY] = 'saved_secret_0001';

        $this->save(['ga_api_secret' => 'typed_secret_0002', 'clear_ga_api_secret' => '1']);

        self::assertSame('', $this->stored[self::SECRET_KEY]);
    }

    public function testNewSecretReplacesTheSavedOne(): void
    {
        $this->stored[self::SECRET_KEY] = 'saved_secret_0001';

        $this->save(['ga_api_secret' => 'typed_secret_0002']);

        self::assertSame('typed_secret_0002', $this->stored[self::SECRET_KEY]);
    }

    /** Сток 4.5.3 перевіряє session_id уже після контролера, тож модуль робить це сам. */
    public function testPostWithoutValidSessionChangesNothing(): void
    {
        $this->stored = [self::SECRET_KEY => 'saved_secret_0001', 'sviat__analytics__after_payment' => '1'];
        $before = $this->stored;

        $this->save(['clear_ga_api_secret' => '1', 'after_payment' => null, 'gtm_id' => 'GTM-ABCD123'], sessionValid: false);

        self::assertSame($before, $this->stored);
    }

    /** @param array<string, mixed> $post */
    private function save(array $post, bool $sessionValid = true): void
    {
        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(fn(string $key) => $this->stored[$key] ?? null);
        $settings->method('set')->willReturnCallback(function (string $key, $value) {
            $this->stored[$key] = $value;
        });

        $statuses = $this->createStub(OrderStatusEntity::class);
        $statuses->method('find')->willReturn([]);
        $entityFactory = $this->createStub(EntityFactory::class);
        $entityFactory->method('get')->willReturn($statuses);

        $controller = (new ReflectionClass(AnalyticsAdmin::class))->newInstanceWithoutConstructor();
        $props = [
            'request' => new class ($post, $sessionValid) extends Request {
                /** @param array<string, mixed> $post */
                public function __construct(private readonly array $post, private readonly bool $sessionValid)
                {
                }

                public function method($method = null)
                {
                    return $method === null ? 'POST' : strtolower((string) $method) === 'post';
                }

                public function post($name = null, $type = null, $default = null)
                {
                    return $name === null ? $this->post : ($this->post[$name] ?? $default);
                }

                public function checkSession()
                {
                    return $this->sessionValid;
                }
            },
            'settings' => $settings,
            'design' => $this->createStub(Design::class),
            'response' => $this->createStub(Response::class),
            'entityFactory' => $entityFactory,
        ];
        foreach ($props as $name => $value) {
            (new ReflectionProperty($controller, $name))->setValue($controller, $value);
        }

        $controller->fetch();
    }
}
