<?php

namespace Modules\Sviat\Analytics\Support;

use RuntimeException;

/**
 * Локальна підміна /mp/collect на вбудованому сервері PHP: відповідає кодом з останнього сегмента шляху
 * (`/mp/503` → 503) і пише тіла запитів у файл. До справжнього Google тести не ходять.
 */
final class MpStubServer
{
    /** @var resource */
    private $process;

    private function __construct(private readonly string $dir, public readonly int $port, $process)
    {
        $this->process = $process;
    }

    public static function start(): self
    {
        $dir = sys_get_temp_dir() . '/mp-stub-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/router.php', <<<'PHP'
            <?php
            file_put_contents(__DIR__ . '/requests.jsonl', json_encode([
                'path' => parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),
                'body' => json_decode((string) file_get_contents('php://input'), true),
            ]) . "\n", FILE_APPEND);
            http_response_code((int) basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)));
            PHP);

        $port = self::freePort();
        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $dir . '/router.php'],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            throw new RuntimeException('php -S не стартував');
        }

        // Очікування готовності сокета, а не пауза навмання: виходить, щойно сервер приймає з'єднання.
        for ($try = 0; $try < 250; $try++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
            if ($socket !== false) {
                fclose($socket);

                return new self($dir, $port, $process);
            }
            usleep(20_000);
        }
        proc_terminate($process);
        throw new RuntimeException('php -S не відповів на порту ' . $port);
    }

    /** Порт, на якому зараз ніхто не слухає: з'єднання туди відхиляється ще до відправки тіла. */
    public static function freePort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $name = (string) stream_socket_get_name($server, false);
        fclose($server);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    public function url(int $status): string
    {
        return 'http://127.0.0.1:' . $this->port . '/mp/' . $status;
    }

    /** @return list<array{path: string, body: array<string, mixed>}> */
    public function requests(): array
    {
        $file = $this->dir . '/requests.jsonl';
        if (!is_file($file)) {
            return [];
        }

        return array_map(
            static fn(string $line): array => json_decode($line, true),
            file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        );
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
        exec('rm -rf ' . escapeshellarg($this->dir));
    }
}
