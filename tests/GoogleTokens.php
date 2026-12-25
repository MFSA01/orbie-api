<?php

namespace Tests;

use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Laravel\Socialite\Facades\Socialite;
use phpseclib4\Crypt\RSA;

/**
 * Signs ID tokens with a throwaway key and serves the matching JWKS, so no test contacts Google.
 */
trait GoogleTokens
{
    private static ?string $googleKey = null;

    /** @var list<string> */
    protected array $googleRequests = [];

    protected function fakeGoogle(): void
    {
        config(['services.google.client_id' => 'orbie-client']);
        self::$googleKey ??= self::newKey();
        $details = openssl_pkey_get_details(openssl_pkey_get_private(self::$googleKey));
        $jwks = ['keys' => [[
            'kty' => 'RSA', 'kid' => 'test', 'alg' => 'RS256', 'use' => 'sig',
            'n' => JWT::urlsafeB64Encode($details['rsa']['n']), 'e' => JWT::urlsafeB64Encode($details['rsa']['e']),
        ]]];

        Socialite::driver('google')->setHttpClient(new Client(['handler' => function ($request) use ($jwks) {
            $this->googleRequests[] = (string) $request->getUri();

            return Create::promiseFor(new Response(200, [], json_encode($jwks)));
        }]));
    }

    protected function idToken(array $claims = [], ?string $key = null): string
    {
        return JWT::encode(array_filter([...[
            'iss' => 'https://accounts.google.com', 'aud' => 'orbie-client', 'sub' => 'google-1',
            'email' => 'Sari@Example.com', 'email_verified' => true, 'name' => 'Sari', 'picture' => 'https://img.example/a.png',
            'iat' => time() - 10, 'exp' => time() + 3600,
        ], ...$claims], fn ($value) => $value !== null), $key ?? self::$googleKey, 'RS256', 'test');
    }

    protected static function newKey(): string
    {
        return RSA::createKey(2048)->toString('PKCS8');
    }
}
