<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'currentPassword' => ['nullable', 'string', Rule::requiredIf(fn () => $this->user()?->password !== null)],
            'password' => ['required', 'string', Password::min(12)],
            'passwordConfirmation' => ['required', 'string', 'same:password'],
        ];
    }
}
