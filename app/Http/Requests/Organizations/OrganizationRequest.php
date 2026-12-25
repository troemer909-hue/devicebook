<?php

namespace App\Http\Requests\Organizations;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Anlegen und Ändern einer Kundenorganisation. Name und Sprache werden in der Eingabesprache gespeichert. */
class OrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Policy im Controller
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:160'],
            'default_locale' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}
