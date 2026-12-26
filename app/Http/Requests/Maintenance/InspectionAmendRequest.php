<?php

namespace App\Http\Requests\Maintenance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InspectionAmendRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'result' => ['required', Rule::in(['passed', 'passed_with_findings', 'failed'])], 'reason' => ['required', 'string', 'max:1000'], 'results' => ['nullable', 'array'],
            'findings' => ['nullable', 'array', 'max:50'], 'findings.*.severity' => ['required', Rule::in(['minor', 'major', 'critical'])], 'findings.*.description' => ['required', 'string', 'max:2000'],
            'findings.*.follow_up' => ['nullable', 'boolean'], 'findings.*.follow_up_due_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
