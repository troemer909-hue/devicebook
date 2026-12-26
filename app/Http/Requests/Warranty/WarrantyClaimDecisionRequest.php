<?php

namespace App\Http\Requests\Warranty;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WarrantyClaimDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::in(['accepted', 'rejected', 'closed'])], 'decision_note' => ['nullable', 'string', 'max:2000'], 'decided_on' => ['nullable', 'date_format:Y-m-d']];
    }
}
