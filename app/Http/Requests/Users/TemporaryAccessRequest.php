<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TemporaryAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'organization_id' => ['required', 'uuid'], 'name' => ['required', 'string', 'max:160'], 'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
            'locale' => ['nullable', Rule::in(['de', 'en', 'ru', 'tr'])], 'expires_at' => ['required', 'date'], 'purpose' => ['nullable', 'string', 'max:200'],
        ];
    }
}
