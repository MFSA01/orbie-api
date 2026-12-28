<?php

namespace Tests\Feature;

use App\Auth\VerificationLink;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verify_with_correct_password_verifies_and_logs_in(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create(['email' => 'v@example.com', 'password' => 'rahasia-sekali-2026']);

        $mail = null;
        Notification::assertNothingSent();
        $user->notify(new VerifyEmailNotification(app(VerificationLink::class)));
        Notification::assertSentTo($user, VerifyEmailNotification::class, function ($notification) use (&$mail, $user) {
            $mail = $notification->toMail($user);

            return true;
        });

        $url = $mail->actionUrl;
        $this->assertStringStartsWith(config('orbie.frontend_url').'/verifikasi-email?', $url);

        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame((string) $user->id, $q['id']);
        $this->assertSame(sha1('v@example.com'), $q['hash']);
        $this->assertArrayHasKey('expires', $q);
        $this->assertArrayHasKey('signature', $q);

        $this->postJson('/api/v1/auth/email/verify/'.$user->id.'/'.sha1('v@example.com').'?expires='.$q['expires'].'&signature='.$q['signature'], [
            'password' => 'rahasia-sekali-2026',
        ], self::SPA)->assertOk()->assertJsonPath('user.email', 'v@example.com');

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertAuthenticatedAs($user->fresh(), 'web');
    }

    public function test_wrong_password_keeps_unverified(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'v@example.com', 'password' => 'rahasia-sekali-2026']);

        $mailUrl = $this->verificationUrlFor($user);
        parse_str(parse_url($mailUrl, PHP_URL_QUERY), $q);

        $this->postJson('/api/v1/auth/email/verify/'.$user->id.'/'.sha1('v@example.com').'?expires='.$q['expires'].'&signature='.$q['signature'], [
            'password' => 'salah-total',
        ], self::SPA)->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');

        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertGuest('web');
    }

    public function test_invalid_link_returns_422(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'v@example.com', 'password' => 'rahasia-sekali-2026']);

        $this->postJson('/api/v1/auth/email/verify/'.$user->id.'/'.sha1('v@example.com').'?expires=1&signature=deadbeef', [
            'password' => 'rahasia-sekali-2026',
        ], self::SPA)->assertStatus(422)->assertJsonPath('error.code', 'VERIFICATION_LINK_INVALID');
    }

    public function test_missing_password_returns_validation_error(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'v@example.com', 'password' => 'rahasia-sekali-2026']);
        $mailUrl = $this->verificationUrlFor($user);
        parse_str(parse_url($mailUrl, PHP_URL_QUERY), $q);

        $this->postJson('/api/v1/auth/email/verify/'.$user->id.'/'.sha1('v@example.com').'?expires='.$q['expires'].'&signature='.$q['signature'], [], self::SPA)
            ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_resend_same_message_for_all_cases(): void
    {
        Notification::fake();

        $unknown = $this->postJson('/api/v1/auth/email/resend', ['email' => 'tidakada@example.com'], self::SPA)
            ->assertStatus(202)->json('message');

        $verified = User::factory()->create(['email' => 'v@example.com']);
        $msg2 = $this->postJson('/api/v1/auth/email/resend', ['email' => 'v@example.com'], self::SPA)
            ->assertStatus(202)->json('message');

        $unverified = User::factory()->unverified()->create(['email' => 'u@example.com', 'password' => 'rahasia-sekali-2026']);
        $msg3 = $this->postJson('/api/v1/auth/email/resend', ['email' => 'u@example.com'], self::SPA)
            ->assertStatus(202)->json('message');

        $this->assertSame($unknown, $msg2);
        $this->assertSame($unknown, $msg3);

        Notification::assertSentTo($unverified, VerifyEmailNotification::class);
    }

    private function verificationUrlFor(User $user): string
    {
        $link = app(VerificationLink::class);

        return $link->emailUrl($user);
    }
}
