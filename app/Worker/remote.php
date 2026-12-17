<?php

use App\Worker\WorkerApi;
use App\Worker\WorkerLoop;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

const CREDENTIALS = '/var/lib/farcheck/worker.json';

function readCode(): string
{
    $tty = stream_isatty(STDIN);
    if ($tty) {
        exec('stty -echo', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException('Cannot hide input');
        }
    }

    try {
        fwrite(STDERR, 'Одноразовый код: ');

        return trim((string) fgets(STDIN, 128));
    } finally {
        if ($tty) {
            exec('stty echo');
            fwrite(STDERR, "\n");
        }
    }
}

function pairWorker(): void
{
    fwrite(STDERR, 'HTTPS-адрес сервера: ');
    $server = rtrim(trim((string) fgets(STDIN, 512)), '/');
    $code = readCode();
    if (!preg_match('/^[a-f0-9]{32}$/D', $code)) {
        throw new InvalidArgumentException('Invalid pairing code');
    }
    $key = WorkerApi::pair($server, $code);
    if ($key === null) {
        throw new RuntimeException('Pairing failed');
    }

    umask(0077);
    $tmp = CREDENTIALS . '.tmp';
    $json = json_encode(compact('server', 'key'), JSON_THROW_ON_ERROR);
    if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, CREDENTIALS)) {
        throw new RuntimeException('Cannot save credentials');
    }
}

if (($argv[1] ?? '') === 'pair') {
    try {
        pairWorker();
        fwrite(STDERR, "Точка привязана. Запустите контейнер с новой привязкой.\n");
        exit(0);
    } catch (Throwable) {
        fwrite(STDERR, "Не удалось привязать точку. Проверьте адрес, сертификат, код и доступ к тому.\nЕсли код уже погашен, отзовите доступ в панели и выдайте новый код.\n");
        exit(1);
    }
}

try {
    $config = is_file(CREDENTIALS) ? json_decode((string) file_get_contents(CREDENTIALS), true) : null;
    if (!is_string($config['server'] ?? null) || !is_string($config['key'] ?? null)
        || !preg_match('/^[a-f0-9]{64}$/D', $config['key'])) {
        throw new RuntimeException('Missing credentials');
    }
    $api = new WorkerApi($config['key'], $config['server']);
} catch (Throwable) {
    fwrite(STDERR, "Сначала выполните привязку точки командой pair.\n");
    exit(1);
}

(new WorkerLoop($api))->run();
