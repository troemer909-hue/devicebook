<?php

namespace App\Actions\Devices;

use App\Enums\FieldType;
use App\Events\CounterReadingRecorded;
use App\Models\CounterReading;
use App\Models\Device;
use App\Models\FieldDefinition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manuelle Zählerstände (Konzept 6.3). Plausibilität: Der Wert darf gegenüber dem vorherigen Stand (nach Ablesedatum) nicht sinken und den
 * nachfolgenden nicht übersteigen. Ein bewusst abweichender Wert ist nur als Berichtigung mit Begründung zulässig und wird markiert.
 * Nach dem Speichern wird CounterReadingRecorded ausgelöst (Fristneuberechnung).
 */
class CounterManager
{
    /** @param  array<string, mixed>  $data */
    public function record(User $user, Device $device, array $data): CounterReading
    {
        if ($device->isDecommissioned()) {
            throw ValidationException::withMessages(['device' => __('devices.decommissioned')]);
        }
        $key = (string) $data['counter_key'];
        $this->assertCounter($device, $key);
        $value = round((float) $data['value'], 2);
        $correction = (bool) ($data['is_correction'] ?? false);
        if ($correction && trim((string) ($data['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => __('counters.correction_needs_note')]);
        }
        $date = (string) $data['read_on'];

        return DB::transaction(function () use ($user, $device, $key, $value, $date, $correction, $data) {
            if (! $correction) {
                $this->assertPlausible($device, $key, $value, $date);
            }
            $reading = CounterReading::query()->create([
                'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'counter_key' => $key, 'value' => $value, 'read_on' => $date,
                'source' => $data['source'] ?? 'manual', 'is_correction' => $correction, 'note' => $data['note'] ?? null, 'content_language' => $data['content_language'] ?? $user->locale->value, 'created_by' => $user->id,
            ]);
            CounterReadingRecorded::dispatch($reading);

            return $reading;
        });
    }

    /**
     * Aktueller Stand je Zähler: der Eintrag mit dem jüngsten Ablesedatum (bei gleichem Datum der zuletzt erfasste).
     *
     * @return array<int, CounterReading>
     */
    public function current(Device $device): array
    {
        return CounterReading::query()->where('device_id', $device->id)->orderByDesc('read_on')->orderByDesc('created_at')->get()->unique('counter_key')->values()->all();
    }

    private function assertPlausible(Device $device, string $key, float $value, string $date): void
    {
        $base = CounterReading::query()->where('device_id', $device->id)->where('counter_key', $key);
        $previous = (clone $base)->where('read_on', '<=', $date)->orderByDesc('read_on')->orderByDesc('created_at')->first();
        $next = (clone $base)->where('read_on', '>', $date)->orderBy('read_on')->orderBy('created_at')->first();
        if ($previous && $value < $previous->value) {
            throw ValidationException::withMessages(['value' => __('counters.decreasing', ['value' => $previous->value, 'date' => $previous->read_on->format('d.m.Y')])]);
        }
        if ($next && $value > $next->value) {
            throw ValidationException::withMessages(['value' => __('counters.exceeds_next', ['value' => $next->value, 'date' => $next->read_on->format('d.m.Y')])]);
        }
    }

    /** Zähler müssen ein numerisches Feld des Gerätetyps sein. */
    private function assertCounter(Device $device, string $key): void
    {
        $ok = FieldDefinition::query()->where('device_type_version_id', $device->device_type_version_id)->where('key', $key)->whereIn('type', [FieldType::Integer->value, FieldType::Decimal->value])->exists();
        if (! $ok) {
            throw ValidationException::withMessages(['counter_key' => __('counters.unknown_counter')]);
        }
    }
}
