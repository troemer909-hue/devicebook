<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ModelVariantRequest;
use App\Models\ModelVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ModelVariantController extends Controller
{
    public function update(ModelVariantRequest $request, ModelVariant $variant): JsonResponse
    {
        $this->authorize('update', $variant);
        $variant->update($request->validated());

        return response()->json(['data' => ['id' => $variant->id, 'name' => $variant->name, 'article_number' => $variant->article_number, 'notes' => $variant->notes]]);
    }

    public function destroy(ModelVariant $variant): Response
    {
        $this->authorize('delete', $variant);
        $variant->delete();

        return response()->noContent();
    }
}
