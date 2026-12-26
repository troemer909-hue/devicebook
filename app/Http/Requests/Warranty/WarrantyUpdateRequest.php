<?php

namespace App\Http\Requests\Warranty;

use Illuminate\Foundation\Http\FormRequest;

class WarrantyUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['provider' => ['nullable', 'string', 'max:200'], 'warn_days' => ['nullable', 'integer', 'min:0', 'max:730'], 'terms' => ['nullable', 'string', 'max:5000'], 'note' => ['nullable', 'string', 'max:2000']];
    }
}
