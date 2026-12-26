<?php

namespace App\Http\Requests\Maintenance;

use Illuminate\Validation\Rule;

class InspectionCompleteRequest extends MaintenanceCompleteRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'result' => ['required', Rule::in(['passed', 'passed_with_findings', 'failed'])],
            'block_device' => ['nullable', 'boolean'],
            'findings' => ['nullable', 'array', 'max:50'],
            'findings.*.severity' => ['required', Rule::in(['minor', 'major', 'critical'])],
            'findings.*.description' => ['required', 'string', 'max:2000'],
            'findings.*.follow_up' => ['nullable', 'boolean'],
            'findings.*.follow_up_due_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
