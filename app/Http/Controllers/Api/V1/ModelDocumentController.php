<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\ModelManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ModelDocumentRequest;
use App\Http\Resources\ModelDocumentResource;
use App\Models\ModelDocument;
use Illuminate\Http\Response;

class ModelDocumentController extends Controller
{
    public function update(ModelDocumentRequest $request, ModelDocument $document, ModelManager $models): ModelDocumentResource
    {
        $this->authorize('update', $document);

        return new ModelDocumentResource($models->updateDocument($document, $request->validated()));
    }

    public function destroy(ModelDocument $document, ModelManager $models): Response
    {
        $this->authorize('delete', $document);
        $models->deleteDocument($document);

        return response()->noContent();
    }
}
