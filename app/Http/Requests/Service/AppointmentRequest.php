<?php

namespace App\Http\Requests\Service;

use Illuminate\Foundation\Http\FormRequest;

class AppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'starts_at' => [$create ? 'required' : 'sometimes', 'date'], 'ends_at' => [$create ? 'required' : 'sometimes', 'date'],
            'technician_id' => ['nullable', 'uuid'], 'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
