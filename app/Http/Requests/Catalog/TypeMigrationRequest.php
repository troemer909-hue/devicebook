<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TypeMigrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::in(['dry_run', 'execute'])],
            'device_ids' => ['nullable', 'array', 'max:5000'],
            'device_ids.*' => ['uuid', 'distinct'],
        ];
    }
}
