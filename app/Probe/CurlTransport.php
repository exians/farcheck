<?php

namespace App\Probe;

use CurlHandle;

class CurlTransport
{
    public function __construct(private readonly ?string $caFile = null) {}

    public function check(string $type, string $url, string $ip, int $milliseconds): array
    {
        $tls = $type === 'tls';
        $port = parse_url($url, PHP_URL_PORT) ?? (str_starts_with(strtolower($url), 'https://') ? 443 : 80);
        $address = str_contains($ip, ':') ? "[$ip]" : $ip;
        $curl = curl_init();
        $bytes = 0;
        $status = null;
        $complete = false;

        $options = [
            CURLOPT_URL => $url,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            // Pin the socket destination even if DNS changes. SNI, Host and peer verification use the URL.
            CURLOPT_CONNECT_TO => ["::$address:$port"],
            CURLOPT_TIMEOUT_MS => $milliseconds,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Farcheck/1',
            CURLOPT_CONNECT_ONLY => $tls,
            CURLOPT_CERTINFO => $tls,
            CURLOPT_HEADERFUNCTION => static function (CurlHandle $handle, string $line) use (&$status, &$bytes, &$complete): int {
                $bytes += strlen($line);
                if ($bytes > 65536) {
                    return 0;
                }
                if (preg_match('~^HTTP/\S+ (\d{3})~', $line, $matches)) {
                    $status = (int) $matches[1];
                }
                if ($line === "\r\n" && $status >= 200) {
                    $complete = true;

                    return 0;
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static fn(): int => 0,
        ];
        if ($this->caFile !== null) {
            $options[CURLOPT_CAINFO] = $this->caFile;
        }
        if (!$curl || !curl_setopt_array($curl, $options)) {
            return ['error' => 'worker'];
        }

        $success = curl_exec($curl);
        if ($complete && !$tls && $status >= 200 && $status <= 599) {
            return ['http_code' => $status];
        }
        if ($bytes > 65536) {
            return ['error' => 'headers'];
        }
        if (!$success) {
            return ['error' => $this->error($curl)];
        }
        if (!$tls) {
            return ['error' => 'protocol'];
        }

        $pem = curl_getinfo($curl, CURLINFO_CERTINFO)[0]['Cert'] ?? null;
        $certificate = $pem ? openssl_x509_parse($pem) : false;

        return isset($certificate['validTo_time_t'])
            ? ['expires_at' => $certificate['validTo_time_t']]
            : ['error' => 'worker'];
    }

    private function error(CurlHandle $curl): string
    {
        return match (curl_errno($curl)) {
            CURLE_OPERATION_TIMEDOUT => 'timeout',
            CURLE_COULDNT_CONNECT => 'connect',
            CURLE_SSL_CONNECT_ERROR => 'handshake',
            CURLE_SSL_CACERT_BADFILE => 'worker',
            CURLE_SSL_CACERT => match (curl_getinfo($curl, CURLINFO_SSL_VERIFYRESULT)) {
                62, 64 => 'hostname',
                9 => 'not_yet_valid',
                10 => 'expired',
                // Some cURL/OpenSSL pairs report a generic verification code for a name mismatch.
                0, 1 => preg_match('/subject name|does not match/i', curl_error($curl)) ? 'hostname' : 'untrusted',
                default => 'untrusted',
            },
            default => 'protocol',
        };
    }
}
