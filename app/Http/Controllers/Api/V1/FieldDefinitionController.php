<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\DeviceTypeManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\FieldDefinitionRequest;
use App\Http\Resources\FieldDefinitionResource;
use App\Models\FieldDefinition;
use Illuminate\Http\Response;

class FieldDefinitionController extends Controller
{
    public function update(FieldDefinitionRequest $request, FieldDefinition $field, DeviceTypeManager $types): FieldDefinitionResource
    {
        $this->authorize('update', $field);

        return new FieldDefinitionResource($types->updateField($field, $request->validated()));
    }

    public function destroy(FieldDefinition $field, DeviceTypeManager $types): Response
    {
        $this->authorize('delete', $field);
        $types->deleteField($field);

        return response()->noContent();
    }
}
