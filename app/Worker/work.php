<?php

use App\Worker\WorkerApi;
use App\Worker\WorkerLoop;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$key = trim((string) file_get_contents('/run/worker/value'));
if (!preg_match('/^[a-f0-9]{64}$/D', $key)) {
    exit(1);
}
(new WorkerLoop(new WorkerApi($key)))->run();
