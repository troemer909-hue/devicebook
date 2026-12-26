<?php

namespace App\Http\Requests\Maintenance;

use Illuminate\Foundation\Http\FormRequest;

class MaintenanceTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['planned_for' => ['nullable', 'date_format:Y-m-d'], 'planned_note' => ['nullable', 'string', 'max:1000'], 'assignee_id' => ['nullable', 'uuid']];
    }
}
