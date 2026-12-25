<?php

namespace App\Http\Requests\Devices;

use Illuminate\Foundation\Http\FormRequest;

/** Absichtlich ohne Formatprüfung: Ein ungültiges Token liefert dieselbe neutrale Antwort wie ein unbekanntes. */
class QrResolveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['token' => ['nullable', 'string', 'max:200']];
    }
}
