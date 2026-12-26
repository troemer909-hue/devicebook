<?php

namespace App\Http\Requests\Reports;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'report_type' => ['required', 'string', Rule::in(array_keys((array) config('reports.types')))],
            'subject_id' => ['nullable', 'uuid'],
            'locale' => ['nullable', Rule::enum(Locale::class)],
            'visibility' => ['nullable', Rule::in(['internal', 'customer_visible'])],
        ];
    }
}
