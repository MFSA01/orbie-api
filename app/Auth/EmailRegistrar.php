<?php

namespace App\Auth;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Notifications\ExistingAccountNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EmailRegistrar
{
    public function __construct(private readonly VerificationLink $links) {}

    /**
     * @throws ApiException when verification is off and the address is already taken
     */
    public function register(array $data): User
    {
        try {
            return DB::transaction(function () use ($data): User {
                return $this->createOrUpdate($data);
            });
        } catch (UniqueConstraintViolationException) {
            return DB::transaction(function () use ($data): User {
                return $this->createOrUpdate($data);
            });
        }
    }

    private function createOrUpdate(array $data): User
    {
        $email = mb_strtolower(trim((string) $data['email']));

        $user = User::where('email', $email)->lockForUpdate()->first();

        if (! config('orbie.email_verification', true)) {
            // Verification is off: an address that is taken in any state (verified,
            // unverified, or a Google account) is refused without touching it, so a
            // stranger can never overwrite someone else's name or password.
            if ($user !== null) {
                throw ApiException::invalidField('email', 'Email ini sudah terdaftar. Coba masuk.');
            }

            return User::create([
                'name' => mb_substr($data['name'], 0, 100),
                'email' => $email,
                'password' => $data['password'],
            ]);
        }

        if ($user?->email_verified_at !== null) {
            // Do not touch anything; the caller sends the "already have an account" mail.
            return $user;
        }

        if ($user === null) {
            $user = User::create([
                'name' => mb_substr($data['name'], 0, 100),
                'email' => $email,
                'password' => $data['password'],
            ]);
        } else {
            $user->name = mb_substr($data['name'], 0, 100);
            $user->password = $data['password'];
            $user->save();
        }

        return $user;
    }

    public function sendRegistrationMail(User $user): void
    {
        try {
            if ($user->email_verified_at !== null) {
                $user->notify(new ExistingAccountNotification);
            } else {
                $user->notify(new VerifyEmailNotification($this->links));
            }
        } catch (\Throwable $e) {
            Log::error('Email pendaftaran gagal dikirim.', [
                'user_id' => $user->getKey(),
                'notification' => $user->email_verified_at !== null ? ExistingAccountNotification::class : VerifyEmailNotification::class,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    public function resendVerification(string $email): void
    {
        $email = mb_strtolower(trim($email));
        $user = User::where('email', $email)->first();

        if ($user === null || $user->email_verified_at !== null || $user->password === null) {
            return;
        }

        try {
            $user->notify(new VerifyEmailNotification($this->links));
        } catch (\Throwable $e) {
            Log::error('Email verifikasi gagal dikirim.', [
                'user_id' => $user->getKey(),
                'notification' => VerifyEmailNotification::class,
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
