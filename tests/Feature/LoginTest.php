<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'kasse@example.com']);
});

function tryLogin(string $password)
{
    return test()->from('/login')->post('/login', [
        'email' => 'kasse@example.com',
        'password' => $password,
    ]);
}

test('login with correct password works', function () {
    tryLogin('password')->assertRedirect('/');
    $this->assertAuthenticatedAs($this->user);
});

test('login with wrong password fails', function () {
    tryLogin('falsch')->assertRedirect('/login')->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('login without credentials fails', function () {
    $this->post('/login')->assertSessionHasErrors(['email', 'password']);
    $this->assertGuest();
});

test('login is locked after five failed attempts and opens again', function () {
    foreach (range(1, 5) as $i) {
        tryLogin('falsch');
    }

    tryLogin('password')->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Zu viele Anmeldeversuche');
    $this->assertGuest();

    $this->travel(61)->seconds();

    tryLogin('password')->assertRedirect('/');
    $this->assertAuthenticatedAs($this->user);
});

test('successful login resets the counter', function () {
    foreach (range(1, 4) as $i) {
        tryLogin('falsch');
    }
    tryLogin('password');
    $this->post('/logout');

    tryLogin('falsch');
    tryLogin('password')->assertRedirect('/');
    $this->assertAuthenticatedAs($this->user);
});
