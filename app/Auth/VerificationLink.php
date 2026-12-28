<?php

namespace App\Auth;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class VerificationLink
{
    public function signedRelativeUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'auth.email.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
            absolute: false,
        );
    }

    public function emailUrl(User $user): string
    {
        $signed = parse_url($this->signedRelativeUrl($user), PHP_URL_QUERY) ?? '';
        parse_str($signed, $parts);

        return config('orbie.frontend_url').'/verifikasi-email?'.http_build_query([
            'id' => $user->id,
            'hash' => sha1($user->email),
            'expires' => $parts['expires'],
            'signature' => $parts['signature'],
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @throws ApiException
     */
    public function resolve(Request $request, string $id, string $hash): User
    {
        if (! $request->hasValidRelativeSignature()) {
            throw new ApiException(ErrorCode::VerificationLinkInvalid);
        }

        if (! Str::isUuid($id)) {
            throw new ApiException(ErrorCode::VerificationLinkInvalid);
        }

        $user = User::find($id);
        if ($user === null || ! hash_equals(sha1($user->email), $hash)) {
            throw new ApiException(ErrorCode::VerificationLinkInvalid);
        }

        return $user;
    }
}
