<?php

namespace App\Http\Requests\Checklists;

use App\Enums\ChecklistItemType;
use App\Models\Checklist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChecklistRequest extends FormRequest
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
            'device_type_id' => $create ? ['required', 'uuid'] : ['prohibited'],
            'device_model_id' => $create ? ['nullable', 'uuid'] : ['prohibited'],
            'kind' => [$req, Rule::in(Checklist::KINDS)],
            'name' => [$req, 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            ...($create ? ['items' => ['nullable', 'array', 'max:200']] + $this->itemRules('items.*') : []),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function itemRules(string $p): array
    {
        return [
            "$p.key" => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,59}$/'],
            "$p.type" => ['required', Rule::enum(ChecklistItemType::class)],
            "$p.label" => ['required', 'string', 'max:240'],
            "$p.help_text" => ['nullable', 'string', 'max:2000'],
            "$p.required" => ['nullable', 'boolean'],
            "$p.unit" => ['nullable', 'string', 'max:30'],
            "$p.target_nominal" => ['nullable', 'numeric'],
            "$p.target_min" => ['nullable', 'numeric'],
            "$p.target_max" => ['nullable', 'numeric'],
            "$p.source_kind" => ['nullable', 'string', 'max:20'],
            "$p.source_text" => ['nullable', 'string', 'max:1000'],
        ];
    }
}
