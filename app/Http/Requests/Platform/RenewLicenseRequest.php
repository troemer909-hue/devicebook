<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

class RenewLicenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // null = unbefristet
        return ['expires_at' => ['present', 'nullable', 'date', 'after:now']];
    }
}
