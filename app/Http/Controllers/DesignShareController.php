<?php

namespace App\Http\Controllers;

use App\Designs\ShareCodeGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Sharing is not an edit: it leaves the revision token and updated_at alone.
 */
class DesignShareController extends Controller
{
    public function store(Request $request, string $id, ShareCodeGenerator $codes): JsonResponse
    {
        $code = DB::transaction(function () use ($request, $id, $codes): string {
            // The lock keeps two parallel requests from handing out different codes.
            $design = $request->user()->savedDesigns()->lockForUpdate()->findOrFail($id);
            $design->timestamps = false;
            $design->share_code ??= $codes->generate();
            $design->is_public_share = true;
            $design->save();

            return $design->share_code;
        });

        return response()->json([
            'shareCode' => $code,
            'shareUrl' => config('orbie.frontend_url').'/design/'.$code,
        ]);
    }

    public function destroy(Request $request, string $id): Response
    {
        $design = $request->user()->savedDesigns()->findOrFail($id);
        $design->timestamps = false;
        $design->is_public_share = false;
        $design->save();

        return response()->noContent();
    }
}
