<?php

namespace App\Http\Requests\Platform;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'default_locale' => ['sometimes', 'required', Rule::enum(Locale::class)],
        ];
    }
}
