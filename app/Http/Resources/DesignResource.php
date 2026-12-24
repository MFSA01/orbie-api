<?php

namespace App\Http\Resources;

use App\Models\SavedDesign;
use App\Support\Timestamp;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Owner view of a design.
 *
 * @mixin SavedDesign
 */
class DesignResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slotNumber' => $this->slot_number,
            'displayName' => $this->display_name,
            'catalogVersionSnapshot' => $this->catalog_version_snapshot,
            'payloadV3' => $this->payload_v3,
            'thumbnailUrl' => app(ThumbnailStore::class)->url($this->thumbnail_r2_key, config('orbie.thumbnail_ttl.owner')),
            'revisionToken' => $this->revision_token,
            'shareCode' => $this->share_code,
            'isPublicShare' => $this->is_public_share,
            'lastSavedAt' => Timestamp::iso($this->last_saved_at),
        ];
    }
}
