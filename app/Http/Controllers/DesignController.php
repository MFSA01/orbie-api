<?php

namespace App\Http\Controllers;

use App\Designs\DesignDraftParser;
use App\Designs\DesignWriter;
use App\Designs\RevisionToken;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Resources\DesignResource;
use App\Support\RawJson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Every lookup goes through the owner's relation, so other people's designs are a plain 404.
 */
class DesignController extends Controller
{
    public function __construct(
        private readonly DesignDraftParser $parser,
        private readonly DesignWriter $writer,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return DesignResource::collection(
            $request->user()->savedDesigns()->orderByDesc('updated_at')->orderByDesc('id')->get(),
        );
    }

    public function store(Request $request): JsonResponse
    {
        $design = $this->writer->create($request->user(), $this->parser->parse(RawJson::body($request)));

        return (new DesignResource($design))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): DesignResource
    {
        $design = $request->user()->savedDesigns()->findOrFail($id);
        $body = RawJson::body($request);
        $revision = RevisionToken::from($request, $body) ?? throw new ApiException(ErrorCode::RevisionRequired);

        // Fails early for stale clients; DesignWriter::update() makes the binding check.
        $this->writer->assertRevision($design, $revision);

        return new DesignResource($this->writer->update($design, $revision, $this->parser->parse($body)));
    }

    public function destroy(Request $request, string $id): Response
    {
        $design = $request->user()->savedDesigns()->findOrFail($id);
        $this->writer->delete($design, RevisionToken::from($request, RawJson::optionalBody($request)));

        return response()->noContent();
    }
}
