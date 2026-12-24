<?php

namespace App\Models;

use App\Enums\CatalogStatus;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one color looks on one product. Written only by the seeder and CatalogEditor.
 */
#[Unguarded]
class CatalogProductColor extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['metalness' => 'float', 'roughness' => 'float', 'status' => CatalogStatus::class];
    }

    /** Archived here, or everywhere through the color itself. */
    public function isArchived(): bool
    {
        return $this->status === CatalogStatus::Archived || $this->color->status === CatalogStatus::Archived || $this->color->trashed();
    }

    /**
     * @return BelongsTo<CatalogColor, $this>
     */
    public function color(): BelongsTo
    {
        return $this->belongsTo(CatalogColor::class, 'catalog_color_id')->withTrashed();
    }

    /**
     * @return BelongsTo<CatalogProduct, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(CatalogProduct::class, 'catalog_product_id')->withTrashed();
    }
}
