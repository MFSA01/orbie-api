<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phoneWa' => ['nullable', 'string', 'max:25', 'regex:/^(?=.*[0-9])[0-9 +\-]+$/'],
        ];
    }
}
