<?php

namespace App\Http\Requests\Devices;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LabelSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'layout' => ['required', Rule::in(array_keys((array) config('labels.layouts')))],
            'show_name' => ['required', 'boolean'], 'show_serial' => ['required', 'boolean'], 'show_site' => ['required', 'boolean'],
            'footer' => ['nullable', 'string', 'max:80'],
        ];
    }
}
