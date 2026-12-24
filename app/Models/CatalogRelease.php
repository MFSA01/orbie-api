<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Written only by the seeder and CatalogEditor, never from request input directly.
 */
#[Unguarded]
class CatalogRelease extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starter_payload_v3' => 'array',
            'placement_policy' => 'array',
            'compatibility_rules' => 'array',
            'fixture_identity' => 'array',
            'coordinate_system' => 'array',
            'asset_integrity' => 'array',
            'expected_initial_counts' => 'array',
            'is_active' => 'boolean',
            'published_at' => 'datetime',
        ];
    }
}
