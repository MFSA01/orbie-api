<?php

namespace App\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a customer or artisan for good, together with their designs. Admins are never deleted.
 */
class AccountRemover
{
    public function __construct(private readonly ThumbnailStore $thumbnails) {}

    public function remove(User $user): void
    {
        $thumbnails = DB::transaction(function () use ($user) {
            // Both locks make a parallel save wait, so it cannot leave a design or an image behind.
            $locked = User::whereKey($user->getKey())->whereNot('role', UserRole::Admin)->lockForUpdate()->sole();
            $keys = $locked->savedDesigns()->withTrashed()->lockForUpdate()->pluck('thumbnail_r2_key');

            $locked->tokens()->delete();
            // The foreign key deletes the designs, including the ones the user had already deleted.
            $locked->delete();

            return $keys;
        });

        $thumbnails->each(fn (?string $key) => $this->thumbnails->delete($key));
    }
}
