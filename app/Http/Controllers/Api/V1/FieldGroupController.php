<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\DeviceTypeManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\FieldGroupRequest;
use App\Models\FieldGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class FieldGroupController extends Controller
{
    public function update(FieldGroupRequest $request, FieldGroup $group, DeviceTypeManager $types): JsonResponse
    {
        $this->authorize('update', $group);
        $group = $types->updateGroup($group, $request->validated());

        return response()->json(['data' => ['id' => $group->id, 'name' => $group->name, 'sort_order' => $group->sort_order, 'content_language' => $group->contentLanguage()->value]]);
    }

    public function destroy(FieldGroup $group, DeviceTypeManager $types): Response
    {
        $this->authorize('delete', $group);
        $types->deleteGroup($group);

        return response()->noContent();
    }
}
