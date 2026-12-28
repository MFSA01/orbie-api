<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_rejected(): void
    {
        $this->patchJson('/api/v1/auth/profile', ['name' => 'Baru'], self::SPA)->assertStatus(401);
    }

    public function test_update_name_and_phone_and_ignore_extra_fields(): void
    {
        $user = User::factory()->create(['email' => 'p@example.com', 'name' => 'Lama', 'phone_wa' => null]);

        $this->actingAs($user)->patchJson('/api/v1/auth/profile', [
            'name' => 'Baru',
            'phoneWa' => '+62 812-345',
            'email' => 'hacked@example.com',
            'role' => 'admin',
            'google_id' => 'evil',
        ], self::SPA)->assertOk()->assertJsonPath('user.name', 'Baru')
            ->assertJsonPath('user.phoneWa', '+62 812-345')
            ->assertJsonPath('user.email', 'p@example.com')
            ->assertJsonPath('user.role', 'customer')
            ->assertJsonPath('user.googleLinked', false);

        $fresh = $user->fresh();
        $this->assertSame('Baru', $fresh->name);
        $this->assertSame('+62 812-345', $fresh->phone_wa);
    }

    public function test_empty_phone_clears_and_validation_applies(): void
    {
        $user = User::factory()->create(['email' => 'p@example.com', 'phone_wa' => '+62 812']);

        $this->actingAs($user)->patchJson('/api/v1/auth/profile', [
            'name' => 'Baru',
            'phoneWa' => '',
        ], self::SPA)->assertOk()->assertJsonPath('user.phoneWa', null);

        $this->assertNull($user->fresh()->phone_wa);

        $this->actingAs($user)->patchJson('/api/v1/auth/profile', [
            'name' => '',
            'phoneWa' => 'abc',
        ], self::SPA)->assertStatus(422);
    }
}
