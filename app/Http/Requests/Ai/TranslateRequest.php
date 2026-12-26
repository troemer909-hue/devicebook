<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

class TranslateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['source_type' => ['required', 'string', 'max:30'], 'source_id' => ['required', 'uuid'], 'field' => ['required', 'string', 'max:30'], 'target_language' => ['required', 'string', 'size:2']];
    }
}
