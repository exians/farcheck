<?php

namespace App\Probe;

use Symfony\Component\Process\Process;

class DnsResolver
{
    /** @return list<string> */
    public function addresses(string $host, int $timeout): array
    {
        // PHP's blocking resolver cannot enforce a per-request deadline in the main process.
        $process = new Process([PHP_BINARY, __DIR__ . '/resolve.php', $host]);
        $process->setTimeout($timeout);
        $process->run();
        if (!$process->isSuccessful()) {
            return [];
        }

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
