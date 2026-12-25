<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\GoogleTokens;
use Tests\TestCase;

class MakeAdminCommandTest extends TestCase
{
    use GoogleTokens, RefreshDatabase;

    public function test_it_creates_an_admin(): void
    {
        $this->artisan('user:make-admin', ['email' => 'Owner@Example.com'])
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', 'a long enough password')
            ->expectsQuestion('Ulangi kata sandi', 'a long enough password')
            ->assertSuccessful();

        $user = User::sole();
        $this->assertSame(['owner@example.com', UserRole::Admin], [$user->email, $user->role]);
        $this->assertTrue(Hash::check('a long enough password', $user->password));
    }

    public function test_it_promotes_an_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com', 'name' => 'Pemilik']);

        $this->artisan('user:make-admin', ['email' => 'OWNER@example.com'])
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', 'a long enough password')
            ->expectsQuestion('Ulangi kata sandi', 'a long enough password')
            ->assertSuccessful();

        $this->assertSame([UserRole::Admin, 'Pemilik'], [$user->refresh()->role, $user->name]);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_weak_or_mistyped_passwords_and_bad_emails_change_nothing(): void
    {
        $ask = fn (string $email, string $first, string $second) => $this->artisan('user:make-admin', ['email' => $email])
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', $first)
            ->expectsQuestion('Ulangi kata sandi', $second)
            ->assertFailed();

        $ask('owner@example.com', 'short', 'short');
        $ask('owner@example.com', 'a long enough password', 'a long enough passwort');
        $ask('not-an-email', 'a long enough password', 'a long enough password');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_password_survives_the_first_google_login(): void
    {
        $this->fakeGoogle();
        $unverified = User::factory()->unverified()->create(['email' => 'existing@example.com']);

        foreach (['new@example.com' => 'google-1', $unverified->email => 'google-2'] as $email => $googleId) {
            $this->artisan('user:make-admin', ['email' => $email])
                ->expectsQuestion('Kata sandi (minimal 12 karakter)', 'a long enough password')
                ->expectsQuestion('Ulangi kata sandi', 'a long enough password')
                ->assertSuccessful();

            $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken(['email' => $email, 'sub' => $googleId])], self::SPA)->assertOk();

            $user = User::firstWhere('email', $email);
            $this->assertSame([$googleId, UserRole::Admin], [$user->google_id, $user->role]);
            $this->assertTrue(Hash::check('a long enough password', (string) $user->password));
        }
    }
}
