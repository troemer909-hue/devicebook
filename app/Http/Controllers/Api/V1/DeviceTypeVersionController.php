<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\DeviceTypeManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\DeviceTypeVersionRequest;
use App\Http\Requests\Catalog\FieldGroupRequest;
use App\Http\Resources\DeviceTypeVersionResource;
use App\Models\DeviceTypeVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DeviceTypeVersionController extends Controller
{
    public function show(DeviceTypeVersion $version): DeviceTypeVersionResource
    {
        $this->authorize('view', $version);

        return new DeviceTypeVersionResource($version->load('groups'));
    }

    public function update(DeviceTypeVersionRequest $request, DeviceTypeVersion $version, DeviceTypeManager $types): DeviceTypeVersionResource
    {
        $this->authorize('update', $version);

        return new DeviceTypeVersionResource($types->updateVersion($version, $request->validated())->load('groups'));
    }

    public function destroy(DeviceTypeVersion $version, DeviceTypeManager $types): Response
    {
        $this->authorize('delete', $version);
        $types->deleteVersion($version);

        return response()->noContent();
    }

    public function approve(Request $request, DeviceTypeVersion $version, DeviceTypeManager $types): DeviceTypeVersionResource
    {
        $this->authorize('approve', $version);

        return new DeviceTypeVersionResource($types->approve($version, $request->user())->load('groups'));
    }

    public function withdraw(DeviceTypeVersion $version, DeviceTypeManager $types): DeviceTypeVersionResource
    {
        $this->authorize('approve', $version);

        return new DeviceTypeVersionResource($types->withdraw($version)->load('groups'));
    }

    public function storeGroup(FieldGroupRequest $request, DeviceTypeVersion $version, DeviceTypeManager $types): JsonResponse
    {
        $this->authorize('update', $version);
        $group = $types->addGroup($version, $request->validated());

        return response()->json(['data' => ['id' => $group->id, 'name' => $group->name, 'sort_order' => $group->sort_order, 'content_language' => $group->contentLanguage()->value]], 201);
    }
}
