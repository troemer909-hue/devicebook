<?php

namespace App\Http\Requests\Exports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Gerätelisten-Export: Spaltenauswahl und dieselben Filter wie die Geräteliste. */
class ExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'columns' => ['required', 'array', 'min:1', 'max:60'], 'columns.*' => ['string', 'max:80'],
            'filters' => ['nullable', 'array'],
            'filters.q' => ['nullable', 'string', 'max:200'],
            'filters.organization_id' => ['nullable'], 'filters.site_id' => ['nullable'], 'filters.device_type_id' => ['nullable'], 'filters.manufacturer_id' => ['nullable'],
            'filters.operating_status' => ['nullable'], 'filters.incomplete' => ['nullable', 'boolean'],
            'filters.decommissioned' => ['nullable', Rule::in(['exclude', 'include', 'only'])],
            'filters.fields' => ['nullable', 'array'],
        ];
    }
}
