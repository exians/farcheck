<?php

use App\Jobs\RecordHeartbeat;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
abort_unless($app->environment('testing'), 403);
config(['farcheck.worker_key_path' => $argv[3], 'cache.default' => 'array', 'session.driver' => 'array']);
$id = $argv[2];
if ($argv[1] === 'complete') {
    (new App\Monitoring\FinishCycles())->finish((int) $id);
    exit('done');
}
if ($argv[1] === '/api/v1/pair') {
    config(['farcheck.proxy' => true]);
    $request = Request::create($argv[1], 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], stream_get_contents(STDIN));
} elseif ($argv[1] === '/setup') {
    Cache::put(RecordHeartbeat::KEY, true);
    $password = bin2hex(random_bytes(10));
    $request = Request::create('/setup', 'POST', [
        'name' => 'A', 'email' => "user$id@example.org", 'location' => 'Local',
        'timezone' => 'UTC', 'password' => $password, 'password_confirmation' => $password,
    ]);
} else {
    $request = Request::create("/users/$id", 'PATCH', ['is_admin' => false]);
    $app->instance('request', $request);
    Auth::onceUsingId($id);
}
$request->headers->set('Accept', 'application/json');
echo $kernel->handle($request)->getStatusCode();
