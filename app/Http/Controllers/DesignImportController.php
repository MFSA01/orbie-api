<?php

namespace App\Http\Controllers;

use App\Designs\LocalDesignImporter;
use App\Exceptions\ApiException;
use App\Http\Resources\DesignResource;
use App\Support\RawJson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DesignImportController extends Controller
{
    public function __invoke(Request $request, LocalDesignImporter $importer): JsonResponse
    {
        $items = RawJson::body($request, RawJson::IMPORT_LIMIT)->items ?? null;

        if (! is_array($items) || $items === [] || count($items) > LocalDesignImporter::MAX_ITEMS) {
            throw ApiException::invalidField('items', 'items harus berisi 1 sampai 5 desain.');
        }

        $report = $importer->import($request->user(), $items);

        return response()->json([
            'imported' => array_map(
                fn (array $item) => [...$item, 'design' => new DesignResource($item['design'])],
                $report['imported'],
            ),
            'rejected' => $report['rejected'],
        ]);
    }
}
