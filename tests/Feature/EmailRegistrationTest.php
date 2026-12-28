<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ExistingAccountNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\GoogleTokens;
use Tests\TestCase;

class EmailRegistrationTest extends TestCase
{
    use GoogleTokens, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGoogle();
    }

    public function test_new_registration_sends_verification_and_does_not_log_in(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Sari',
            'email' => 'Sari@Example.com',
            'password' => 'rahasia-sekali-2026',
            'passwordConfirmation' => 'rahasia-sekali-2026',
        ], self::SPA)->assertStatus(202);

        $this->assertGuest('web');

        $user = User::sole();
        $this->assertSame('sari@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(Hash::check('rahasia-sekali-2026', $user->password));

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_password_of_seven_characters_is_refused_and_eight_is_accepted(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Sari',
            'email' => 'sari@example.com',
            'password' => 'tujuh77',
            'passwordConfirmation' => 'tujuh77',
        ], self::SPA)->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.fields.password.0', 'The password field must be at least 8 characters.');

        $this->assertDatabaseCount('users', 0);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Sari',
            'email' => 'sari@example.com',
            'password' => 'delapan8',
            'passwordConfirmation' => 'delapan8',
        ], self::SPA)->assertStatus(202);

        $this->assertTrue(Hash::check('delapan8', User::sole()->password));
    }

    public function test_verified_email_is_unchanged_and_gets_existing_account_mail(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'ada@example.com', 'name' => 'Lama']);
        $oldHash = $user->password;
        $oldVerified = $user->email_verified_at;

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Baru',
            'email' => 'ada@example.com',
            'password' => 'rahasia-sekali-2026',
            'passwordConfirmation' => 'rahasia-sekali-2026',
        ], self::SPA)->assertStatus(202);

        $fresh = $user->fresh();
        $this->assertSame('Lama', $fresh->name);
        $this->assertSame($oldHash, $fresh->password);
        $this->assertEquals($oldVerified, $fresh->email_verified_at);

        Notification::assertSentTo($user, ExistingAccountNotification::class);
        Notification::assertNotSentTo($user, VerifyEmailNotification::class);
    }

    public function test_unverified_email_is_updated_and_reverified(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create(['email' => 'baru@example.com', 'name' => 'Lama', 'password' => 'lama-password-1234']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Baru',
            'email' => 'baru@example.com',
            'password' => 'rahasia-sekali-2026',
            'passwordConfirmation' => 'rahasia-sekali-2026',
        ], self::SPA)->assertStatus(202);

        $fresh = $user->fresh();
        $this->assertSame('Baru', $fresh->name);
        $this->assertTrue(Hash::check('rahasia-sekali-2026', $fresh->password));
        $this->assertNull($fresh->email_verified_at);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_register_then_google_clears_password(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Sari',
            'email' => 'sari@example.com',
            'password' => 'rahasia-sekali-2026',
            'passwordConfirmation' => 'rahasia-sekali-2026',
        ], self::SPA)->assertStatus(202);

        $user = User::sole();

        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()], self::SPA)->assertOk();

        $fresh = $user->fresh();
        $this->assertNull($fresh->password);
        $this->assertNotNull($fresh->google_id);
        $this->assertNotNull($fresh->email_verified_at);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'sari@example.com',
            'password' => 'rahasia-sekali-2026',
        ], self::SPA)->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }
}
