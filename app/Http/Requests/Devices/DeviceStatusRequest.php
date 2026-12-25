<?php

namespace App\Http\Requests\Devices;

use App\Enums\OperatingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Status setzen (Aktiv, Störung, Unklar) – immer mit Begründung. */
class DeviceStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::in([OperatingStatus::Active->value, OperatingStatus::Fault->value, OperatingStatus::Unclear->value])], 'reason' => ['required', 'string', 'max:1000']];
    }
}
