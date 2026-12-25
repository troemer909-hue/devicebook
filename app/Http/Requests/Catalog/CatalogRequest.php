<?php

namespace App\Http\Requests\Catalog;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Anlegen und Ändern von Katalogeinträgen. Je Art kommen eigene Felder hinzu. */
class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');
        $name = [$create ? 'required' : 'sometimes', 'string', 'max:160'];
        $base = ['name' => $name, 'content_language' => ['nullable', Rule::enum(Locale::class)]];

        return match ($this->segment(4)) { // api/v1/catalog/{art}
            'manufacturers' => $base + ['country' => ['nullable', 'string', 'size:2', 'alpha'], 'website' => ['nullable', 'url:https,http', 'max:255']],
            'brands' => $base + ['manufacturer_id' => $create ? ['required', 'uuid'] : ['prohibited']],
            default => $base + ['parent_id' => ['nullable', 'uuid']],
        };
    }
}
