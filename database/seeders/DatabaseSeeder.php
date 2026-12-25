<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(CatalogV140Seeder::class);

        // The factory password is public knowledge, so this user must never exist in production.
        if (app()->environment('local', 'testing')) {
            User::where('email', 'test@example.com')->existsOr(fn () => User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]));
        }
    }
}
