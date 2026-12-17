<?php

// A failed lookup of either family must never authorize a partial answer.
$addresses = [];
foreach ([DNS_A, DNS_AAAA] as $family) {
    $records = @dns_get_record($argv[1] . '.', $family);
    if ($records === false) {
        exit(1);
    }
    foreach ($records as $record) {
        $ip = $record['ip'] ?? $record['ipv6'] ?? null;
        if ($ip !== null) {
            $addresses[] = $ip;
        }
    }
}

fwrite(STDOUT, json_encode(array_values(array_unique($addresses)), JSON_THROW_ON_ERROR));
