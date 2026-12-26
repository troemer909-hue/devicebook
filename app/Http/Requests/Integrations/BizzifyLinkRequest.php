<?php

namespace App\Http\Requests\Integrations;

use Illuminate\Foundation\Http\FormRequest;

class BizzifyLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['organization_id' => ['required', 'uuid'], 'external_id' => ['required', 'string', 'max:100']];
    }
}
