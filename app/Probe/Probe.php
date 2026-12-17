<?php

namespace App\Probe;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Throwable;

final class Probe
{
    public function __construct(
        private readonly DnsResolver $dns = new DnsResolver(),
        private readonly CurlTransport $transport = new CurlTransport(),
    ) {}

    public function measure(string $type, string $url, int $timeout): array
    {
        $start = hrtime(true);
        try {
            $result = $this->check($type, $url, $timeout, $start);
        } catch (ProcessTimedOutException) {
            $result = ['error' => 'timeout'];
        } catch (Throwable) {
            $result = ['error' => 'worker'];
        }

        return $result + ['duration_ms' => (int) round((hrtime(true) - $start) / 1_000_000)];
    }

    private function check(string $type, string $url, int $timeout, int $start): array
    {
        if (!in_array($type, ['http', 'tls'], true)
            || ($type === 'tls' && !str_starts_with(strtolower($url), 'https://'))
            || $timeout < 1 || $timeout > 60) {
            return ['error' => 'policy'];
        }

        $destination = $this->resolve($url, $timeout);
        if (isset($destination['error'])) {
            return $destination;
        }

        $remaining = $timeout * 1000 - (int) ceil((hrtime(true) - $start) / 1_000_000);
        if ($remaining <= 0) {
            return ['error' => 'timeout'];
        }

        return $this->transport->check($type, $destination['url'], $destination['ip'], $remaining);
    }

    /**
     * Only HTTP(S) with a pinned public destination may reach the transport.
     *
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape file
     */
    private function resolve(string $url, int $timeout): array
    {
        $host = Target::host($url);
        if ($host === null) {
            return ['error' => 'policy'];
        }
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->dns->addresses($host, $timeout);
        if (!$addresses) {
            return ['error' => 'dns'];
        }
        foreach ($addresses as $ip) {
            if (!Target::isPublic($ip)) {
                return ['error' => 'policy'];
            }
        }

        return ['url' => $url, 'ip' => $addresses[0]];
    }
}
