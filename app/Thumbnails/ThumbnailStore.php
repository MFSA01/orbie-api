<?php

namespace App\Thumbnails;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Private R2 bucket access. Keys carry no user id, because signed URLs also appear on public share pages.
 */
class ThumbnailStore
{
    public function put(Thumbnail $thumbnail): string
    {
        $key = 'user-thumbnails/'.Str::uuid().'.'.$thumbnail->extension;
        $this->disk()->put($key, $thumbnail->bytes, ['ContentType' => 'image/'.$thumbnail->extension]);

        return $key;
    }

    /**
     * Best effort: a leftover file must not fail a request whose data is already settled.
     */
    public function delete(?string $key): void
    {
        if ($key === null) {
            return;
        }

        try {
            $this->disk()->delete($key);
        } catch (Throwable $e) {
            Log::warning('Orphaned thumbnail left in storage', ['key' => $key, 'reason' => $e->getMessage()]);
        }
    }

    public function url(?string $key, int $minutes): ?string
    {
        return $key === null ? null : $this->disk()->temporaryUrl($key, now()->addMinutes($minutes));
    }

    private function disk(): Filesystem
    {
        return Storage::disk('r2');
    }
}
