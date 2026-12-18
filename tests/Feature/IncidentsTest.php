<?php

use App\Jobs\CompleteCycles;
use App\Models\Project;
use App\Models\Site;
use App\Models\User;
use App\Models\Worker;
use App\Monitoring\FinishCycles;
use App\Monitoring\PruneRuns;
use App\Monitoring\RunExchange;
use App\Monitoring\ScheduleRuns;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->freezeSecond();
    $this->project = Project::forceCreate(['name' => 'Shop']);
    $this->site = Site::forceCreate(['name' => 'Shop', 'url' => 'https://shop.example.org', 'project_id' => $this->project->id]);
    $this->monitor = $this->site->monitors()->create(['type' => 'http', 'interval_seconds' => 60, 'timeout_seconds' => 10, 'enabled' => true]);
    $this->points = collect(['Moscow', 'Almaty', 'Amsterdam'])->map(fn($name) => Worker::forceCreate([
        'name' => $name, 'key_hash' => hash('sha256', random_bytes(32)),
    ]));
    $this->ids = $this->points->pluck('id')->all();
    $this->project->workers()->attach($this->ids);
    $this->site->workers()->attach($this->ids);
    $this->exchange = new RunExchange();
    $this->cycles = new FinishCycles();
    $this->owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.org', 'password' => bin2hex(random_bytes(16)), 'is_admin' => true]);
    $this->path = '/projects/' . $this->project->id;
    $this->url = $this->path . '/sites/' . $this->site->id;
    $this->data = [
        'url' => $this->site->url, 'name' => 'Shop', 'workers' => $this->ids, 'paused' => false,
        'http_interval' => 60, 'http_timeout' => 10, 'tls_interval' => 3600, 'tls_timeout' => 10,
        'tls_enabled' => false,
    ];
    $this->cycle = function (array $answers) {
        if ($next = $this->monitor->refresh()->next_run_at) {
            $this->travelTo($next);
        }
        (new ScheduleRuns())();
        foreach ($answers as $index => $code) {
            $key = $this->points[$index]->key_hash;
            $claim = $this->exchange->claim($key);
            $metric = is_int($code) ? ['http_code' => $code] : ['error' => $code];
            $this->exchange->receive($key, $claim['id'], $claim['lease'], ['duration_ms' => 23] + $metric);
        }
    };
});

it('summarizes the completed snapshot in precedence order', function (array $statuses, string $expected) {
    expect(FinishCycles::summarize($statuses))->toBe($expected);
})->with([
    [[], 'unknown'],
    [['failed', 'failed'], 'down'],
    [['ok', 'failed'], 'partial'],
    [['ok', null], 'insufficient'],
    [['failed', null, 'warning'], 'partial'],
    [['missing', 'ok', 'failed'], 'partial'],
    [['failed', null], 'insufficient'],
    [['warning', 'missing'], 'insufficient'],
    [[null, null], 'insufficient'],
    [['ok', 'warning'], 'warning'],
    [['ok', 'ok'], 'up'],
]);

it('shows limited access after one timeout and keeps monitoring a renamed point', function () {
    $cycle = $this->cycle;
    $cycle([200, 'timeout', 200]);
    $this->actingAs($this->owner)->get('/')->assertInertia(fn(Assert $page) => $page
        ->where('overview.sites.0.http', 'partial')->where('overview.counts.incidents', 0));
    $this->patch('/workers/' . $this->ids[1], ['name' => 'West'])->assertRedirect('/workers');
    $cycle([200, 'timeout', 200]);
    $this->patch('/workers/' . $this->ids[1], ['name' => 'North'])->assertRedirect('/workers');
    $this->get($this->url)->assertInertia(fn(Assert $page) => $page
        ->where('summaries.' . $this->monitor->id . '.incident.affected.0.name', 'North'));
    $this->get($this->path . '/incidents')->assertInertia(fn(Assert $page) => $page
        ->where('incidents.data.0.transitions.0.affected.0.name', 'West'));
    $this->assertDatabaseCount('incidents', 1);
});

it('scopes dashboard readings, workers, incidents and response times to visible projects', function () {
    $cycle = $this->cycle;
    $cycle([200, 500, 'timeout']);
    $cycle([200, 500, 'timeout']);
    DB::table('results')->where('http_code', 500)->update(['duration_ms' => 77]);
    $empty = Project::forceCreate(['name' => 'Empty']);
    $this->actingAs($this->owner)->get('/')->assertInertia(fn(Assert $page) => $page
        ->has('projects', 2)->has('overview.workers', 3)->where('overview.workers.0.status', 'online')
        ->where('overview.counts', ['all' => 1, 'up' => 0, 'failed' => 1, 'incidents' => 1])
        ->where('overview.sites.0.http', 'partial')->where('overview.sites.0.incidents', ['http'])
        ->has('overview.response', 60)->where('overview.response.57', null)
        ->where('overview.response.58', 50)->where('overview.response.59', 50));
    $this->get('/?project=' . $empty->id)->assertInertia(fn(Assert $page) => $page
        ->has('overview.sites', 0)->has('overview.workers', 0)->where('overview.counts.incidents', 0)
        ->where('overview.response', array_fill(0, 60, null)));
    $this->travel(90)->seconds();
    $this->get('/?hours=6')->assertInertia(fn(Assert $page) => $page
        ->where('overview.sites.0.http', 'unknown')->where('overview.workers.0.status', 'offline')
        ->where('overview.counts.failed', 0)->where('overview.counts.incidents', 1)
        ->where('overview.hours', 6)->where('overview.response.58', null)->where('overview.response.59', 50));
    $this->owner->is_admin = false;
    $this->owner->save();
    $this->project->members()->attach($this->owner, ['role' => 'viewer']);
    $this->get('/')->assertInertia(fn(Assert $page) => $page->has('projects', 1)->has('overview.sites', 1));
    $this->project->members()->detach();
    $this->get('/')->assertInertia(fn(Assert $page) => $page->has('projects', 0)->has('overview.sites', 0)
        ->has('overview.workers', 0)->where('overview.response', array_fill(0, 60, null)));
});

it('tracks one incident through partial, full, missed and recovered cycles', function () {
    $cycle = $this->cycle;
    $start = now();
    $cycle([200, 200, 'timeout']);
    expect($this->monitor->refresh()->summary)->toBe('partial');
    $this->assertDatabaseCount('incidents', 0);
    $cycle([2 => 'timeout', 0 => 200, 1 => 200]);
    $id = DB::table('incidents')->sole()->id;
    $this->assertDatabaseHas('incidents', ['scope' => 'partial', 'started_at' => $start, 'confirmed_at' => now()]);
    $cycle([500, 500, 500]);
    $cycle([500, 500, 500]);
    $this->assertDatabaseHas('incidents', ['id' => $id, 'scope' => 'full']);
    $cycle([0 => 200, 2 => 500]);
    expect($this->monitor->refresh()->summary)->toBe('down');
    $this->travel(30)->seconds();
    $this->cycles->recover();
    expect($this->monitor->refresh()->summary)->toBe('partial')
        ->and($this->monitor->failures[$this->ids[1]]['missing'])->toBeTrue();
    $this->assertDatabaseHas('incidents', ['id' => $id, 'scope' => 'partial', 'ended_at' => null]);
    $cycle([200, 200, 200]);
    $this->cycles->finish($this->monitor->id);
    $this->assertDatabaseCount('incidents', 1);
    $this->assertDatabaseHas('incidents', ['ended_at' => now(), 'end_reason' => 'recovered']);
    $this->actingAs($this->owner)->get('/?hours=24')->assertInertia(fn(Assert $page) => $page
        ->where('overview.hours', 24)->where('overview.counts.up', 1)->where('overview.counts.incidents', 0));
    expect(DB::table('incident_transitions')->orderBy('id')->pluck('scope')->all())->toBe(['partial', 'full', 'partial', 'closed']);
});

it('breaks unconfirmed streaks on success, gaps, policy errors and scheduler downtime', function () {
    $cycle = $this->cycle;
    $cycle([200, 200, 500]);
    $cycle([500, 200, 200]);
    $cycle([200, 500, 200]);
    $cycle([200, 'policy', 200]);
    $cycle([200, 500, 200]);
    $cycle([]);
    $this->travel(30)->seconds();
    $this->cycles->recover();
    expect($this->monitor->refresh()->summary)->toBe('insufficient');
    $cycle([200, 500, 200]);
    $this->travel(3)->minutes();
    (new ScheduleRuns())();
    $key = $this->points[1]->key_hash;
    $run = $this->exchange->claim($key);
    $this->exchange->receive($key, $run['id'], $run['lease'], ['duration_ms' => 5, 'http_code' => 500]);
    $this->travel(30)->seconds();
    $this->cycles->recover();
    $this->assertDatabaseCount('incidents', 0);
});

it('recovers lost jobs in planned order once and keeps open incidents after pruning', function () {
    Queue::fake();
    $cycle = $this->cycle;
    $cycle([500, 200, 200]);
    $cycle([500, 200, 200]);
    Queue::assertPushed(CompleteCycles::class, 6);
    $this->assertDatabaseCount('incidents', 0);
    $this->cycles->recover();
    $this->cycles->finish($this->monitor->id);
    $this->travel(31)->days();
    (new PruneRuns())();
    $this->assertDatabaseCount('runs', 0);
    $this->assertDatabaseCount('results', 0);
    $this->assertDatabaseCount('incident_transitions', 1);
    $this->assertDatabaseHas('incidents', ['ended_at' => null]);
    $copy = (array) DB::table('incidents')->sole();
    unset($copy['id']);
    expect(fn() => DB::table('incidents')->insert($copy))->toThrow(UniqueConstraintViolationException::class);
});

it('treats TLS warnings as recovery for a single point', function () {
    $this->monitor->update(['type' => 'tls']);
    $this->site->workers()->sync([$this->ids[0]]);
    $cycle = $this->cycle;
    $cycle(['expired']);
    $cycle(['hostname']);
    $this->assertDatabaseHas('incidents', ['scope' => 'full', 'type' => 'tls']);
    $this->actingAs($this->owner)->get('/')->assertInertia(fn(Assert $page) => $page
        ->where('overview.sites.0.tls', 'down')->where('overview.sites.0.incidents', ['tls'])
        ->where('overview.counts.failed', 0)->where('overview.counts.incidents', 1));
    $this->travel(60)->seconds();
    (new ScheduleRuns())();
    $key = $this->points[0]->key_hash;
    $run = $this->exchange->claim($key);
    $this->exchange->receive($key, $run['id'], $run['lease'], ['duration_ms' => 9, 'expires_at' => now()->addDay()->timestamp]);
    expect($this->monitor->refresh()->summary)->toBe('warning');
    $this->get('/')->assertInertia(fn(Assert $page) => $page
        ->where('overview.sites.0.tls', 'warning')->where('overview.counts.incidents', 0)
        ->where('overview.response', array_fill(0, 60, null)));
    $this->assertDatabaseHas('incidents', ['end_reason' => 'recovered']);
});

it('uses the last affected success for recovery even if another response arrives later', function () {
    $cycle = $this->cycle;
    $cycle([500, 200, 200]);
    $cycle([500, 200, 200]);
    $cycle([200, 200]);
    $restored = now();
    $this->travel(9)->seconds();
    $key = $this->points[2]->key_hash;
    $claim = $this->exchange->claim($key);
    $this->exchange->receive($key, $claim['id'], $claim['lease'], ['http_code' => 200, 'duration_ms' => 40]);
    $this->assertDatabaseHas('incidents', ['ended_at' => $restored, 'end_reason' => 'recovered']);
    $this->actingAs($this->owner)->get($this->path . '/incidents')->assertInertia(fn(Assert $page) => $page
        ->where('incidents.data.0.duration', 120)->has('incidents.data.0.transitions', 2));
});

it('keeps TLS observation for the same endpoint until disabled or replaced', function (array $change, string $reason) {
    $this->monitor->update(['type' => 'tls']);
    $cycle = $this->cycle;
    $cycle(['expired', 'expired', 'expired']);
    $cycle(['expired', 'expired', 'expired']);
    $data = ['url' => 'https://shop.example.org:443/cart', 'tls_enabled' => true] + $this->data;
    $this->actingAs($this->owner)->put($this->url, $data)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('incidents', ['type' => 'tls', 'scope' => 'full', 'ended_at' => null]);
    $this->put($this->url, $change + $data)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('incidents', ['type' => 'tls', 'end_reason' => $reason]);
    $this->assertDatabaseCount('incident_transitions', 2);
})->with([
    [['tls_enabled' => false], 'disabled'],
    [['url' => 'https://shop.example.org:8443/cart'], 'target_changed'],
    [['url' => 'http://shop.example.org/cart'], 'target_changed'],
]);

it('keeps the previous summary during progress, then expires it without closing the incident', function () {
    $cycle = $this->cycle;
    $cycle([200, 500, 200]);
    $cycle([200, 500, 200]);
    $cycle([200]);
    $key = 'summaries.' . $this->monitor->id;
    $this->actingAs($this->owner)->get($this->url)->assertInertia(fn(Assert $page) => $page
        ->where("$key.status", 'partial')->where("$key.received", 1)->where("$key.total", 3));
    $this->travel(30)->seconds();
    $this->get($this->path)->assertInertia(fn(Assert $page) => $page
        ->where("$key.status", 'unknown')->where("$key.incident.affected.0.missing", true));
    $this->travel(60)->seconds();
    $this->get($this->url)->assertInertia(fn(Assert $page) => $page
        ->missing('site.workers.0.key_hash')->missing('site.workers.0.pairing_hash')
        ->where('site.workers', fn($workers) => $workers->contains('status', 'offline')));
    $journal = $this->path . '/incidents';
    $this->get($journal)->assertInertia(fn(Assert $page) => $page->component('Incidents')
        ->where('incidents.data.0.transitions.0.affected.0.name', 'Almaty'));
    $this->owner->is_admin = false;
    $this->owner->save();
    $this->get($journal)->assertForbidden();
    $this->project->members()->attach($this->owner, ['role' => 'viewer']);
    $this->get($journal)->assertOk();
    $other = Project::forceCreate(['name' => 'Another']);
    $this->project->members()->detach();
    $other->members()->attach($this->owner, ['role' => 'viewer']);
    $this->get('/projects/' . $other->id . '/incidents')->assertInertia(fn(Assert $page) => $page->has('incidents.data', 0));
});

it('preserves remaining streaks, history and scope when site and project assignments change', function () {
    $cycle = $this->cycle;
    $cycle([500, 500, 200]);
    $this->actingAs($this->owner)->put($this->url, ['workers' => array_slice($this->ids, 0, 2)] + $this->data)->assertSessionHasNoErrors();
    $cycle([500, 500]);
    $this->assertDatabaseHas('incidents', ['scope' => 'full', 'ended_at' => null]);
    $this->put($this->url, ['workers' => [$this->ids[0]]] + $this->data)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('incident_transitions', ['reason' => 'unassigned', 'scope' => 'full']);
    $this->get($this->url)->assertInertia(fn(Assert $page) => $page->has('history', 2));
    $this->put($this->path, ['workers' => [$this->ids[1]], 'unassign' => true, 'members' => [], 'name' => 'Shop'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('incidents', ['end_reason' => 'unassigned']);
    $this->get($this->path)->assertInertia(fn(Assert $page) => $page
        ->where('summaries.' . $this->monitor->id . '.assigned', false));
    (new ScheduleRuns())();
    $this->assertDatabaseMissing('runs', ['pending' => true]);
});

it('ends observation explicitly and rejects an old lease', function (string $reason, array $edit) {
    $cycle = $this->cycle;
    $cycle([500, 200, 200]);
    $cycle([500, 200, 200]);
    $cycle([]);
    $key = $this->points[0]->key_hash;
    $claim = $this->exchange->claim($key);
    $this->actingAs($this->owner);
    if ($reason === 'site_deleted') {
        $this->delete($this->url)->assertRedirect();
    } else {
        $this->put($this->url, $edit + $this->data)->assertSessionHasNoErrors();
    }
    $this->assertDatabaseHas('incidents', ['end_reason' => $reason]);
    $this->assertDatabaseHas('incident_transitions', ['scope' => 'closed', 'reason' => $reason]);
    expect(fn() => $this->exchange->receive($key, $claim['id'], $claim['lease'], ['http_code' => 200, 'duration_ms' => 1]))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    if ($reason === 'paused') {
        $this->get($this->path)->assertInertia(fn(Assert $page) => $page->where('summaries.' . $this->monitor->id . '.status', 'paused'));
    }
})->with([
    ['paused', ['paused' => true]],
    ['target_changed', ['url' => 'http://new.example.org']],
    ['site_deleted', []],
]);
