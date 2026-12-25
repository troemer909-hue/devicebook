<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\ModelManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ModelDocumentRequest;
use App\Http\Requests\Catalog\ModelRevisionRequest;
use App\Http\Resources\ModelDocumentResource;
use App\Http\Resources\ModelRevisionResource;
use App\Models\ModelRevision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ModelRevisionController extends Controller
{
    public function show(ModelRevision $revision): ModelRevisionResource
    {
        $this->authorize('view', $revision);

        return new ModelRevisionResource($revision->load('documents'));
    }

    public function update(ModelRevisionRequest $request, ModelRevision $revision, ModelManager $models): ModelRevisionResource
    {
        $this->authorize('update', $revision);

        return new ModelRevisionResource($models->updateRevision($revision, $request->validated())->load('documents'));
    }

    public function destroy(ModelRevision $revision, ModelManager $models): Response
    {
        $this->authorize('delete', $revision);
        $models->deleteRevision($revision);

        return response()->noContent();
    }

    public function approve(Request $request, ModelRevision $revision, ModelManager $models): ModelRevisionResource
    {
        $this->authorize('approve', $revision);

        return new ModelRevisionResource($models->approve($revision, $request->user())->load('documents'));
    }

    public function withdraw(ModelRevision $revision, ModelManager $models): ModelRevisionResource
    {
        $this->authorize('approve', $revision);

        return new ModelRevisionResource($models->withdraw($revision)->load('documents'));
    }

    public function storeDocument(ModelDocumentRequest $request, ModelRevision $revision, ModelManager $models): JsonResponse
    {
        $this->authorize('update', $revision);

        return (new ModelDocumentResource($models->addDocument($revision, $request->validated())))->response()->setStatusCode(201);
    }
}
