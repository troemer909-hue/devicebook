<?php

namespace App\Http\Requests\Devices;

use Illuminate\Foundation\Http\FormRequest;

/** Sperren, Freigeben, Abbauen: eine Begründung ist Pflicht. */
class ReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000'], 'inspection_task_id' => ['nullable', 'uuid']];
    }
}
