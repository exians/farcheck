<?php

use App\Probe\CurlTransport;
use App\Probe\DnsResolver;
use App\Probe\Probe;
use App\Probe\Target;
use Symfony\Component\Process\Process;

function withWebsite(array $args, Closure $check): void
{
    $server = new Process([PHP_BINARY, __DIR__ . '/../fixtures/website.php', ...$args]);
    $server->setTimeout(5);
    $server->start();
    try {
        $server->waitUntil(fn($type, $output) => str_contains($output, '127.0.0.1:'));
        $port = (int) explode(':', $server->getOutput())[1];
        $check($port, $server);
    } finally {
        $server->stop(0.2);
    }
}

it('reads GET headers without following redirects or downloading bodies', function () {
    withWebsite([], function (int $port, Process $server) {
        $transport = new CurlTransport();
        $check = fn($path) => $transport->check('http', "http://shop.example.org:$port/$path", '127.0.0.1', 250);
        foreach ([200, 302, 500] as $code) {
            expect($check($code))->toBe(['http_code' => $code]);
        }
        expect($check('large'))->toBe(['error' => 'headers'])
            ->and($check('slow'))->toBe(['error' => 'timeout'])
            ->and($server->getOutput())->toContain("GET /302 shop.example.org:$port")->not->toContain('unexpected');
    });
});

it('validates the TLS chain, hostname and dates with a real TLS endpoint', function () {
    $key = tempnam(sys_get_temp_dir(), 'key-');
    $cert = tempnam(sys_get_temp_dir(), 'cert-');
    $expired = tempnam(sys_get_temp_dir(), 'expired-');
    try {
        (new Process(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '7', '-subj', '/CN=shop.example.org', '-addext', 'subjectAltName=DNS:shop.example.org', '-keyout', $key, '-out', $cert]))->mustRun();
        (new Process([
            'openssl', 'x509', '-in', $cert, '-signkey', $key,
            '-not_before', '20200101000000Z', '-not_after', '20200102000000Z', '-out', $expired,
        ]))->mustRun();

        withWebsite([$cert, $key], function (int $port, Process $server) use ($cert) {
            $transport = new CurlTransport($cert);
            $url = "https://shop.example.org:$port/";
            $result = $transport->check('tls', $url, '127.0.0.1', 1500);
            expect($result)->toHaveKey('expires_at')
                ->and($result['expires_at'])->toBeGreaterThan(time())->toBeLessThanOrEqual(time() + 7 * 86400)
                ->and($server->getOutput())->not->toContain('GET')
                ->and($transport->check('http', $url, '127.0.0.1', 1500))->toBe(['http_code' => 200])
                ->and($transport->check('tls', "https://other.example.org:$port/", '127.0.0.1', 1500))->toBe(['error' => 'hostname'])
                ->and((new CurlTransport())->check('tls', $url, '127.0.0.1', 1500))->toBe(['error' => 'untrusted']);
        });

        withWebsite([$expired, $key], function (int $port) use ($expired) {
            expect((new CurlTransport($expired))->check('tls', "https://shop.example.org:$port/", '127.0.0.1', 1500))
                ->toBe(['error' => 'expired']);
        });
    } finally {
        foreach ([$key, $cert, $expired] as $file) {
            unlink($file);
        }
    }
});

it('rejects unsafe literals and ambiguous targets before opening a socket', function () {
    foreach (['127.0.0.1', '[::1]', '[::ffff:127.0.0.1]', '[64:ff9b::a00:1]', '10.0.0.9', '169.254.169.254', '224.1.2.3', '0177.0.0.1', '2130706433', 'localhost', 'u:p@shop.example.org', 'a.local', '0x7f.0x1'] as $host) {
        expect(Target::host("https://$host/"))->toBeNull();
    }
    expect(Target::host('file:///tmp/data'))->toBeNull()
        ->and(Target::host('https://[2606:4700:4700::1111]'))->toBe('2606:4700:4700::1111');
});

it('pins a single resolution, checks both families and revalidates changes on the next run', function () {
    $dns = Mockery::mock(DnsResolver::class);
    $dns->shouldReceive('addresses')->with('shop.example.org', 2)->times(4)
        ->andReturn(['8.8.8.8'], ['127.0.0.1'], ['8.8.8.8', '::ffff:10.1.2.3'], []);
    $http = Mockery::mock(CurlTransport::class);
    $url = 'https://shop.example.org';
    $http->shouldReceive('check')->once()->with('http', $url, '8.8.8.8', Mockery::type('int'))->andReturn(['http_code' => 200]);
    $probe = new Probe($dns, $http);
    expect($probe->measure('http', $url, 2)['http_code'])->toBe(200)
        ->and($probe->measure('http', $url, 2)['error'])->toBe('policy')
        ->and($probe->measure('tls', $url, 2)['error'])->toBe('policy')
        ->and($probe->measure('tls', $url, 2)['error'])->toBe('dns');
});
