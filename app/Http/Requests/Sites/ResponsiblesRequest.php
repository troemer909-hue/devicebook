<?php

namespace App\Http\Requests\Sites;

use Illuminate\Foundation\Http\FormRequest;

class ResponsiblesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['user_ids' => ['present', 'array', 'max:100'], 'user_ids.*' => ['uuid', 'distinct']];
    }

    public function attributes(): array
    {
        return ['user_ids' => __('sites.attribute_responsibles')];
    }
}
