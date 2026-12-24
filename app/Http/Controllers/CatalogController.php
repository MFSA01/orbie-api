<?php

namespace App\Http\Controllers;

use App\Catalog\ActiveCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function __construct(private readonly ActiveCatalog $catalog) {}

    public function active(Request $request): JsonResponse
    {
        return $this->cacheable($request, $this->catalog->all());
    }

    public function product(Request $request, string $productId): JsonResponse
    {
        return $this->cacheable($request, $this->catalog->product($productId) ?? abort(404));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function cacheable(Request $request, array $data): JsonResponse
    {
        $response = new JsonResponse(['data' => $data]);
        $response->setEtag(hash('sha256', $response->getContent()))->setPublic()->setMaxAge(config('catalog.cache_ttl'));
        $response->isNotModified($request);

        return $response;
    }
}
