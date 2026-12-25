<?php

namespace App\Http\Requests\Audit;

use App\Audit\AuditEvent;
use App\Audit\AuditEventType;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class AuditEventFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', AuditEvent::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'actor' => ['nullable', 'string', 'max:190'],
            'event' => ['nullable', Rule::in(array_map(fn ($c) => $c->value, AuditEventType::cases()))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'subject_type' => ['nullable', 'string', 'max:120'],
            'subject_id' => ['nullable', 'string', 'max:64'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /** Gefilterte Abfrage (Mandanten- und Organisationsbegrenzung kommt aus dem AuditScope). */
    public function eventsQuery(): Builder
    {
        $v = $this->validated();

        return AuditEvent::query()
            ->when($v['actor'] ?? null, fn ($q, $a) => $q->where('actor', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $a).'%'))
            ->when($v['event'] ?? null, fn ($q, $e) => $q->where('event', $e))
            ->when($v['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($v['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d)->endOfDay()))
            ->when($v['subject_type'] ?? null, fn ($q, $t) => $q->where('subject_type', $t))
            ->when($v['subject_id'] ?? null, fn ($q, $i) => $q->where('subject_id', $i))
            ->orderByDesc('id');
    }
}
