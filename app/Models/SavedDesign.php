<?php

namespace App\Models;

use Database\Factories\SavedDesignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'slot_number', 'display_name', 'design_schema_version', 'catalog_version_snapshot', 'payload_v3',
    'thumbnail_r2_key', 'revision_token', 'import_key', 'last_saved_at',
])]
class SavedDesign extends Model
{
    /** @use HasFactory<SavedDesignFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'design_schema_version' => 3,
        'is_public_share' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload_v3' => 'object',
            'is_public_share' => 'boolean',
            'last_saved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
