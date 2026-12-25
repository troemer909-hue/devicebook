<?php

namespace App\Http\Requests\Sites;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Raum oder Abteilung: nur Name (in der Eingabesprache). */
class NameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:160'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}
