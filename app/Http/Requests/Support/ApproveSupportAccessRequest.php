<?php

namespace App\Http\Requests\Support;

use Illuminate\Foundation\Http\FormRequest;

class ApproveSupportAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Ohne Angabe gilt die angefragte Dauer; der Mandant darf kürzer freigeben
        return ['duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440']];
    }
}
