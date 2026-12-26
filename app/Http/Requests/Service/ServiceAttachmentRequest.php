<?php

namespace App\Http\Requests\Service;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['file' => ['required', 'file'], 'message_id' => ['nullable', 'uuid'], 'visibility' => ['nullable', Rule::in(['customer', 'internal'])]];
    }
}
