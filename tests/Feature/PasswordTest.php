<?php

namespace Tests\Feature;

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

    public function test_weak_password_rejected(): void
    {
        $user = User::factory()->create(['email' => 'p@example.com', 'password' => 'lama-password-1234']);

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'currentPassword' => 'lama-password-1234',
            'password' => 'pendek',
            'passwordConfirmation' => 'pendek',
        ], self::SPA)->assertStatus(422);
    }
}
