<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/_client', fn (Request $request) => [$request->ip(), $request->isSecure()]);
    }

    protected function tearDown(): void
    {
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        parent::tearDown();
    }

    public function test_forwarded_headers_are_ignored_by_default(): void
    {
        $this->assertNull(config('trustedproxy.proxies'));
        $this->assertSame(['10.0.0.5', false], $this->client('10.0.0.5'));
    }

    public function test_only_listed_proxies_may_name_the_visitor(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.5, 10.1.0.0/16']);

        $this->assertSame(['203.0.113.7', true], $this->client('10.0.0.5'));
        $this->assertSame(['203.0.113.7', true], $this->client('10.1.2.3'));
        $this->assertSame(['10.0.0.6', false], $this->client('10.0.0.6'));
    }

    public function test_an_empty_setting_trusts_nobody(): void
    {
        foreach (['' => null, '10.0.0.5' => '10.0.0.5'] as $value => $expected) {
            $_SERVER['TRUSTED_PROXIES'] = $value;
            try {
                $this->assertSame($expected, (require config_path('trustedproxy.php'))['proxies']);
            } finally {
                unset($_SERVER['TRUSTED_PROXIES']);
            }
        }
    }

    private function client(string $address): array
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])
            ->get('http://localhost/_client', ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])->assertOk()->json();
    }
}
