<?php

namespace Tests\Feature;

use App\Models\SavedDesign;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SpaAuthTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> */
    private array $jar = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel skips CSRF checks in unit tests; this suite needs the real thing.
        config(['sanctum.middleware.validate_csrf_token' => EnforcedCsrf::class]);
    }

    public function test_the_full_cookie_flow(): void
    {
        $user = User::factory()->create(['email' => 'nabil@example.com']);
        SavedDesign::factory()->for($user)->create();
        $credentials = ['email' => 'Nabil@Example.com', 'password' => 'password'];

        $this->browser('GET', '/sanctum/csrf-cookie')->assertNoContent();
        $before = $this->jar[config('session.cookie')];

        $this->browser('POST', '/api/v1/auth/dev-login', $credentials, csrf: false)
            ->assertStatus(419)->assertJsonPath('error.code', 'CSRF_TOKEN_MISMATCH');

        $this->browser('POST', '/api/v1/auth/dev-login', $credentials)->assertOk()->assertJsonPath('user.id', $user->id);
        $this->assertNotSame($before, $this->jar[config('session.cookie')]);

        $this->browser('GET', '/api/v1/auth/me')->assertOk()
            ->assertJsonPath('user.email', 'nabil@example.com')
            ->assertJsonPath('cloudDesignCount', 1)
            ->assertJsonMissingPath('user.password');

        $this->browser('POST', '/api/v1/auth/logout')->assertNoContent();
        $this->browser('GET', '/api/v1/auth/me')->assertStatus(401);
    }

    public function test_session_cookie_is_http_only(): void
    {
        $cookie = $this->get('/sanctum/csrf-cookie')->getCookie(config('session.cookie'), false);

        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    public function test_wrong_password(): void
    {
        config(['sanctum.middleware.validate_csrf_token' => null]);
        User::factory()->create(['email' => 'a@example.com']);

        $this->postJson('/api/v1/auth/dev-login', ['email' => 'a@example.com', 'password' => 'nope'], self::SPA)
            ->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_login_requires_a_registered_origin(): void
    {
        $this->postJson('/api/v1/auth/dev-login', ['email' => 'a@example.com', 'password' => 'x'], ['Origin' => 'https://evil.example'])
            ->assertStatus(400)->assertJsonPath('error.code', 'STATEFUL_ORIGIN_REQUIRED');
    }

    public function test_dev_login_does_not_exist_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/api/v1/auth/dev-login', ['email' => 'a@example.com', 'password' => 'x'])->assertStatus(404);
    }

    public function test_bearer_tokens_work_and_are_revoked_on_logout(): void
    {
        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('tooling')->plainTextToken];

        $this->getJson('/api/v1/auth/me', $headers)->assertOk();
        $this->postJson('/api/v1/auth/logout', [], $headers)->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me', $headers)->assertStatus(401);
    }

    public function test_cors_allows_only_the_frontend_with_credentials(): void
    {
        $preflight = fn (string $origin) => $this->call('OPTIONS', '/api/v1/auth/me', server: [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'PUT',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-xsrf-token,if-match',
        ]);

        $allowed = $preflight('http://localhost:5173');
        $allowed->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
        $allowed->assertHeader('Access-Control-Allow-Credentials', 'true');
        $this->assertStringContainsStringIgnoringCase('if-match', $allowed->headers->get('Access-Control-Allow-Headers'));

        $this->assertNotSame('https://evil.example', $preflight('https://evil.example')->headers->get('Access-Control-Allow-Origin'));
    }

    /**
     * Behaves like the SPA: keeps cookies and echoes XSRF-TOKEN in a header.
     */
    private function browser(string $method, string $uri, array $data = [], bool $csrf = true): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $headers = self::SPA + ($csrf && isset($this->jar['XSRF-TOKEN']) ? ['X-XSRF-TOKEN' => $this->jar['XSRF-TOKEN']] : []);
        $this->flushHeaders();
        $response = $this->withCredentials()->withUnencryptedCookies($this->jar)->json($method, $uri, $data, $headers);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->jar[$cookie->getName()] = $cookie->getValue();
        }

        return $response;
    }
}

class EnforcedCsrf extends ValidateCsrfToken
{
    protected function runningUnitTests()
    {
        return false;
    }
}
