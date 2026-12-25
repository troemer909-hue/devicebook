<?php

namespace App\Http\Requests\Devices;

use Illuminate\Foundation\Http\FormRequest;

/** Komponente anbauen bzw. tauschen. */
class ComponentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'child_device_id' => ['required', 'uuid'], 'label' => ['nullable', 'string', 'max:120'],
            'reason' => [str_ends_with($this->path(), '/swap') ? 'required' : 'nullable', 'string', 'max:1000'],
        ];
    }
}
