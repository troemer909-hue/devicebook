<?php

namespace App\Http\Requests\Sites;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Anlegen und Ändern eines Standorts. Der Kunde (organization_id) wird nur beim Anlegen gesetzt. */
class SiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $r = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'organization_id' => $this->isMethod('POST') ? ['required', 'uuid'] : ['prohibited'],
            'name' => [$r, 'string', 'max:160'],
            'code' => ['nullable', 'string', 'max:30'],
            'street' => ['nullable', 'string', 'max:160'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:120'],
            'country' => ['sometimes', 'string', Rule::in((array) config('tenant.countries'))],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
            'holiday_calendar' => ['nullable', 'string', Rule::in((array) config('tenant.holiday_calendars'))],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}
