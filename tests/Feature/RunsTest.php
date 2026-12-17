<?php

use App\Models\Project;
use App\Models\Site;
use App\Models\User;
use App\Models\Worker;
use App\Monitoring\ScheduleRuns;
use App\Probe\CurlTransport;
use App\Probe\Probe;
use App\Worker\WorkerApi;
use App\Worker\WorkerLoop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->freezeSecond();
    $this->project = Project::forceCreate(['name' => 'Shop']);
    $this->site = Site::forceCreate(['name' => 'Store', 'url' => 'https://shop.example.org', 'project_id' => $this->project->id]);
    $this->monitor = $this->site->monitors()->create(['type' => 'http', 'interval_seconds' => 60, 'timeout_seconds' => 10, 'enabled' => true]);
    foreach (['local', 'other'] as $name) {
        $key = bin2hex(random_bytes(32));
        $this->{$name} = Worker::forceCreate(['name' => $name, 'key_hash' => hash('sha256', $key), 'is_local' => $name === 'local']);
        $this->{$name . 'Auth'} = ['Authorization' => "Bearer $key"];
    }
    $this->project->workers()->attach([$this->local->id, $this->other->id]);
    $this->site->workers()->attach($this->local);
    $this->claim = '/api/v1/runs/claim';
});

it('snapshots assignments once, skips missed intervals, disabled rules and paused sites', function () {
    $tick = new ScheduleRuns();
    $this->site->workers()->attach($this->other);
    $this->site->monitors()->create(['type' => 'tls', 'interval_seconds' => 60, 'timeout_seconds' => 10, 'enabled' => false]);
    $tick();
    $tick();
    $this->assertDatabaseCount('runs', 2);
    $this->travel(65)->minutes();
    $this->postJson($this->claim, [], $this->localAuth)->assertNoContent();
    $tick();
    $this->assertDatabaseCount('runs', 4);
    $this->assertDatabaseHas('runs', ['worker_id' => $this->other->id, 'scheduled_at' => now()]);
    $this->site->paused = true;
    $this->site->save();
    $this->travel(1)->minute();
    $tick();
    $this->assertDatabaseCount('runs', 4);
});

it('isolates claims and acknowledges only identical deliveries', function () {
    (new ScheduleRuns())();
    $this->postJson($this->claim)->assertUnauthorized();
    $this->postJson($this->claim, [], $this->otherAuth)->assertUnauthorized();
    config(['farcheck.proxy' => true]);
    $this->postJson($this->claim, [], $this->otherAuth)->assertNoContent();
    config(['farcheck.proxy' => false]);
    $run = $this->postJson($this->claim, [], $this->localAuth)->assertOk()->assertJson([
        'type' => 'http', 'timeout_seconds' => 10, 'lease_seconds' => 20, 'url' => $this->site->url,
    ])->json();
    $this->postJson($this->claim, [], $this->localAuth)->assertNoContent();
    $path = '/api/v1/runs/' . $run['id'] . '/result';
    $payload = ['lease' => $run['lease'], 'measurement' => ['duration_ms' => 12, 'http_code' => 302]];
    config(['farcheck.proxy' => true]);
    $this->postJson($path, $payload, $this->otherAuth)->assertNotFound();
    config(['farcheck.proxy' => false]);
    foreach ([['expires_at' => 1234], ['http_code' => 200, 'error' => 'dns'], ['error' => 'unknown'], ['status' => 'ok']] as $extra) {
        $this->postJson($path, ['measurement' => ['duration_ms' => 1] + $extra] + $payload, $this->localAuth)->assertUnprocessable();
    }
    $this->postJson($path, $payload, $this->localAuth)->assertNoContent();
    $this->travel(30)->seconds();
    $this->postJson($path, $payload, $this->localAuth)->assertNoContent();
    $payload['measurement']['http_code'] = 500;
    $this->postJson($path, $payload, $this->localAuth)->assertConflict();
    $this->postJson($this->claim, [], $this->localAuth)->assertNoContent();
    $this->assertDatabaseCount('results', 1);
    $this->assertDatabaseHas('results', ['status' => 'ok', 'http_code' => 302]);
});

it('expires leases and rejects superseded work after a settings change', function () {
    (new ScheduleRuns())();
    $run = $this->postJson($this->claim, [], $this->localAuth)->json();
    $path = '/api/v1/runs/' . $run['id'] . '/result';
    $data = ['lease' => $run['lease'], 'measurement' => ['duration_ms' => 5, 'error' => 'dns']];
    $this->travel(20)->seconds();
    $this->postJson($path, $data, $this->localAuth)->assertConflict();
    $new = $this->postJson($this->claim, [], $this->localAuth)->assertJson(['id' => $run['id']])->json();
    $this->postJson($path, $data, $this->localAuth)->assertConflict();
    $this->monitor->increment('revision');
    $this->postJson($path, ['lease' => $new['lease']] + $data, $this->localAuth)->assertNotFound();
    $this->assertDatabaseCount('results', 0);
});

it('classifies results on the server', function (array $metric, string $status) {
    if (isset($metric['expires_at'])) {
        $this->monitor->update(['type' => 'tls']);
        $metric['expires_at'] += now()->timestamp;
    }
    (new ScheduleRuns())();
    $run = $this->postJson($this->claim, [], $this->localAuth)->assertOk()->json();
    $this->postJson('/api/v1/runs/' . $run['id'] . '/result', [
        'lease' => $run['lease'], 'measurement' => ['duration_ms' => 1] + $metric,
    ], $this->localAuth)->assertNoContent();
    expect(DB::table('results')->value('status'))->toBe($status);
})->with([
    [['expires_at' => 14 * 86400 + 1], 'ok'],
    [['expires_at' => 14 * 86400], 'warning'],
    [['expires_at' => 0], 'failed'],
    [['http_code' => 500], 'failed'],
    [['error' => 'timeout'], 'failed'],
    [['error' => 'worker'], 'missing'],
    [['error' => 'policy'], 'missing'],
]);

it('only accepts HTTPS origins for a remote control server', function () {
    foreach (['http://app', 'file:///test', 'https://user@host', 'https://host/path', 'https://host?x', 'https://host#x', ''] as $server) {
        expect(fn() => new WorkerApi('', $server))->toThrow(InvalidArgumentException::class);
    }
    expect(new WorkerApi('', 'HTTPS://status.example.org:8443'))->toBeInstanceOf(WorkerApi::class);
});

it('replays a lost acknowledgement without making a second request to the target', function () {
    $api = Mockery::mock(WorkerApi::class);
    $api->shouldReceive('post')->withNoArgs()->once()->andReturn([200, [
        'id' => 11, 'lease' => 'lease', 'lease_seconds' => 10, 'type' => 'http',
        'url' => 'http://8.8.8.8', 'timeout_seconds' => 2,
    ]]);
    $deliveries = [];
    $api->shouldReceive('post')->with(11, Mockery::on(function ($payload) use (&$deliveries) {
        $deliveries[] = $payload;

        return true;
    }), Mockery::type('int'))->times(4)->andReturn([0, null], [503, null], [429, null], [204, null]);
    $http = Mockery::mock(CurlTransport::class);
    $http->shouldReceive('check')->once()->andReturn(['http_code' => 200]);
    expect((new WorkerLoop($api, new Probe(transport: $http)))->once())->toBeTrue()
        ->and($deliveries)->toBe(array_fill(0, 4, $deliveries[0]));
});

it('shows scoped readings to viewers and separates missed deadlines from failed checks', function () {
    $user = User::forceCreate(['name' => 'Viewer', 'email' => 'viewer@example.org', 'password' => bin2hex(random_bytes(16))]);
    $this->actingAs($user);
    $project = '/projects/' . $this->project->id;
    $site = $project . '/sites/' . $this->site->id;
    $this->get($site)->assertForbidden();
    $this->project->members()->attach($user, ['role' => 'viewer']);
    $tick = new ScheduleRuns();
    $tick();
    $this->get($site)->assertInertia(fn(Assert $page) => $page->component('Site')
        ->where('canEdit', false)->where('history.0.status', 'pending')->missing('history.0.lease_id'));
    $this->travel(60)->seconds();
    $tick();
    $run = $this->postJson($this->claim, [], $this->localAuth)->json();
    $this->postJson('/api/v1/runs/' . $run['id'] . '/result', [
        'lease' => $run['lease'], 'measurement' => ['duration_ms' => 45, 'http_code' => 500],
    ], $this->localAuth)->assertNoContent();
    $this->get($project)->assertInertia(fn(Assert $page) => $page->where('latest.' . $this->site->id . '.0.http_code', 500));
    $this->get($site)->assertInertia(fn(Assert $page) => $page->has('history', 2)
        ->where('history.0.status', 'failed')->where('history.0.duration_ms', 45)
        ->where('history.1.status', 'missing')->where('history.1.error', 'no_result'));
    $this->monitor->increment('revision');
    $this->get($site)->assertInertia(fn(Assert $page) => $page->has('history', 0));
});
