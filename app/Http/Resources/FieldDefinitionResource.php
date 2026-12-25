<?php

namespace App\Http\Resources;

use App\Models\FieldDefinition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FieldDefinition */
class FieldDefinitionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'field_group_id' => $this->field_group_id,
            'key' => $this->key,
            'type' => $this->type->value,
            'label' => $this->label,
            'description' => $this->description,
            'unit' => $this->unit,
            'required' => $this->required,
            'searchable' => $this->searchable,
            'filterable' => $this->filterable,
            'visibility' => $this->visibility->value,
            'sort_order' => $this->sort_order,
            'options' => $this->options,
            'rules' => $this->rules,
            'link_device_type_id' => $this->link_device_type_id,
            'content_language' => $this->contentLanguage()->value,
        ];
    }
}
