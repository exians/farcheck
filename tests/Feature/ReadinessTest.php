<?php

use App\Jobs\RecordHeartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('requires a recent heartbeat before reporting readiness', function () {
    $this->get('/readiness')->assertOk()->assertInertia(fn(Assert $page) => $page
        ->component('Readiness')
        ->where('database', true)
        ->where('heartbeat', false));

    RecordHeartbeat::dispatchSync(time());

    $this->get('/readiness')->assertInertia(fn(Assert $page) => $page->where('heartbeat', true));
});

it('does not accept expired heartbeats', function () {
    RecordHeartbeat::dispatchSync(time() - RecordHeartbeat::TTL);

    expect(Cache::has(RecordHeartbeat::KEY))->toBeFalse();
});

it('schedules a heartbeat on the queue', function () {
    Queue::fake();

    foreach (Schedule::dueEvents(app()) as $event) {
        $event->run(app());
    }

    Queue::assertPushed(RecordHeartbeat::class);
});

it('does not expose registration or Horizon', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register')->assertNotFound();
    $this->get('/horizon')->assertForbidden();
});
