<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CatalogManager;
use App\Actions\Catalog\DeviceTypeManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\DeviceTypeRequest;
use App\Http\Resources\DeviceTypeResource;
use App\Http\Resources\DeviceTypeVersionResource;
use App\Models\DeviceType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DeviceTypeController extends Controller
{
    public function index(Request $request, CatalogManager $catalog): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DeviceType::class);
        $query = $catalog->visible(DeviceType::class)->with('versions')->orderBy('name');
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->query('category_id'));
        }

        return DeviceTypeResource::collection($query->get());
    }

    public function show(DeviceType $deviceType): DeviceTypeResource
    {
        $this->authorize('view', $deviceType);

        return new DeviceTypeResource($deviceType->load('versions'));
    }

    public function store(DeviceTypeRequest $request, DeviceTypeManager $types): JsonResponse
    {
        $this->authorize('create', DeviceType::class);

        return (new DeviceTypeResource($types->create($request->validated())->load('versions')))->response()->setStatusCode(201);
    }

    public function update(DeviceTypeRequest $request, DeviceType $deviceType, DeviceTypeManager $types): DeviceTypeResource
    {
        $this->authorize('update', $deviceType);

        return new DeviceTypeResource($types->update($deviceType, $request->validated())->load('versions'));
    }

    public function destroy(DeviceType $deviceType, DeviceTypeManager $types): Response
    {
        $this->authorize('delete', $deviceType);
        $types->delete($deviceType);

        return response()->noContent();
    }

    public function copy(DeviceType $deviceType, DeviceTypeManager $types): JsonResponse
    {
        $this->authorize('copy', $deviceType);

        return (new DeviceTypeResource($types->copy($deviceType)->load('versions')))->response()->setStatusCode(201);
    }

    public function deriveVersion(DeviceType $deviceType, DeviceTypeManager $types): JsonResponse
    {
        $this->authorize('derive', $deviceType);

        return (new DeviceTypeVersionResource($types->deriveVersion($deviceType)->load(['groups', 'fields'])))->response()->setStatusCode(201);
    }
}
