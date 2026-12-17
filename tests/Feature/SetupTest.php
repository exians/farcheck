<?php

use App\Jobs\RecordHeartbeat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $key = tempnam(sys_get_temp_dir(), 'worker-');
    file_put_contents($key, bin2hex(random_bytes(32)));
    config(['farcheck.worker_key_path' => $key]);
    $secret = bin2hex(random_bytes(10));
    $this->form = [
        'name' => 'Admin', 'email' => 'OWNER@example.org', 'timezone' => 'Europe/Moscow',
        'location' => 'Москва', 'password' => $secret, 'password_confirmation' => $secret,
    ];
});

afterEach(function () {
    unlink(config('farcheck.worker_key_path'));
});

it('waits for Horizon, installs once and signs in after logout', function () {
    $this->get('/setup')->assertInertia(fn(Assert $page) => $page->component('Setup')->where('heartbeat', false));
    $this->post('/setup', $this->form)->assertSessionHasErrors('location');
    $this->assertDatabaseCount('users', 0);
    RecordHeartbeat::dispatchSync(time());
    $this->post('/setup', $this->form)->assertRedirect('/');
    $admin = User::sole();
    expect($admin->email)->toBe('owner@example.org')
        ->and($admin->is_admin)->toBeTrue()
        ->and(Hash::check($this->form['password'], $admin->password))->toBeTrue();
    $this->assertDatabaseHas('workers', ['key_hash' => hash_file('sha256', config('farcheck.worker_key_path'))]);
    $this->assertAuthenticatedAs($admin);
    $this->get('/setup')->assertNotFound();
    $this->post('/setup', $this->form)->assertNotFound();
    $this->get('/horizon')->assertOk();
    $this->post('/logout')->assertRedirect('/login');
    $this->assertGuest();
    $this->get('/readiness')->assertForbidden();
    $this->post('/login', ['email' => $admin->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post('/login', $this->form)->assertRedirect('/');
    $this->assertAuthenticatedAs($admin);
});

it('rejects setup over a non-local host', function () {
    $this->get('http://panel.example.org/setup')->assertNotFound();
});

it('returns to the requested HTTPS page after signing in through the proxy', function () {
    RecordHeartbeat::dispatchSync(time());
    $this->post('/setup', $this->form)->assertRedirect('/');
    $this->post('/logout')->assertRedirect('/login');

    config(['farcheck.proxy' => true]);
    $upstream = 'http://panel.example.org';
    $public = 'https://panel.example.org';
    $target = '/projects?source=sign-in';

    $this->get($upstream . $target)
        ->assertSessionHas('url.intended', $public . $target)
        ->assertRedirect($public . '/login');
    $this->get($upstream . '/login')->assertInertia(fn(Assert $page) => $page->component('Login'));
    $this->post($upstream . '/login', $this->form, ['X-Inertia' => 'true'])->assertRedirect($public . $target);
    $this->get($upstream . $target)->assertInertia(fn(Assert $page) => $page->component('Projects'));
});

it('rolls back the administrator if the local point cannot be created', function () {
    RecordHeartbeat::dispatchSync(time());
    DB::table('workers')->insert(['name' => 'occupied', 'is_local' => true, 'key_hash' => 'test']);
    $this->post('/setup', $this->form)->assertServerError();
    $this->assertDatabaseCount('users', 0);
    expect(DB::table('installations')->value('installed_at'))->toBeNull();
});

it('restricts administration and protects the last administrator', function () {
    RecordHeartbeat::dispatchSync(time());
    $this->post('/setup', $this->form)->assertRedirect('/');
    $admin = User::sole();
    $this->patch("/users/$admin->id", ['is_admin' => false])->assertSessionHasErrors('user');
    $this->delete("/users/$admin->id")->assertSessionHasErrors('user');
    $this->post('/users', ['email' => 'user@example.org', 'name' => 'User', 'password' => bin2hex(random_bytes(10)), 'is_admin' => false])->assertRedirect();
    $member = User::where('is_admin', false)->sole();
    $params = ['location' => 'London', 'timezone' => 'Europe/London', 'external_url' => 'http://panel.example.org'];
    $this->put('/settings', $params)->assertSessionHasErrors('external_url');
    $params['external_url'] = 'https://panel.example.org';
    $this->put('/settings', $params)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('installations', ['external_url' => $params['external_url']]);
    $this->actingAs($member);
    foreach (['/settings', '/users', '/horizon', '/readiness'] as $uri) {
        $this->get($uri)->assertForbidden();
    }
    $this->patch("/users/$member->id", ['is_admin' => true])->assertForbidden();
    $this->post('/users')->assertForbidden();
    $this->delete("/users/$admin->id")->assertForbidden();
});
