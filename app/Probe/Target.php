<?php

namespace App\Probe;

final class Target
{
    public static function host(string $url): ?string
    {
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || ($parts['port'] ?? 1) === 0) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $ip = substr($host, 1, -1);

            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && self::isPublic($ip) ? $ip : null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPublic($host) ? $host : null;
        }

        // Reject alternative numeric IPv4 spellings before any URL reaches cURL.
        if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !str_contains($host, '.')
            || preg_match('/\.(?:localhost|local|internal|lan|test|invalid|0x[0-9a-f]+|\d+)?$/', $host)) {
            return null;
        }

        return $host;
    }

    public static function isPublic(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return false;
        }

        if (str_contains($ip, ':')) {
            // Only global unicast, excluding transition prefixes and documentation space.
            $packed = inet_pton($ip);
            if ($packed === false) {
                return false;
            }
            $hex = bin2hex($packed);

            return in_array($hex[0], ['2', '3'], true)
                && !preg_match('/^(?:2002|20010000|3fff0)/', $hex);
        }

        return (int) explode('.', $ip)[0] < 224 && !str_starts_with($ip, '192.88.99.');
    }
}
