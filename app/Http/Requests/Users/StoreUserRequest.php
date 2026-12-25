<?php

namespace App\Http\Requests\Users;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
            'locale' => ['nullable', Rule::enum(Locale::class)],
            'role' => ['required', 'string', 'max:64'],
            'scope' => ['required', Rule::in(['all', 'assigned'])],
            'organization_ids' => ['present', 'array', 'max:500'],
            'organization_ids.*' => ['uuid', 'distinct'],
        ];
    }

    public function attributes(): array
    {
        return ['role' => __('users.attribute_role'), 'organization_ids' => __('organizations.attribute_ids')];
    }
}
