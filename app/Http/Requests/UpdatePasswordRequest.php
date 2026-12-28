<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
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
            // Customers need 8 characters; an admin changing their own password through the
            // web still needs 12, like the password set in the panel or by MakeAdmin.
            'password' => ['required', 'string', Password::min($this->user()?->role === UserRole::Admin ? 12 : 8)],
            'passwordConfirmation' => ['required', 'string', 'same:password'],
        ];
    }
}
