<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

class ChangeRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['role' => ['required', 'string', 'max:64']];
    }

    public function attributes(): array
    {
        return ['role' => __('users.attribute_role')];
    }
}
