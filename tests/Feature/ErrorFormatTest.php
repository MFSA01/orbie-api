<?php

namespace Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class ErrorFormatTest extends TestCase
{
    #[DataProvider('exceptions')]
    public function test_framework_exceptions_use_the_error_envelope(callable $make, int $status, string $code): void
    {
        Route::get('api/v1/_boom', fn () => throw $make());

        // Deliberately no Accept header: api/* must still answer in JSON.
        $response = $this->get('/api/v1/_boom')->assertStatus($status)->assertJsonPath('error.code', $code);

        $this->assertSame(['error'], array_keys($response->json()));
        $this->assertSame(['code', 'message', 'details'], array_keys($response->json('error')));
        $this->assertStringNotContainsString('sensitive', $response->getContent());
    }

    /**
     * @return array<string, array{callable(): Throwable, int, string}>
     */
    public static function exceptions(): array
    {
        return [
            '403' => [fn () => new AuthorizationException('sensitive'), 403, 'FORBIDDEN'],
            '419' => [fn () => new TokenMismatchException('sensitive'), 419, 'CSRF_TOKEN_MISMATCH'],
            '422' => [fn () => ValidationException::withMessages(['name' => 'wajib']), 422, 'VALIDATION_FAILED'],
            '429' => [fn () => new ThrottleRequestsException('sensitive', null, ['Retry-After' => 5]), 429, 'RATE_LIMITED'],
            '500' => [fn () => new RuntimeException('sensitive'), 500, 'SERVER_ERROR'],
        ];
    }

    public function test_guests_get_401_even_without_an_accept_header(): void
    {
        Route::get('api/v1/_private', fn () => 'ok')->middleware('auth');

        $this->get('/api/v1/_private')->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_unknown_routes_and_methods(): void
    {
        Route::get('api/v1/_only-get', fn () => 'ok');

        $this->get('/api/v1/nope')->assertStatus(404)->assertJsonPath('error.code', 'NOT_FOUND');
        $this->post('/api/v1/_only-get')->assertStatus(405)->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED');
    }

    public function test_empty_details_encode_as_an_object(): void
    {
        $this->assertStringContainsString('"details":{}', $this->get('/api/v1/nope')->getContent());
    }
}
