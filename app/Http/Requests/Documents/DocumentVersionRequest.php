<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;

/** Neue Fassung eines vorhandenen Dokuments. */
class DocumentVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['document_id' => ['required', 'uuid'], 'file' => ['required', 'file'], 'note' => ['nullable', 'string', 'max:300']];
    }
}
