<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'avatarUrl' => $this->avatar_url,
            'role' => $this->role->value,
            'phoneWa' => $this->phone_wa,
            'emailVerified' => $this->email_verified_at !== null,
            'googleLinked' => $this->google_id !== null,
            'hasPassword' => $this->password !== null,
        ];
    }
}
