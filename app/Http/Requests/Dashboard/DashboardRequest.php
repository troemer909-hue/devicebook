<?php

namespace App\Http\Requests\Dashboard;

use App\Dashboard\DashboardService;
use App\Enums\OperatingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'site_id' => ['nullable', 'uuid'], 'manufacturer_id' => ['nullable', 'uuid'], 'device_type_id' => ['nullable', 'uuid'], 'category_id' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::enum(OperatingStatus::class)],
            'mine' => ['nullable', 'boolean'], 'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'deadline_status' => ['nullable', Rule::in(['soon', 'overdue'])],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return array_filter($this->only(DashboardService::FILTERS), fn ($v) => $v !== null && $v !== '');
    }
}
