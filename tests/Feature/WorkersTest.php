<?php

use App\Models\Project;
use App\Models\Site;
use App\Models\User;
use App\Models\Worker;
use App\Monitoring\ScheduleRuns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->freezeSecond();
    $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@example.org', 'password' => bin2hex(random_bytes(16)), 'is_admin' => true]);
    $this->actingAs($this->admin);
    $this->localKey = bin2hex(random_bytes(32));
    $this->local = Worker::forceCreate(['name' => 'Local', 'is_local' => true, 'key_hash' => hash('sha256', $this->localKey)]);
    DB::table('installations')->update(['external_url' => 'https://status.example.org']);
    $this->pair = '/api/v1/pair';
    $this->claim = '/api/v1/runs/claim';
});

it('restricts management to administrators and protects the local key', function () {
    $path = '/workers/' . $this->local->id;
    $this->postJson("$path/code")->assertNotFound();
    $this->delete("$path/access")->assertNotFound();
    DB::table('installations')->update(['external_url' => null]);
    $this->postJson('/workers', ['name' => 'Remote'])->assertJsonValidationErrors('worker');
    $this->flushSession()->actingAs(User::forceCreate(['name' => 'Viewer', 'email' => 'viewer@example.org', 'password' => bin2hex(random_bytes(16))]));
    $this->patch($path, ['name' => 'Other'])->assertForbidden();
    $this->get('/workers')->assertForbidden();
    $this->postJson('/workers')->assertForbidden();
    $this->postJson("$path/code")->assertForbidden();
    $this->delete("$path/access")->assertForbidden();
    $this->assertDatabaseCount('workers', 1);
});

it('renames local and remote points without changing credentials or access', function () {
    $path = '/workers/' . $this->local->id;
    $this->patch($path, ['name' => '  '])->assertSessionHasErrors('name');
    $this->patch($path, ['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');
    $this->patch($path, ['name' => ' East ', 'is_local' => false, 'key_hash' => null])->assertRedirect('/workers');
    $this->assertDatabaseHas('workers', ['name' => 'East', 'is_local' => true, 'key_hash' => hash('sha256', $this->localKey)]);
    $issued = $this->postJson('/workers', ['name' => 'Remote'])->json();
    $this->patch('/workers/' . $issued['id'], ['name' => 'West'])->assertRedirect('/workers');
    $this->get('/workers')->assertInertia(fn(Assert $page) => $page->where('workers.1.name', 'West'));
    config(['farcheck.proxy' => true]);
    $this->postJson($this->pair, ['code' => $issued['code']])->assertOk();
});

it('expires, rotates and consumes codes once and separates heartbeat from measurements', function () {
    $issued = $this->postJson('/workers', ['name' => 'Remote'])->assertOk()->json();
    $path = '/workers/' . $issued['id'];
    $this->assertDatabaseHas('workers', ['pairing_hash' => hash('sha256', $issued['code']), 'key_hash' => null]);
    $this->postJson($this->pair, ['code' => $issued['code']])->assertNotFound();
    $this->travel(10)->minutes();
    config(['farcheck.proxy' => true]);
    $this->postJson($this->pair, ['code' => $issued['code']])->assertUnauthorized();
    $this->get('/workers')->assertInertia(fn(Assert $page) => $page->where('workers.1.status', 'expired'));
    $old = $this->postJson("$path/code")->json('code');
    $code = $this->postJson("$path/code")->json('code');
    $this->postJson($this->pair, ['code' => $old])->assertUnauthorized();
    $key = $this->postJson($this->pair, compact('code'))->assertOk()->json('key');
    $this->postJson($this->pair, compact('code'))->assertUnauthorized();
    $this->postJson("$path/code")->assertJsonValidationErrors('worker');
    $this->assertDatabaseHas('workers', ['key_hash' => hash('sha256', $key), 'pairing_hash' => null]);
    $this->postJson($this->claim, [], ['Authorization' => 'Bearer ' . $this->localKey])->assertUnauthorized();
    $auth = ['Authorization' => "Bearer $key", 'X-Worker-Version' => '1.0'];
    $this->postJson($this->claim, [], $auth)->assertNoContent();
    $this->get('/workers')->assertInertia(fn(Assert $page) => $page->where('workers.1.status', 'online')
        ->where('workers.1.version', '1.0')->missing('workers.1.pairing_hash')->missing('workers.1.key_hash'));
    $this->travel(90)->seconds();
    $this->get('/workers')->assertInertia(fn(Assert $page) => $page->where('workers.1.status', 'offline'));
    $this->assertDatabaseCount('results', 0);
    $this->delete("$path/access")->assertRedirect('/workers');
    $this->postJson($this->claim, [], $auth)->assertUnauthorized();
    $new = $this->postJson("$path/code")->json('code');
    $this->delete("$path/access");
    $this->postJson($this->pair, ['code' => $new])->assertUnauthorized();
});

it('allows one lease per worker and rejects revoked keys and outstanding leases after re-pairing', function () {
    config(['farcheck.proxy' => true]);
    $issued = $this->postJson('/workers', ['name' => 'Remote'])->json();
    $id = $issued['id'];
    $auth = fn($code) => ['Authorization' => 'Bearer ' . $this->postJson($this->pair, ['code' => $code])->assertOk()->json('key')];
    $first = $auth($issued['code']);
    $project = Project::forceCreate(['name' => 'Shop']);
    $site = Site::forceCreate(['name' => 'Store', 'url' => 'https://shop.example.org', 'project_id' => $project->id]);
    $site->workers()->attach($id);
    foreach (['http', 'tls'] as $type) {
        $site->monitors()->create(['type' => $type, 'interval_seconds' => 60, 'timeout_seconds' => 10, 'enabled' => true]);
    }
    (new ScheduleRuns())();
    $run = $this->postJson($this->claim, [], $first)->assertOk()->json();
    $this->postJson($this->claim, [], $first)->assertNoContent();
    $this->delete("/workers/$id/access")->assertRedirect();
    $second = $auth($this->postJson("/workers/$id/code")->json('code'));
    $url = '/api/v1/runs/' . $run['id'] . '/result';
    $payload = ['lease' => $run['lease'], 'measurement' => ['duration_ms' => 12, 'http_code' => 200]];
    $this->postJson($url, $payload, $first)->assertUnauthorized();
    $this->postJson($url, $payload, $second)->assertConflict();
    $retry = $this->postJson($this->claim, [], $second)->assertJson(['id' => $run['id']])->json();
    $this->postJson($url, ['lease' => $retry['lease']] + $payload, $second)->assertNoContent();
    $this->postJson($this->claim, [], $second)->assertJson(['type' => 'tls']);
    $this->assertDatabaseCount('results', 1);
});

it('keeps failed authentication and per-point request budgets separate', function () {
    RateLimiter::increment('worker-denied:127.0.0.1', 60, 60);
    $this->postJson($this->claim)->assertTooManyRequests();
    $auth = ['Authorization' => 'Bearer ' . $this->localKey];
    RateLimiter::increment('worker:' . $this->local->id, 60, 239);
    $this->postJson($this->claim, [], $auth)->assertNoContent();
    $this->postJson($this->claim, [], $auth)->assertTooManyRequests();
    $this->travel(61)->seconds();
    $this->postJson($this->claim, [], $auth)->assertNoContent();
});

it('bounds pairing attempts and packet size', function () {
    config(['farcheck.proxy' => true]);
    foreach ([$this->pair, $this->claim, '/api/v1/runs/1/result'] as $uri) {
        $this->postJson($uri, ['x' => str_repeat('a', 4096)])->assertStatus(413);
    }
    for ($i = 0; $i < 10; ++$i) {
        $this->postJson($this->pair, ['code' => bin2hex(random_bytes(16))])->assertUnauthorized();
    }
    $this->postJson($this->pair)->assertTooManyRequests();
});
