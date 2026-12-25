<?php

namespace App\Http\Requests\Devices;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Etikettenauftrag; ohne Angaben gelten die Mandanteneinstellungen. */
class LabelBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'device_ids' => [$this->route('device') ? 'prohibited' : 'required', 'array', 'min:1'],
            'device_ids.*' => ['uuid'],
            'mode' => ['nullable', Rule::in(['new_only', 'reissue'])],
            'layout' => ['nullable', Rule::in(array_keys((array) config('labels.layouts')))],
            'show_name' => ['nullable', 'boolean'], 'show_serial' => ['nullable', 'boolean'], 'show_site' => ['nullable', 'boolean'],
            'footer' => ['nullable', 'string', 'max:80'],
        ];
    }
}
