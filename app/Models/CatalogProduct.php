<?php

namespace App\Models;

use App\Catalog\Product;
use App\Enums\CatalogStatus;
use App\Enums\FulfillmentType;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Written only by the seeder and CatalogEditor, never from request input directly.
 */
#[Unguarded]
class CatalogProduct extends Model
{
    use HasUuids, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'additional_roles' => 'array',
            'selectable' => 'boolean',
            'dimensions_mm' => 'array',
            'fulfillment_type' => FulfillmentType::class,
            'variant_paths' => 'array',
            'chain_links' => 'array',
            'anchors' => 'array',
            'metadata' => 'array',
            'status' => CatalogStatus::class,
        ];
    }

    /**
     * Separate models per color. The resin letters have one model for every design, so any left in the row are ignored.
     *
     * @return array<string, array{glb_path: string, glb_r2_key: string, byte_size: int, sha256: string}>|null
     */
    public function variants(): ?array
    {
        return Product::isLicheraLetter($this->product_id) ? null : $this->variant_paths;
    }

    /**
     * The model files this product uses, once per path.
     *
     * @return list<array{glb_path: string, glb_r2_key: string, byte_size: int, sha256: string}>
     */
    public function files(): array
    {
        $files = [$this->glb_path => [
            'glb_path' => $this->glb_path,
            'glb_r2_key' => $this->glb_r2_key,
            'byte_size' => $this->glb_byte_size,
            'sha256' => $this->glb_sha256,
        ]];
        foreach ($this->variants() ?? [] as $variant) {
            $files[$variant['glb_path']] = $variant;
        }

        return array_values($files);
    }

    /**
     * Every color ever offered, including archived ones.
     *
     * @return HasMany<CatalogProductColor, $this>
     */
    public function colors(): HasMany
    {
        return $this->hasMany(CatalogProductColor::class)->orderBy('sort_order');
    }
}
