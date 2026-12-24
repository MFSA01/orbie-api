<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

#[Signature('user:make-admin {email : Existing or new account}')]
#[Description('Give an account access to /admin and set its password')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        // Asked for instead of passed as an argument, which would end up in the shell history.
        $input = [
            'email' => mb_strtolower($this->argument('email')),
            'password' => $this->secret('Kata sandi (minimal 12 karakter)'),
            'password_confirmation' => $this->secret('Ulangi kata sandi'),
        ];
        $validator = Validator::make($input, [
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => $input['email']], ['name' => strstr($input['email'], '@', true)]);
        $user->forceFill([
            'password' => $input['password'],
            'role' => UserRole::Admin,
            // Vouched for by whoever runs this; otherwise the first Google login would remove the password.
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        $this->info("$user->email sekarang admin.");

        return self::SUCCESS;
    }
}
