<?php

namespace App\Http\Requests\Devices;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Anlegen und Ändern eines Geräts. Kunde, Typ, Typversion, Modell und Revision werden nur beim Anlegen gesetzt. */
class DeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $post = $this->isMethod('POST');
        $once = fn (array $rules) => $post ? $rules : ['prohibited'];

        return [
            'organization_id' => $once(['required', 'uuid']),
            'device_type_id' => $once(['required', 'uuid']),
            'device_type_version_id' => $once(['nullable', 'uuid']),
            'device_model_id' => $once(['nullable', 'uuid']),
            'model_revision_id' => $once(['nullable', 'uuid']),
            'manufacturer_id' => $once(['nullable', 'uuid']),
            'name' => [$post ? 'required' : 'sometimes', 'string', 'max:160'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'inventory_number' => ['nullable', 'string', 'max:80'],
            'purchased_on' => ['nullable', 'date_format:Y-m-d'],
            'commissioned_on' => ['nullable', 'date_format:Y-m-d'],
            'site_id' => ['nullable', 'uuid'],
            'room_id' => ['nullable', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'values' => ['sometimes', 'array'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}
