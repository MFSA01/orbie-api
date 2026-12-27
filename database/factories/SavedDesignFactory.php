<?php

namespace Database\Factories;

use App\Models\SavedDesign;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SavedDesign>
 */
class SavedDesignFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'display_name' => fake()->words(2, true),
            'catalog_version_snapshot' => '1.5.0',
            'payload_v3' => json_decode(file_get_contents(base_path('docs/fixtures/real-assets-v1_starter_v3.json'))),
            'revision_token' => (string) Str::uuid(),
            'last_saved_at' => now(),
        ];
    }

    public function shared(string $code = 'orb-testcode2345'): static
    {
        return $this->state(['share_code' => $code, 'is_public_share' => true]);
    }
}
