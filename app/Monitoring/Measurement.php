<?php

namespace App\Monitoring;

use Illuminate\Validation\ValidationException;

final class Measurement
{
    public const array ERRORS = [
        'policy', 'worker', 'dns', 'connect', 'timeout', 'handshake', 'untrusted',
        'hostname', 'not_yet_valid', 'expired', 'headers', 'protocol',
    ];

    public static function normalize(string $type, array $data): array
    {
        $metric = $type === 'http' ? 'http_code' : 'expires_at';
        $expected = isset($data['error']) ? 'error' : $metric;
        if (!isset($data[$expected]) || count($data) !== 2) {
            throw ValidationException::withMessages(['measurement' => 'Expected duration_ms and one matching measurement.']);
        }

        return [
            'duration_ms' => (int) $data['duration_ms'],
            'http_code' => isset($data['http_code']) ? (int) $data['http_code'] : null,
            'expires_at' => isset($data['expires_at']) ? (int) $data['expires_at'] : null,
            'error' => $data['error'] ?? null,
        ];
    }

    public static function status(array $measurement, int $now): string
    {
        if ($measurement['error'] !== null) {
            return in_array($measurement['error'], ['policy', 'worker'], true) ? 'missing' : 'failed';
        }
        if ($measurement['http_code'] !== null) {
            return $measurement['http_code'] < 400 ? 'ok' : 'failed';
        }

        $remaining = $measurement['expires_at'] - $now;

        return match (true) {
            $remaining <= 0 => 'failed',
            $remaining <= 14 * 86400 => 'warning',
            default => 'ok',
        };
    }
}
