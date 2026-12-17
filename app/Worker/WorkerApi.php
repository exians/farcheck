<?php

namespace App\Worker;

use InvalidArgumentException;

class WorkerApi
{
    private readonly string $origin;

    public function __construct(private readonly string $key, ?string $server = null)
    {
        if ($key !== '' && !preg_match('/^[a-f0-9]{64}$/D', $key)) {
            throw new InvalidArgumentException('Invalid worker key');
        }
        $this->origin = $server === null ? 'http://app' : self::httpsOrigin($server);
    }

    /**
     * Operator-supplied control server only. No paths, credentials or redirects.
     * Probe targets never select the API origin.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_scheme
     */
    private static function httpsOrigin(string $server): string
    {
        $server = strtolower($server);
        if (!preg_match('~^https://[a-zA-Z0-9.\[\]:-]+$~D', $server)
            || !filter_var($server, FILTER_VALIDATE_URL) || !parse_url($server, PHP_URL_HOST)) {
            throw new InvalidArgumentException('Invalid HTTPS origin');
        }

        return $server;
    }

    public static function pair(string $server, string $code): ?string
    {
        [$status, $body] = (new self('', $server))->request('pair', ['code' => $code], 10000);
        $key = $body['key'] ?? null;

        return $status === 200 && is_string($key) && preg_match('/^[a-f0-9]{64}$/D', $key) ? $key : null;
    }

    /** @return array{int, array|null} */
    public function post(?int $id = null, array $payload = [], int $timeoutMs = 5000): array
    {
        $path = $id === null ? 'runs/claim' : 'runs/' . $id . '/result';

        return $this->request($path, $payload, $timeoutMs);
    }

    /** @return array{int, array|null} */
    private function request(string $path, array $payload, int $timeoutMs): array
    {
        $headers = ['Accept: application/json', 'Content-Type: application/json', 'X-Worker-Version: 1.0'];
        if ($this->key !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->key;
        }
        $body = '';
        $curl = curl_init($this->origin . '/api/v1/' . $path);
        if (!$curl || !curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_PROTOCOLS => $this->origin === 'http://app' ? CURLPROTO_HTTP : CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 16384) {
                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ])) {
            return [0, null];
        }

        if (!curl_exec($curl)) {
            return [0, null];
        }
        $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $data = $code === 200 ? json_decode($body, true) : null;

        return [$code, is_array($data) ? $data : null];
    }
}
