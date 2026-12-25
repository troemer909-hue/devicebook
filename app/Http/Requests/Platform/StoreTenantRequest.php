<?php

namespace App\Http\Requests\Platform;

use App\Enums\Locale;
use App\Enums\OperatingMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Berechtigung: Route und Policy im Controller
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:60', 'alpha_dash:ascii', Rule::unique('tenants', 'slug')],
            'default_locale' => ['nullable', Rule::enum(Locale::class)],
            'country' => ['nullable', 'in:DE'],
            'operating_mode' => ['nullable', Rule::enum(OperatingMode::class)],
            'plan' => ['nullable', 'string', Rule::in(array_keys((array) config('licenses.plans')))],
            'license_starts_at' => ['nullable', 'date'],
            'license_expires_at' => ['nullable', 'date', 'after:license_starts_at'],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
        ];
    }

    public function attributes(): array
    {
        return ['plan' => __('tenants.attribute_plan'), 'admin_name' => __('validation.attributes.name'), 'admin_email' => __('validation.attributes.email')];
    }
}
