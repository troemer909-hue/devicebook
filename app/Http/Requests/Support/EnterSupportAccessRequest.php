<?php

namespace App\Http\Requests\Support;

use Illuminate\Foundation\Http\FormRequest;

class EnterSupportAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['tenant_id' => ['required', 'uuid'], 'grant_id' => ['required', 'uuid']];
    }
}
