<?php

use App\Models\Project;
use App\Models\Site;
use App\Models\User;
use App\Models\Worker;
use App\Monitoring\RunExchange;
use App\Monitoring\ScheduleRuns;
use App\Workers\WorkerAccess;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Process\Process;

uses(DatabaseMigrations::class);

// Separate PHP processes and PostgreSQL connections, with an explicit row lock barrier.
function racePanelRequests(string $uri, array $actors, string $key, ?string $body = null): array
{
    $table = match ($uri) {
        '/api/v1/pair' => 'workers',
        'complete' => 'monitors',
        default => 'installations',
    };
    $processes = [];
    DB::beginTransaction();
    try {
        DB::table($table)->lockForUpdate()->get();
        foreach ($actors as $id) {
            $process = new Process([PHP_BINARY, 'tests/request.php', $uri, (string) $id, $key]);
            $process->setInput($body);
            $process->start();
            $processes[] = $process;
        }
        $deadline = microtime(true) + 10;
        do {
            $blocked = DB::selectOne("SELECT count(*) AS n FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock' AND query LIKE ?", ["%$table%for update%"])->n;
            if ($blocked >= count($actors)) {
                break;
            }
            DB::statement('SELECT pg_stat_clear_snapshot()');
            usleep(20000);
        } while (microtime(true) < $deadline);
    } finally {
        DB::rollBack();
    }

    $statuses = [];
    foreach ($processes as $process) {
        $process->wait();
        expect($process->getErrorOutput())->toBe('');
        $statuses[] = trim($process->getOutput());
    }
    sort($statuses);
    expect($blocked)->toBe(count($actors), implode(' ', $statuses));

    return $statuses;
}

it('exchanges a pairing code only once under concurrent requests', function () {
    DB::table('installations')->update(['external_url' => 'https://status.example.org']);
    $issued = (new WorkerAccess())->issue(null, 'Remote');
    $body = json_encode(['code' => $issued['code']]);
    expect(racePanelRequests('/api/v1/pair', [1, 2], '', $body))->toBe(['200', '401']);
});

it('serializes competing cycle completions on the same monitor', function () {
    Queue::fake();
    $project = Project::forceCreate(['name' => 'Shop']);
    $site = Site::forceCreate(['name' => 'Store', 'url' => 'https://shop.example.org', 'project_id' => $project->id]);
    $worker = Worker::forceCreate(['name' => 'Local', 'key_hash' => hash('sha256', random_bytes(32))]);
    $site->workers()->attach($worker);
    $rule = $site->monitors()->create(['type' => 'http', 'interval_seconds' => 60, 'timeout_seconds' => 10, 'enabled' => true]);
    $exchange = new RunExchange();
    foreach ([0, 1] as $step) {
        (new ScheduleRuns())();
        $claim = $exchange->claim($worker->key_hash);
        $exchange->receive($worker->key_hash, $claim['id'], $claim['lease'], ['http_code' => 500, 'duration_ms' => 10]);
        $this->travel(60)->seconds();
    }
    expect(racePanelRequests('complete', [$rule->id, $rule->id], ''))->toBe(['done', 'done']);
    $this->assertDatabaseCount('incidents', 1);
    $this->assertDatabaseCount('incident_transitions', 1);
});

it('serializes setup and simultaneous administrator demotions', function () {
    $path = tempnam(sys_get_temp_dir(), 'worker-');
    file_put_contents($path, bin2hex(random_bytes(32)));
    try {
        expect(racePanelRequests('/setup', [1, 2], $path))->toBe(['302', '404']);
        $this->assertDatabaseCount('workers', 1);
        $admin = User::sole();
        $other = User::forceCreate(['name' => 'B', 'email' => 'b@example.org', 'is_admin' => true, 'password' => bin2hex(random_bytes(10))]);
        expect(racePanelRequests('/users', [$admin->id, $other->id], $path))->toBe(['302', '422']);
        expect(User::where('is_admin', true)->count())->toBe(1);
    } finally {
        unlink($path);
    }
});
