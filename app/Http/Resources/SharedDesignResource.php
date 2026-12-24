<?php

namespace App\Http\Resources;

use App\Models\SavedDesign;
use App\Support\Timestamp;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public view of a shared design. Must never contain anything about its owner.
 *
 * @mixin SavedDesign
 */
class SharedDesignResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'shareCode' => $this->share_code,
            'displayName' => $this->display_name,
            'payloadV3' => $this->payload_v3,
            'thumbnailUrl' => app(ThumbnailStore::class)->url($this->thumbnail_r2_key, config('orbie.thumbnail_ttl.public')),
            'catalogVersionSnapshot' => $this->catalog_version_snapshot,
            'lastSavedAt' => Timestamp::iso($this->last_saved_at),
        ];
    }
}
