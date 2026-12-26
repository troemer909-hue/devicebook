<?php

namespace App\Http\Requests\Documents;

use App\Enums\Locale;
use App\Enums\Visibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Neues Dokument zu einem Gerät (Mehrteil-Upload). Dateityp und Größe prüft der ContentInspector am Inhalt. */
class DocumentStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'device_id' => ['required', 'uuid'],
            'file' => ['required', 'file'],
            'title' => ['required', 'string', 'max:200'],
            'document_type' => ['required', Rule::in((array) config('documents.types'))],
            'visibility' => ['sometimes', Rule::enum(Visibility::class)],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
            'note' => ['nullable', 'string', 'max:300'],
            'record_type' => ['nullable', Rule::in(['installation', 'training']), 'required_with:record_id'],
            'record_id' => ['nullable', 'uuid', 'required_with:record_type'],
        ];
    }
}
