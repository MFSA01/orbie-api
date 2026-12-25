<?php

namespace App\Http\Controllers;

use App\Http\Resources\SharedDesignResource;
use App\Models\SavedDesign;
use Illuminate\Http\JsonResponse;

class SharedDesignController extends Controller
{
    public function __invoke(string $shareCode): JsonResponse
    {
        $design = SavedDesign::where('share_code', $shareCode)->where('is_public_share', true)->firstOrFail();

        // Not cacheable, so revoking a link takes effect immediately.
        return (new SharedDesignResource($design))->response()->header('Cache-Control', 'no-store');
    }
}
