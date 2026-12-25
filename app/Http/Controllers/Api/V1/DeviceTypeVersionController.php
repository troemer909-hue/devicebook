<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\DeviceTypeManager;
use App\Catalog\FieldValidator;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\DeviceTypeVersionRequest;
use App\Http\Requests\Catalog\FieldDefinitionRequest;
use App\Http\Requests\Catalog\FieldGroupRequest;
use App\Http\Requests\Catalog\ValidateValuesRequest;
use App\Http\Resources\DeviceTypeVersionResource;
use App\Http\Resources\FieldDefinitionResource;
use App\Models\DeviceTypeVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DeviceTypeVersionController extends Controller
{
    public function show(DeviceTypeVersion $version): DeviceTypeVersionResource
    {
        $this->authorize('view', $version);

        return new DeviceTypeVersionResource($version->load(['groups', 'fields']));
    }

    public function update(DeviceTypeVersionRequest $request, DeviceTypeVersion $version, DeviceTypeManager $types): DeviceTypeVersionResource
    {
        $this->authorize('update', $version);

        return new DeviceTypeVersionResource($types->updateVersion($version, $request->validated())->load(['groups', 'fields']));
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

        return new DeviceTypeVersionResource($types->approve($version, $request->user())->load(['groups', 'fields']));
    }

    public function withdraw(DeviceTypeVersion $version, DeviceTypeManager $types): DeviceTypeVersionResource
    {
        $this->authorize('approve', $version);

        return new DeviceTypeVersionResource($types->withdraw($version)->load(['groups', 'fields']));
    }

    public function storeGroup(FieldGroupRequest $request, DeviceTypeVersion $version, DeviceTypeManager $types): JsonResponse
    {
        $this->authorize('update', $version);
        $group = $types->addGroup($version, $request->validated());

        return response()->json(['data' => ['id' => $group->id, 'name' => $group->name, 'sort_order' => $group->sort_order, 'content_language' => $group->contentLanguage()->value]], 201);
    }

    public function storeField(FieldDefinitionRequest $request, DeviceTypeVersion $version, DeviceTypeManager $types): JsonResponse
    {
        $this->authorize('update', $version);

        return (new FieldDefinitionResource($types->addField($version, $request->validated())))->response()->setStatusCode(201);
    }

    /** Probelauf: prüft Werte gegen die Felder dieser Version (Vorschau im Designer, Formular); speichert nichts. */
    public function validateValues(ValidateValuesRequest $request, DeviceTypeVersion $version, FieldValidator $validator): JsonResponse
    {
        $this->authorize('view', $version);
        $clean = $validator->validate($version, $request->validated('values'), $request->boolean('enforce_required', true));

        return response()->json(['data' => $clean === [] ? (object) [] : $clean, 'missing_required' => $validator->missingRequired($version, $clean)]);
    }
}
