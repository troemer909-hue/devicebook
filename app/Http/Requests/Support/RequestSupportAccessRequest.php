<?php

namespace App\Http\Requests\Support;

use Illuminate\Foundation\Http\FormRequest;

class RequestSupportAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'ticket' => ['nullable', 'string', 'max:120'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
        ];
    }
}
