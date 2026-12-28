<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\GoogleTokens;
use Tests\TestCase;

class EmailVerificationToggleTest extends TestCase
{
    use GoogleTokens, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGoogle();
        config(['orbie.email_verification' => false]);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Sari',
            'email' => 'sari@example.com',
            'password' => 'rahasia-sekali-2026',
            'passwordConfirmation' => 'rahasia-sekali-2026',
            ...$overrides,
        ];
    }

    public function test_a_new_registration_is_signed_in_without_mail_or_verification(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', $this->payload(), self::SPA)
            ->assertStatus(201)
            ->assertJsonPath('user.email', 'sari@example.com');

        $this->assertAuthenticated('web');

        $user = User::sole();
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(Hash::check('rahasia-sekali-2026', $user->password));
        Notification::assertNothingSent();
    }

    public function test_an_unverified_existing_email_is_refused_and_unchanged(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'sari@example.com', 'name' => 'Lama', 'password' => 'lama-password-1234',
        ]);

        $this->postJson('/api/v1/auth/register', $this->payload(), self::SPA)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.fields.email.0', 'Email ini sudah terdaftar. Coba masuk.');

        $this->assertGuest('web');
        $fresh = $user->fresh();
        $this->assertSame('Lama', $fresh->name);
        $this->assertTrue(Hash::check('lama-password-1234', $fresh->password));
        $this->assertNull($fresh->email_verified_at);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_verified_existing_email_is_refused_and_unchanged(): void
    {
        $user = User::factory()->create(['email' => 'sari@example.com', 'name' => 'Lama']);
        $oldHash = $user->password;
        $oldVerified = $user->email_verified_at;

        $this->postJson('/api/v1/auth/register', $this->payload(), self::SPA)
            ->assertStatus(422)
            ->assertJsonPath('error.details.fields.email.0', 'Email ini sudah terdaftar. Coba masuk.');

        $this->assertGuest('web');
        $fresh = $user->fresh();
        $this->assertSame('Lama', $fresh->name);
        $this->assertSame($oldHash, $fresh->password);
        $this->assertEquals($oldVerified, $fresh->email_verified_at);
    }

    public function test_a_google_account_email_is_refused_and_unchanged(): void
    {
        $user = User::factory()->create(['email' => 'sari@example.com', 'password' => null])
            ->forceFill(['google_id' => 'google-9']);
        $user->save();

        $this->postJson('/api/v1/auth/register', $this->payload(), self::SPA)
            ->assertStatus(422)
            ->assertJsonPath('error.details.fields.email.0', 'Email ini sudah terdaftar. Coba masuk.');

        $this->assertGuest('web');
        $this->assertNull($user->fresh()->password);
        $this->assertSame('google-9', $user->fresh()->google_id);
    }

    public function test_an_unverified_account_can_log_in_when_verification_is_off(): void
    {
        User::factory()->unverified()->create(['email' => 'u@example.com', 'password' => 'rahasia-sekali-2026']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'u@example.com', 'password' => 'rahasia-sekali-2026',
        ], self::SPA)->assertOk()->assertJsonPath('user.email', 'u@example.com');

        $this->assertAuthenticated('web');
        $this->assertNull(User::sole()->email_verified_at);
    }

    public function test_a_wrong_password_stays_invalid_credentials_when_verification_is_off(): void
    {
        User::factory()->unverified()->create(['email' => 'u@example.com', 'password' => 'rahasia-sekali-2026']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'u@example.com', 'password' => 'salah-total',
        ], self::SPA)->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');

        $this->assertGuest('web');
    }

    public function test_google_linking_drops_the_squatters_sessions_and_remember_token(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'sari@example.com', 'password' => 'rahasia-sekali-2026',
        ]);
        $oldToken = $user->remember_token;
        DB::table(config('session.table', 'sessions'))->insert([
            'id' => 'squatter-session',
            'user_id' => $user->getKey(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => '{}',
            'last_activity' => time(),
        ]);
        $user->createToken('squatter');

        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()], self::SPA)->assertOk();

        $fresh = $user->fresh();
        $this->assertNull($fresh->password);
        $this->assertSame(0, $fresh->tokens()->count());
        $this->assertDatabaseMissing(config('session.table', 'sessions'), ['id' => 'squatter-session']);
        $this->assertNotSame($oldToken, $fresh->remember_token);
        $this->assertNotNull($fresh->remember_token);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'sari@example.com', 'password' => 'rahasia-sekali-2026',
        ], self::SPA)->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }
}
