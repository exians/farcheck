<?php

use App\Models\Project;
use App\Models\Site;
use App\Models\Worker;
use App\Monitoring\RunExchange;
use App\Monitoring\ScheduleRuns;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;

uses(DatabaseMigrations::class);

it('skips a schedule or lease locked by another PostgreSQL connection', function () {
    $project = Project::forceCreate(['name' => 'Shop']);
    $site = Site::forceCreate(['name' => 'Store', 'url' => 'https://shop.example.org', 'project_id' => $project->id]);
    $worker = Worker::forceCreate(['name' => 'Local', 'key_hash' => hash('sha256', random_bytes(32))]);
    $site->workers()->attach($worker);
    $site->monitors()->create(['type' => 'http', 'interval_seconds' => 60, 'timeout_seconds' => 10, 'enabled' => true]);

    config(['database.connections.peer' => config('database.connections.pgsql')]);
    $peer = DB::connection('peer');
    $tick = new ScheduleRuns();
    $exchange = new RunExchange();

    try {
        $peer->beginTransaction();
        $peer->table('monitors')->lockForUpdate()->first();
        $tick();
        $this->assertDatabaseCount('runs', 0);
        $peer->rollBack();

        $tick();
        $this->assertDatabaseCount('runs', 1);
        $peer->beginTransaction();
        $peer->table('runs')->lockForUpdate()->first();
        expect($exchange->claim($worker->key_hash))->toBeNull();
        $peer->rollBack();
        expect($exchange->claim($worker->key_hash))->not->toBeNull();
    } finally {
        if ($peer->transactionLevel()) {
            $peer->rollBack();
        }
        DB::purge('peer');
    }
});
