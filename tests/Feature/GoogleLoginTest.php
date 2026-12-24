<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\GoogleTokens;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use GoogleTokens, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGoogle();
    }

    private function login(string $token): TestResponse
    {
        return $this->postJson('/api/v1/auth/google', ['id_token' => $token], self::SPA);
    }

    public function test_first_login_creates_a_customer_and_a_session(): void
    {
        $this->login($this->idToken())->assertOk()
            ->assertJsonPath('user.email', 'sari@example.com')
            ->assertJsonPath('user.role', 'customer')
            ->assertJsonPath('user.avatarUrl', 'https://img.example/a.png');

        $user = User::sole();
        $this->assertSame('google-1', $user->google_id);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/api/v1/auth/me', self::SPA)->assertOk();
    }

    public function test_later_logins_match_on_google_id_even_if_the_email_changed(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com'])->forceFill(['google_id' => 'google-1']);
        $user->save();

        $this->login($this->idToken(['email_verified' => false]))->assertOk()->assertJsonPath('user.id', $user->id);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_verified_email_links_to_the_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'sari@example.com']);

        $this->login($this->idToken())->assertOk()->assertJsonPath('user.id', $user->id);
        $this->assertSame('google-1', $user->fresh()->google_id);
        $this->assertNotNull($user->fresh()->password);
    }

    #[DataProvider('unverifiedValues')]
    public function test_an_unverified_email_is_never_linked(mixed $verified): void
    {
        $user = User::factory()->create(['email' => 'sari@example.com']);

        $this->login($this->idToken(['email_verified' => $verified]))
            ->assertStatus(403)->assertJsonPath('error.code', 'GOOGLE_EMAIL_UNVERIFIED');
        $this->assertNull($user->fresh()->google_id);
        $this->assertGuest('web');
    }

    public static function unverifiedValues(): array
    {
        return ['false' => [false], 'missing' => [null], 'string' => ['true']];
    }

    public function test_linking_an_unproven_account_removes_its_old_credentials(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'sari@example.com']);
        $user->createToken('squatter');

        $this->login($this->idToken())->assertOk();
        $this->assertNull($user->fresh()->password);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_an_email_linked_to_another_google_account_conflicts(): void
    {
        User::factory()->create(['email' => 'sari@example.com'])->forceFill(['google_id' => 'google-2'])->save();

        $this->login($this->idToken())->assertStatus(409)->assertJsonPath('error.code', 'GOOGLE_ACCOUNT_CONFLICT');
    }

    public function test_a_parallel_first_login_of_the_same_account_is_not_a_conflict(): void
    {
        $done = false;
        DB::listen(function (QueryExecuted $query) use (&$done): void {
            if (! $done && str_contains($query->sql, '"google_id" =')) {
                $done = true;
                User::factory()->create(['email' => 'sari@example.com'])->forceFill(['google_id' => 'google-1'])->save();
            }
        });

        $this->login($this->idToken())->assertOk()->assertJsonPath('user.email', 'sari@example.com');
        $this->assertTrue($done);
        $this->assertDatabaseCount('users', 1);
    }

    #[DataProvider('invalidClaims')]
    public function test_invalid_tokens_are_rejected(array $claims): void
    {
        $this->login($this->idToken($claims))->assertStatus(401)->assertJsonPath('error.code', 'GOOGLE_TOKEN_INVALID');
        $this->assertDatabaseCount('users', 0);
    }

    public static function invalidClaims(): array
    {
        return [
            'expired' => [['exp' => time() - 60]],
            'no exp' => [['exp' => null]],
            'other audience' => [['aud' => 'someone-else']],
            'other issuer' => [['iss' => 'https://evil.example']],
            'no email' => [['email' => null]],
        ];
    }

    public function test_a_forged_signature_is_rejected(): void
    {
        $this->login($this->idToken(key: self::newKey()))->assertStatus(401);
    }

    public function test_access_tokens_never_reach_the_userinfo_endpoint(): void
    {
        $this->login('ya29.'.str_repeat('a', 200))->assertStatus(401)->assertJsonPath('error.code', 'GOOGLE_TOKEN_INVALID');
        $this->assertSame([], $this->googleRequests);
    }

    public function test_the_token_is_required(): void
    {
        $this->login('')->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }
}
