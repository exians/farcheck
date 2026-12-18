<?php

use App\Models\Monitor;
use App\Models\Project;
use App\Models\Site;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.org', 'password' => bin2hex(random_bytes(16)), 'is_admin' => true]);
    $this->member = User::forceCreate(['name' => 'Member', 'email' => 'member@example.org', 'password' => bin2hex(random_bytes(16))]);
    $this->local = Worker::forceCreate(['name' => 'Local', 'is_local' => true, 'key_hash' => hash('sha256', random_bytes(32))]);
    $this->other = Worker::forceCreate(['name' => 'Remote', 'key_hash' => hash('sha256', random_bytes(32))]);
    $this->actingAs($this->owner);
    $this->projectData = [
        'name' => 'Shop', 'workers' => [$this->local->id],
        'members' => [['id' => $this->member->id, 'role' => 'editor']],
    ];
    $this->post('/projects', $this->projectData)->assertSessionHasNoErrors();
    $this->project = Project::sole();
    $this->path = '/projects/' . $this->project->id;
    $this->siteData = [
        'name' => 'Shop', 'url' => 'https://shop.example.org/health', 'workers' => [$this->local->id],
        'http_interval' => 60, 'tls_interval' => 3600, 'http_timeout' => 10, 'tls_timeout' => 10, 'paused' => false,
    ];
});

it('shows only assigned projects, isolates roles and rejects mismatched site identifiers', function () {
    $this->get('/projects/create')->assertOk();
    $this->get($this->path . '/edit')->assertOk();
    $this->post('/projects', ['name' => 'Private', 'members' => []] + $this->projectData);
    $private = '/projects/' . Project::where('name', 'Private')->sole()->id;
    $this->post($private . '/sites', $this->siteData)->assertRedirect($private);
    $site = Site::sole();
    $this->post('/projects', ['name' => 'View', 'members' => [['id' => $this->member->id, 'role' => 'viewer']]] + $this->projectData);
    $viewer = '/projects/' . Project::where('name', 'View')->sole()->id;
    $this->flushSession()->actingAs($this->member);
    $this->get('/projects')->assertInertia(fn(Assert $page) => $page->component('Projects')->has('projects', 2));
    $this->get('/')->assertInertia(fn(Assert $page) => $page->component('Dashboard')->has('projects', 2)
        ->has('overview.sites', 0)->has('overview.workers', 0)->where('overview.counts.all', 0));
    $this->get('/?project=' . $site->project_id)->assertRedirect('/');
    $this->get($private)->assertForbidden();
    $this->get($viewer)->assertInertia(fn(Assert $page) => $page->where('canEdit', false));
    $this->get($private . '/sites/' . $site->id . '/edit')->assertForbidden();
    $this->put($private . '/sites/' . $site->id, $this->siteData)->assertForbidden();
    $this->get($viewer . '/sites/create')->assertForbidden();
    $this->post($viewer . '/sites', $this->siteData)->assertForbidden();
    $this->get($this->path . '/edit')->assertForbidden();
    $this->put($this->path, $this->projectData)->assertForbidden();
    $this->delete($this->path)->assertForbidden();
    $wrong = $this->path . '/sites/' . $site->id;
    $this->get($wrong)->assertNotFound();
    $this->put($wrong, $this->siteData)->assertNotFound();
    $this->delete($wrong)->assertNotFound();
    $this->get($wrong . '/edit')->assertNotFound();
    $this->assertDatabaseCount('sites', 1);
});

it('saves HTTPS rules, preserves explicit opt-out, handles pause and protocol changes', function () {
    $this->flushSession()->actingAs($this->member);
    $this->get($this->path . '/sites/create')->assertOk();
    $data = $this->siteData;
    $this->post($this->path . '/sites', $data)->assertRedirect($this->path);
    $site = Site::sole();
    $url = $this->path . '/sites/' . $site->id;
    $this->get($url . '/edit')->assertOk();
    $this->get($this->path)->assertInertia(fn(Assert $page) => $page
        ->where('canEdit', true)->has('sites.0.monitors', 2)->missing('sites.0.workers.0.key_hash'));
    $this->assertDatabaseHas('monitors', ['type' => 'tls', 'enabled' => true, 'revision' => 1]);
    $this->put($url, ['tls_enabled' => false] + $data)->assertSessionHasNoErrors();
    $this->get('/')->assertInertia(fn(Assert $page) => $page
        ->where('overview.sites.0.http', 'unknown')->where('overview.sites.0.tls', 'disabled')
        ->missing('overview.sites.0.url')->missing('overview.workers.0.key_hash'));
    $this->put($url, ['name' => 'Renamed'] + $data)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('monitors', ['type' => 'tls', 'enabled' => false, 'revision' => 2]);
    $this->assertDatabaseHas('monitors', ['type' => 'http', 'enabled' => true, 'revision' => 1]);
    $this->put($url, ['paused' => true] + $data);
    $this->get('/')->assertInertia(fn(Assert $page) => $page
        ->where('overview.sites.0.http', 'paused')->where('overview.counts.failed', 0));
    expect($site->refresh()->paused)->toBeTrue();
    $this->assertDatabaseHas('monitors', ['type' => 'http', 'revision' => 2]);
    $this->put($url, ['url' => 'http://shop.example.org/'] + $data)->assertSessionHasNoErrors();
    expect(Monitor::sole()->type)->toBe('http');
    $this->put($url, $data)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('monitors', ['type' => 'tls', 'enabled' => true]);
    $this->delete($url)->assertRedirect($this->path);
    $this->assertDatabaseCount('monitors', 0);
    $this->assertDatabaseCount('site_worker', 0);
});

it('validates public URLs and timeouts before saving', function () {
    $this->flushSession()->actingAs($this->member);
    foreach (['ftp://example.org', 'https://user@example.org', 'http://127.0.0.1', 'https://10.0.0.1/', 'http://[::1]', 'http://localhost', 'http://site.local', 'http://2130706433'] as $url) {
        $this->post($this->path . '/sites', ['url' => $url] + $this->siteData)->assertSessionHasErrors('url');
    }
    $this->post($this->path . '/sites', ['http_timeout' => 60] + $this->siteData)->assertSessionHasErrors('http_timeout');
    $this->assertDatabaseCount('sites', 0);
});

it('keeps assignments inside the project and applies membership revocation immediately', function () {
    $this->flushSession()->actingAs($this->member);
    $this->post($this->path . '/sites', ['workers' => [$this->other->id]] + $this->siteData)->assertSessionHasErrors('workers');
    $this->assertDatabaseCount('sites', 0);
    $this->post($this->path . '/sites', $this->siteData)->assertRedirect($this->path);
    $site = Site::sole();
    $this->flushSession()->actingAs($this->owner);
    $this->put($this->path, ['workers' => [$this->other->id]] + $this->projectData)->assertSessionHasErrors('workers');
    $this->assertDatabaseHas('project_worker', ['worker_id' => $this->local->id]);
    $this->put($this->path, ['members' => []] + $this->projectData)->assertSessionHasNoErrors();
    $this->flushSession()->actingAs($this->member);
    $this->get($this->path)->assertForbidden();
    $this->delete($this->path . '/sites/' . $site->id)->assertForbidden();
    $this->flushSession()->actingAs($this->owner)->delete($this->path)->assertRedirect('/');
    $this->assertDatabaseCount('sites', 0);
    $this->assertDatabaseCount('monitors', 0);
});
