<?php

namespace App\Http\Requests\Service;

use Illuminate\Foundation\Http\FormRequest;

class WorkOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['performed_on' => ['required', 'date_format:Y-m-d'], 'work_done' => ['required', 'string', 'max:5000'], 'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:10000']];
    }
}
