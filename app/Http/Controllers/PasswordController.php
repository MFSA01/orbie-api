<?php

namespace App\Http\Controllers;

use App\Auth\PasswordChanger;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Requests\UpdatePasswordRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class PasswordController extends Controller
{
    public function __construct(private readonly PasswordChanger $changer) {}

    public function update(UpdatePasswordRequest $request): Response
    {
        $user = $request->user();
        $created = $user->password === null;

        if (! $created && ! Hash::check((string) $request->input('currentPassword'), (string) $user->password)) {
            throw new ApiException(ErrorCode::ValidationFailed, ['fields' => ['currentPassword' => ['Kata sandi saat ini tidak cocok.']]]);
        }

        $this->changer->change($user, $request->validated('password'), $created, $request);

        return response()->noContent();
    }
}
