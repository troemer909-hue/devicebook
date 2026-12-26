<?php

namespace App\Http\Requests\Records;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InstallationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $req = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'installed_on' => [$req, 'date_format:Y-m-d', 'before_or_equal:today'],
            'performed_by' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}
