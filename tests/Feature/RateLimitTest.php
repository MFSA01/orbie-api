<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('limits')]
    public function test_endpoints_are_throttled(string $method, string $path, int $limit): void
    {
        $this->actingAs(User::factory()->create());

        for ($i = 0; $i < $limit; $i++) {
            $this->assertNotSame(429, $this->json($method, "/api/v1/$path")->status());
        }

        $this->json($method, "/api/v1/$path")->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('Retry-After');
    }

    public static function limits(): array
    {
        $id = '0198c0de-0000-7000-8000-000000000000';

        return [
            'google login' => ['POST', 'auth/google', 10],
            'dev login' => ['POST', 'auth/dev-login', 10],
            'register' => ['POST', 'auth/register', 3],
            'resend verification' => ['POST', 'auth/email/resend', 3],
            'verify email' => ['POST', "auth/email/verify/$id/".sha1('x@example.com'), 5],
            'login' => ['POST', 'auth/login', 5],
            'public share' => ['GET', 'shared/orb-unknown', 60],
            'share' => ['POST', "designs/$id/share", 20],
            'save' => ['POST', 'designs', 60],
            'import' => ['POST', 'designs/import-local', 10],
        ];
    }
}
