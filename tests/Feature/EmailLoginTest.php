<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_wrong_and_passwordless_are_invalid_credentials(): void
    {
        User::factory()->create(['email' => 'a@example.com']); // password set by factory, but test wrong password
        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'salah-total'], self::SPA)
            ->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');

        $this->postJson('/api/v1/auth/login', ['email' => 'tidakada@example.com', 'password' => 'apa-saja'], self::SPA)
            ->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');

        $passwordless = User::factory()->create(['email' => 'google@example.com', 'password' => null]);
        $this->postJson('/api/v1/auth/login', ['email' => 'google@example.com', 'password' => 'apa-saja'], self::SPA)
            ->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
        $this->assertGuest('web');
    }

    public function test_unverified_returns_403_without_session(): void
    {
        User::factory()->unverified()->create(['email' => 'u@example.com', 'password' => 'rahasia-sekali-2026']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'u@example.com',
            'password' => 'rahasia-sekali-2026',
        ], self::SPA)->assertStatus(403)->assertJsonPath('error.code', 'EMAIL_NOT_VERIFIED');

        $this->assertGuest('web');
    }

    public function test_verified_login_succeeds_case_insensitive_and_regenerates_session(): void
    {
        User::factory()->create(['email' => 'u@example.com', 'password' => 'rahasia-sekali-2026']);

        $this->browserLogin('U@Example.com', 'rahasia-sekali-2026');
    }

    private function browserLogin(string $email, string $password): void
    {
        $jar = [];
        $this->get('/sanctum/csrf-cookie')->assertNoContent();
        foreach ($this->get('/sanctum/csrf-cookie')->headers->getCookies() as $c) {
            $jar[$c->getName()] = $c->getValue();
        }

        $xsrf = $jar['XSRF-TOKEN'] ?? null;
        $before = $jar[config('session.cookie')] ?? null;

        $response = $this->withCredentials()->withUnencryptedCookies($jar)->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => $password,
        ], ['Origin' => 'http://localhost:5173', 'X-XSRF-TOKEN' => $xsrf]);

        $response->assertOk()->assertJsonPath('user.email', 'u@example.com');

        $after = null;
        foreach ($response->headers->getCookies() as $c) {
            if ($c->getName() === config('session.cookie')) {
                $after = $c->getValue();
            }
        }
        $this->assertNotSame($before, $after);
    }
}
