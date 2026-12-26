<?php

namespace App\Http\Requests\Service;

use App\Service\ServiceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceTransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(ServiceStatus::class)], 'reason' => ['nullable', 'string', 'max:2000']];
    }
}
