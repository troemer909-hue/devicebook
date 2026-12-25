<?php

namespace App\Http\Requests\Catalog;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeviceModelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'name' => [$create ? 'required' : 'sometimes', 'string', 'max:160'],
            'manufacturer_id' => $create ? ['required', 'uuid'] : ['prohibited'],
            'device_type_id' => $create ? ['required', 'uuid'] : ['prohibited'],
            'brand_id' => ['nullable', 'uuid'],
            'article_number' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}
