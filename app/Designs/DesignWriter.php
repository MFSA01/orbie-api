<?php

namespace App\Designs;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\SavedDesign;
use App\Models\User;
use App\Support\Timestamp;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Persists designs. Thumbnails are uploaded before the row changes and removed again if that fails.
 */
class DesignWriter
{
    public function __construct(private readonly ThumbnailStore $thumbnails) {}

    public function create(User $user, DesignDraft $draft, ?int $slotNumber = null, ?string $importKey = null): SavedDesign
    {
        $key = $draft->thumbnail === null ? null : $this->thumbnails->put($draft->thumbnail);

        try {
            return DB::transaction(fn () => $user->savedDesigns()->create([
                'slot_number' => $slotNumber,
                'display_name' => $draft->displayName,
                'catalog_version_snapshot' => $draft->payload->catalogVersion,
                'payload_v3' => $draft->payload,
                'thumbnail_r2_key' => $key,
                'revision_token' => (string) Str::uuid(),
                'import_key' => $importKey,
                'last_saved_at' => now(),
            ]));
        } catch (Throwable $e) {
            $this->thumbnails->delete($key);

            throw $e;
        }
    }

    /**
     * Replace a design only if it is still at the expected revision. The comparison and the token
     * rotation are one UPDATE statement, so parallel saves cannot both succeed.
     *
     * @throws ApiException
     */
    public function update(SavedDesign $design, string $expectedRevision, DesignDraft $draft): SavedDesign
    {
        $newKey = $draft->thumbnail === null ? null : $this->thumbnails->put($draft->thumbnail);
        // $design was read at the revision about to be replaced, so its key is the old file.
        $oldKey = $design->thumbnail_r2_key;

        try {
            // The row stays locked until commit, so the re-read cannot pick up a later save and hand
            // its token to this client.
            DB::transaction(function () use ($design, $expectedRevision, $draft, $newKey): void {
                $updated = $this->atRevision($design, $expectedRevision)->update([
                    'display_name' => $draft->displayName,
                    'catalog_version_snapshot' => $draft->payload->catalogVersion,
                    'payload_v3' => json_encode($draft->payload, JSON_THROW_ON_ERROR),
                    'revision_token' => (string) Str::uuid(),
                    'last_saved_at' => now(),
                    ...($draft->thumbnailProvided ? ['thumbnail_r2_key' => $newKey] : []),
                ]);

                if ($updated === 0) {
                    $this->failStale($design);
                }

                $design->refresh();
            });
        } catch (Throwable $e) {
            $this->thumbnails->delete($newKey);

            throw $e;
        }

        if ($draft->thumbnailProvided) {
            $this->thumbnails->delete($oldKey);
        }

        return $design;
    }

    /**
     * @throws ApiException
     */
    public function delete(SavedDesign $design, ?string $expectedRevision): void
    {
        $query = $expectedRevision === null
            ? SavedDesign::whereKey($design->getKey())
            : $this->atRevision($design, $expectedRevision);

        if ($query->update(['deleted_at' => now(), 'is_public_share' => false]) === 0) {
            $this->failStale($design);
        }
    }

    /**
     * @throws ApiException
     */
    public function assertRevision(SavedDesign $design, string $expectedRevision): void
    {
        if ($design->revision_token !== $expectedRevision) {
            throw $this->conflict($design);
        }
    }

    private function conflict(SavedDesign $latest): ApiException
    {
        return new ApiException(ErrorCode::RevisionConflict, [
            'latestRevisionToken' => $latest->revision_token,
            'lastSavedAt' => Timestamp::iso($latest->last_saved_at),
        ]);
    }

    /**
     * @return Builder<SavedDesign>
     */
    private function atRevision(SavedDesign $design, string $revision)
    {
        return SavedDesign::whereKey($design->getKey())
            ->where('user_id', $design->user_id)
            ->where('revision_token', $revision);
    }

    /**
     * No row matched: either another save won, or the design is gone.
     */
    private function failStale(SavedDesign $design): never
    {
        throw $this->conflict(SavedDesign::find($design->getKey()) ?? throw new ApiException(ErrorCode::NotFound));
    }
}
