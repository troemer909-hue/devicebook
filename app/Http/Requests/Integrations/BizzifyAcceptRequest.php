<?php

namespace App\Http\Requests\Integrations;

use Illuminate\Foundation\Http\FormRequest;

class BizzifyAcceptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['suggestion_id' => ['required', 'uuid'], 'organization_id' => ['required', 'uuid'], 'device_type_id' => ['required', 'uuid'], 'site_id' => ['nullable', 'uuid'], 'room_id' => ['nullable', 'uuid'], 'department_id' => ['nullable', 'uuid'], 'name' => ['nullable', 'string', 'max:200'], 'commissioned_on' => ['nullable', 'date_format:Y-m-d']];
    }
}
