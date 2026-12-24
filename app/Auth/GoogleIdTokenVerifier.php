<?php

namespace App\Auth;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * Socialite checks the signature (against Google's JWKS), exp, iss and aud of an ID token.
 *
 * It treats anything that is not shaped like a JWT as an access token and resolves it through
 * the userinfo endpoint without checking the audience, which would accept tokens issued to
 * other applications. Such strings are therefore refused before Socialite sees them.
 */
class GoogleIdTokenVerifier
{
    /**
     * @return array<string, mixed> verified claims
     *
     * @throws ApiException
     */
    public function verify(string $idToken): array
    {
        // Mirrors GoogleProvider::isJwtToken().
        if (strlen($idToken) <= 100 || preg_match('/^[\w-]+\.[\w-]+\.[\w-]+$/D', $idToken) !== 1) {
            throw new ApiException(ErrorCode::GoogleTokenInvalid);
        }

        try {
            $claims = Socialite::driver('google')->userFromToken($idToken)->getRaw();
        } catch (Throwable $e) {
            Log::warning('Google ID token rejected', ['reason' => $e->getMessage()]);

            throw new ApiException(ErrorCode::GoogleTokenInvalid);
        }

        foreach (['sub', 'email', 'exp'] as $claim) {
            if (empty($claims[$claim])) {
                throw new ApiException(ErrorCode::GoogleTokenInvalid);
            }
        }

        return $claims;
    }
}
