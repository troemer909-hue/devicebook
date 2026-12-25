<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class MfaCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Zugriff regelt die angefangene Anmeldung bzw. die Sitzung (siehe MfaController)
    }

    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:32']];
    }
}
