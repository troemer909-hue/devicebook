<?php

namespace App\Http\Requests\Catalog;

use App\Enums\FieldType;
use App\Enums\Locale;
use App\Enums\Visibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FieldDefinitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');
        $req = $create ? 'required' : 'sometimes';

        return [
            'key' => $create ? ['required', 'regex:/^[a-z][a-z0-9_]{0,59}$/'] : ['prohibited'],
            'type' => [$req, Rule::enum(FieldType::class)],
            'label' => [$req, 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'unit' => ['nullable', 'string', 'max:30'],
            'required' => ['sometimes', 'boolean'],
            'searchable' => ['sometimes', 'boolean'],
            'filterable' => ['sometimes', 'boolean'],
            'visibility' => ['sometimes', Rule::enum(Visibility::class)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'field_group_id' => ['nullable', 'uuid'],
            'options' => ['nullable', 'array', 'max:200'],
            'options.*.value' => ['required', 'string', 'max:100'],
            'options.*.label' => ['required', 'string', 'max:160'],
            'rules' => ['nullable', 'array'],
            'rules.min' => ['nullable', 'regex:/^(-?\d+(\.\d+)?|\d{4}-\d{2}-\d{2})$/'], // Zahl oder ISO-Datum, je nach Feldtyp
            'rules.max' => ['nullable', 'regex:/^(-?\d+(\.\d+)?|\d{4}-\d{2}-\d{2})$/'],
            'rules.min_length' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'rules.max_length' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'rules.min_items' => ['nullable', 'integer', 'min:0', 'max:200'],
            'rules.max_items' => ['nullable', 'integer', 'min:1', 'max:200'],
            'rules.decimals' => ['nullable', 'integer', 'min:0', 'max:6'],
            'link_device_type_id' => ['nullable', 'uuid'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}
