<?php

// Each consumer receives only the read-only volumes it needs.
$files = [
    '/run/key/value' => 'base64:' . base64_encode(random_bytes(32)),
    '/run/worker/value' => bin2hex(random_bytes(32)),
    '/run/admin/value' => bin2hex(random_bytes(32)),
    '/run/database/value' => bin2hex(random_bytes(32)),
    '/run/cache/redis.conf' => 'requirepass ' . bin2hex(random_bytes(32)),
];

foreach ($files as $path => $value) {
    if (file_exists($path)) {
        if (filesize($path) !== strlen($value)) {
            throw new RuntimeException("Invalid secret file: $path");
        }

        continue;
    }

    // An interrupted first boot must never leave a partial credential.
    $temp = $path . '.tmp';
    if (file_put_contents($temp, $value) !== strlen($value)
        || !chmod($temp, 0444)
        || !rename($temp, $path)) {
        throw new RuntimeException("Unable to initialize $path");
    }
}

echo "Credentials ready.\n";
