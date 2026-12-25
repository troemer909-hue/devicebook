<?php

namespace App\Http\Requests\Modules;

use Illuminate\Foundation\Http\FormRequest;

class ModuleToggleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Berechtigung: Route (can:settings.manage)
    }

    public function rules(): array
    {
        return ['module' => ['required', 'string', 'max:60']];
    }

    public function attributes(): array
    {
        return ['module' => __('modules.attribute')];
    }
}
