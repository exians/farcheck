<?php

// Separate process to test real cURL handshakes, without any external DNS or public server.
$tls = isset($argv[1]);
$context = stream_context_create($tls ? ['ssl' => [
    'local_cert' => $argv[1],
    'local_pk' => $argv[2],
    'verify_peer' => false,
]] : []);
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $message, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
echo stream_socket_get_name($server, false), "\n";
while ($client = @stream_socket_accept($server, 20)) {
    stream_set_timeout($client, 2);
    if ($tls && !@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
        fclose($client);
        continue;
    }
    $line = fgets($client);
    if (!$line) {
        fclose($client);
        continue;
    }
    $path = explode(' ', $line)[1];
    $host = '';
    while (($header = fgets($client)) && $header !== "\r\n") {
        if (str_starts_with($header, 'Host: ')) {
            $host = trim(substr($header, 6));
        }
    }
    echo "GET $path $host\n";
    if ($path === '/slow') {
        usleep(400000);
    }
    $extra = match ($path) {
        '/302' => "Location: /unexpected\r\n",
        '/large' => 'X-Long: ' . str_repeat('a', 70000) . "\r\n",
        default => '',
    };
    $code = match ($path) {
        '/500' => 500,
        '/302' => 302,
        default => 200,
    };
    @fwrite($client, "HTTP/1.1 $code Test\r\n$extra" . "Content-Length: 10000000\r\n\r\n");
    fclose($client);
}
