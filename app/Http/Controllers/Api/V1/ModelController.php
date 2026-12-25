<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CatalogManager;
use App\Actions\Catalog\ModelManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\DeviceModelRequest;
use App\Http\Requests\Catalog\ModelVariantRequest;
use App\Http\Resources\DeviceModelResource;
use App\Http\Resources\ModelRevisionResource;
use App\Models\DeviceModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ModelController extends Controller
{
    public function index(Request $request, CatalogManager $catalog): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DeviceModel::class);
        $query = $catalog->visible(DeviceModel::class)->with(['variants', 'revisions'])->orderBy('name');
        foreach (['manufacturer_id', 'device_type_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->query($filter));
            }
        }
        if ($request->filled('q')) {
            $query->where('name', 'like', '%'.addcslashes((string) $request->query('q'), '%_\\').'%');
        }

        return DeviceModelResource::collection($query->get());
    }

    public function show(DeviceModel $model): DeviceModelResource
    {
        $this->authorize('view', $model);

        return new DeviceModelResource($model->load(['variants', 'revisions']));
    }

    public function store(DeviceModelRequest $request, ModelManager $models): JsonResponse
    {
        $this->authorize('create', DeviceModel::class);

        return (new DeviceModelResource($models->create($request->validated())->load(['variants', 'revisions'])))->response()->setStatusCode(201);
    }

    public function update(DeviceModelRequest $request, DeviceModel $model, ModelManager $models): DeviceModelResource
    {
        $this->authorize('update', $model);

        return new DeviceModelResource($models->update($model, $request->validated())->load(['variants', 'revisions']));
    }

    public function destroy(DeviceModel $model, ModelManager $models): Response
    {
        $this->authorize('delete', $model);
        $models->delete($model);

        return response()->noContent();
    }

    public function copy(DeviceModel $model, ModelManager $models): JsonResponse
    {
        $this->authorize('copy', $model);

        return (new DeviceModelResource($models->copy($model)->load(['variants', 'revisions'])))->response()->setStatusCode(201);
    }

    public function deriveRevision(DeviceModel $model, ModelManager $models): JsonResponse
    {
        $this->authorize('derive', $model);

        return (new ModelRevisionResource($models->deriveRevision($model)->load('documents')))->response()->setStatusCode(201);
    }

    public function storeVariant(ModelVariantRequest $request, DeviceModel $model, ModelManager $models): JsonResponse
    {
        $this->authorize('update', $model);
        $v = $models->addVariant($model, $request->validated());

        return response()->json(['data' => ['id' => $v->id, 'name' => $v->name, 'article_number' => $v->article_number, 'notes' => $v->notes]], 201);
    }
}
