<?php

namespace App\Http\Requests\Records;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TrainingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $req = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'trained_on' => [$req, 'date_format:Y-m-d', 'before_or_equal:today'],
            'topic' => [$req, 'string', 'max:200'],
            'trainer_name' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
            'participants' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'array', 'min:1', 'max:50'],
            'participants.*.name' => ['required', 'string', 'max:160'],
            'participants.*.role' => ['nullable', 'string', 'max:120'],
        ];
    }
}
