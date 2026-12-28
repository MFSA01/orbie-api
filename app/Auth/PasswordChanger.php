<?php

namespace App\Auth;

use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class PasswordChanger
{
    public function change(User $user, string $plainPassword, bool $created, Request $request): void
    {
        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;
        $currentToken = $user->currentAccessToken();

        DB::transaction(function () use ($user, $plainPassword, $currentSessionId, $currentToken): void {
            $user->password = $plainPassword;
            $user->remember_token = Str::random(60);
            $user->save();

            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->when($currentSessionId !== null, fn ($q) => $q->where('id', '!=', $currentSessionId))
                ->delete();

            $user->tokens()
                ->when($currentToken instanceof PersonalAccessToken, fn ($q) => $q->where('id', '!=', $currentToken->getKey()))
                ->delete();
        });

        try {
            $user->notify(new PasswordChangedNotification($created));
        } catch (\Throwable $e) {
            Log::error('Email perubahan password gagal dikirim.', [
                'user_id' => $user->getKey(),
                'notification' => PasswordChangedNotification::class,
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
