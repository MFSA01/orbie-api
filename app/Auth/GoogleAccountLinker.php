<?php

namespace App\Auth;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GoogleAccountLinker
{
    /**
     * Find, link or create the user behind verified Google claims.
     *
     * @param  array<string, mixed>  $claims
     *
     * @throws ApiException
     */
    public function resolve(array $claims): User
    {
        try {
            return DB::transaction(fn () => $this->findOrCreate($claims));
        } catch (UniqueConstraintViolationException) {
            // A parallel first login created the same account; it can be found now.
            return DB::transaction(fn () => $this->findOrCreate($claims));
        }
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function findOrCreate(array $claims): User
    {
        $googleId = (string) $claims['sub'];

        if ($user = User::firstWhere('google_id', $googleId)) {
            return $user;
        }

        // From here on the email decides which account is used, so Google must vouch for it.
        if (($claims['email_verified'] ?? null) !== true) {
            throw new ApiException(ErrorCode::GoogleEmailUnverified);
        }

        $email = mb_strtolower((string) $claims['email']);
        $user = User::where('email', $email)->lockForUpdate()->first();

        if ($user?->google_id === $googleId) {
            // A parallel first login created it after the lookup above.
            return $user;
        }

        if ($user?->google_id !== null) {
            throw new ApiException(ErrorCode::GoogleAccountConflict);
        }

        if ($user === null) {
            $user = new User(['name' => mb_substr((string) ($claims['name'] ?? strstr($email, '@', true)), 0, 100), 'email' => $email]);
        } elseif ($user->email_verified_at === null) {
            // Whoever registered this address never proved owning it: drop their way in.
            // Removing the password is not enough: an existing session or a remember-me
            // cookie from that squatter registration must stop working too.
            $user->password = null;
            $user->remember_token = Str::random(60);
            $user->tokens()->delete();
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->delete();
        }

        $avatar = $claims['picture'] ?? null;
        $user->google_id = $googleId;
        $user->avatar_url = is_string($avatar) && mb_strlen($avatar) <= 500 ? $avatar : $user->avatar_url;
        $user->email_verified_at ??= now();
        $user->save();

        return $user;
    }
}
