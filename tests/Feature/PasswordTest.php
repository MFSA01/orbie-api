<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_rejected(): void
    {
        $this->putJson('/api/v1/auth/password', ['password' => 'rahasia-sekali-2026', 'passwordConfirmation' => 'rahasia-sekali-2026'], self::SPA)
            ->assertStatus(401);
    }

    public function test_google_account_can_create_password_without_current(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'g@example.com', 'password' => null, 'email_verified_at' => now()]);

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'password' => 'rahasia-sekali-2026',
            'passwordConfirmation' => 'rahasia-sekali-2026',
        ], self::SPA)->assertNoContent();

        $this->assertTrue(Hash::check('rahasia-sekali-2026', $user->fresh()->password));
        Notification::assertSentTo($user, PasswordChangedNotification::class, function ($n) {
            return true;
        });
    }

    public function test_existing_password_requires_correct_current(): void
    {
        $user = User::factory()->create(['email' => 'p@example.com', 'password' => 'lama-password-1234']);

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'currentPassword' => 'salah-total',
            'password' => 'rahasia-sekali-2026',
            'passwordConfirmation' => 'rahasia-sekali-2026',
        ], self::SPA)->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'password' => 'rahasia-sekali-2026',
            'passwordConfirmation' => 'rahasia-sekali-2026',
        ], self::SPA)->assertStatus(422);
    }

    public function test_change_revokes_other_sessions_and_tokens(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'p@example.com', 'password' => 'lama-password-1234']);
        $token = $user->createToken('other')->plainTextToken;

        DB::table('sessions')->insert([
            'id' => 'other-session-id',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => 'a:0:{}',
            'last_activity' => time(),
        ]);

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'currentPassword' => 'lama-password-1234',
            'password' => 'rahasia-sekali-2026',
            'passwordConfirmation' => 'rahasia-sekali-2026',
        ], self::SPA)->assertNoContent();

        $this->assertDatabaseMissing('personal_access_tokens', ['token' => hash('sha256', explode('|', $token)[1])]);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session-id']);
        $this->assertTrue(Hash::check('rahasia-sekali-2026', $user->fresh()->password));
    }

    public function test_customer_password_of_seven_characters_is_refused_and_eight_is_accepted(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'p@example.com', 'password' => 'lama-password-1234']);

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'currentPassword' => 'lama-password-1234',
            'password' => 'tujuh77',
            'passwordConfirmation' => 'tujuh77',
        ], self::SPA)->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.fields.password.0', 'The password field must be at least 8 characters.');

        $this->assertTrue(Hash::check('lama-password-1234', $user->fresh()->password));

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'currentPassword' => 'lama-password-1234',
            'password' => 'delapan8',
            'passwordConfirmation' => 'delapan8',
        ], self::SPA)->assertNoContent();

        $this->assertTrue(Hash::check('delapan8', $user->fresh()->password));
    }

    public function test_an_admin_through_the_web_still_needs_twelve_characters(): void
    {
        Notification::fake();
        $admin = User::factory()->create([
            'email' => 'admin@example.com', 'password' => 'lama-password-1234', 'role' => UserRole::Admin,
        ]);

        $this->actingAs($admin)->putJson('/api/v1/auth/password', [
            'currentPassword' => 'lama-password-1234',
            'password' => 'delapan8',
            'passwordConfirmation' => 'delapan8',
        ], self::SPA)->assertStatus(422)
            ->assertJsonPath('error.details.fields.password.0', 'The password field must be at least 12 characters.');

        $this->assertTrue(Hash::check('lama-password-1234', $admin->fresh()->password));

        $this->actingAs($admin)->putJson('/api/v1/auth/password', [
            'currentPassword' => 'lama-password-1234',
            'password' => 'dua belas ya',
            'passwordConfirmation' => 'dua belas ya',
        ], self::SPA)->assertNoContent();

        $this->assertTrue(Hash::check('dua belas ya', $admin->fresh()->password));
    }
}
