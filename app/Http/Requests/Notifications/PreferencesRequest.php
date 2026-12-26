<?php

namespace App\Http\Requests\Notifications;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array', 'min:1', 'max:20'],
            'preferences.*.category' => ['required', Rule::in(config('notifications.categories'))],
            'preferences.*.channel' => ['required', Rule::in(config('notifications.channels'))],
            'preferences.*.enabled' => ['required', 'boolean'],
            'preferences.*.frequency' => ['nullable', Rule::in(['immediate', 'daily'])],
        ];
    }
}
