<?php

namespace App\Instruments;

use App\Deadlines\DeadlineCalculator;
use App\Deadlines\DeadlineInput;
use App\Deadlines\DeadlineStatus;
use App\Deadlines\RuleSpec;
use App\DueDates\DueDateStore;
use App\Models\Calibration;
use App\Models\Device;
use App\Models\InstrumentUsage;
use App\Models\MeasuringInstrument;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

/**
 * Messmittel und Kalibrierung (Konzept 11). Die Kalibrierfrist folgt dem Zeitintervall des Messmittels über den DeadlineCalculator; ein
 * Zertifikat darf ein eigenes Ablaufdatum nennen. Wird ein Messmittel mit abgelaufener, fehlender oder durchgefallener Kalibrierung eingesetzt,
 * wird der Einsatz markiert (kein Sperren: das Ergebnis bleibt dokumentiert, der Mangel sichtbar).
 */
class InstrumentManager
{
    public function __construct(private readonly DeadlineCalculator $calculator, private readonly DueDateStore $dueDates) {}

    /** @param  array<string, mixed>  $data */
    public function create(User $user, array $data): MeasuringInstrument
    {
        $this->assertDevice($data['device_id'] ?? null);

        $instrument = MeasuringInstrument::query()->create($data + ['calibration_interval_months' => 12, 'warn_days' => 30, 'content_language' => $user->locale->value])->refresh();
        $this->syncDueDate($instrument);

        return $instrument;
    }

    /** @param  array<string, mixed>  $data */
    public function update(MeasuringInstrument $instrument, array $data): MeasuringInstrument
    {
        if (array_key_exists('device_id', $data)) {
            $this->assertDevice($data['device_id']);
        }
        $instrument->update($data);
        $this->syncDueDate($instrument->refresh());

        return $instrument;
    }

    public function retire(MeasuringInstrument $instrument, string $on): MeasuringInstrument
    {
        if ($instrument->isRetired()) {
            throw ValidationException::withMessages(['id' => __('instruments.already_retired')]);
        }
        $instrument->update(['retired_on' => $on]);
        $this->syncDueDate($instrument->refresh());

        return $instrument;
    }

    /**
     * Kalibrierung erfassen. Ohne Ablaufdatum errechnet sich die Frist aus dem Intervall des Messmittels (Fristberechnung).
     *
     * @param  array<string, mixed>  $data
     */
    public function calibrate(User $user, MeasuringInstrument $instrument, array $data): Calibration
    {
        if ($instrument->isRetired()) {
            throw ValidationException::withMessages(['id' => __('instruments.retired')]);
        }
        $on = (string) $data['calibrated_on'];
        $until = $data['valid_until'] ?? $this->calculator->nextDueDate($this->spec($instrument), new DeadlineInput(now: new DateTimeImmutable($on), lastDoneDate: $on));
        if ($until === null || $until < $on) {
            throw ValidationException::withMessages(['valid_until' => __('instruments.valid_until_before')]);
        }

        $calibration = Calibration::query()->create(['tenant_id' => $instrument->tenant_id, 'measuring_instrument_id' => $instrument->id, 'calibrated_on' => $on, 'valid_until' => $until, 'created_by' => $user->id]
            + array_intersect_key($data, array_flip(['result', 'certificate_number', 'laboratory', 'document_id', 'note'])) + ['content_language' => $user->locale->value]);
        $this->syncDueDate($instrument);

        return $calibration;
    }

    /** Aktuell maßgebliche Kalibrierung (jüngste nach Kalibrierdatum). */
    public function latest(MeasuringInstrument $instrument, ?string $asOf = null): ?Calibration
    {
        return Calibration::query()->where('measuring_instrument_id', $instrument->id)->when($asOf, fn ($q) => $q->where('calibrated_on', '<=', $asOf))
            ->orderByDesc('calibrated_on')->orderByDesc('created_at')->first();
    }

    /**
     * Kalibrierstatus am Stichtag: ok, soon (Frist in Kürze), overdue (abgelaufen oder letzte Kalibrierung durchgefallen) oder not_assessable (nie kalibriert).
     *
     * @return array{status: string, valid_until: ?string, days_remaining: ?int, reason: ?string, calibration_id: ?string}
     */
    public function status(MeasuringInstrument $instrument, ?string $on = null): array
    {
        $day = $on ?? now()->toDateString();
        $cal = $this->latest($instrument, $day);
        if (! $cal) {
            return ['status' => DeadlineStatus::NotAssessable->value, 'valid_until' => null, 'days_remaining' => null, 'reason' => 'none', 'calibration_id' => null];
        }
        $until = $cal->valid_until->toDateString();
        $days = (int) (new DateTimeImmutable($day))->diff(new DateTimeImmutable($until))->format('%r%a');
        $failed = $cal->result === 'failed';
        $status = $failed || $days < 0 ? DeadlineStatus::Overdue : ($days <= $instrument->warn_days ? DeadlineStatus::Soon : DeadlineStatus::Ok);

        return ['status' => $status->value, 'valid_until' => $until, 'days_remaining' => $days, 'reason' => $failed ? 'failed' : ($days < 0 ? 'expired' : null), 'calibration_id' => $cal->id];
    }

    /** Gespeicherten Fristenstatus (due_dates) der Kalibrierung nachführen; ausgemusterte Messmittel haben keine Frist mehr. */
    public function syncDueDate(MeasuringInstrument $instrument): void
    {
        if ($instrument->isRetired()) {
            $this->dueDates->forget('instrument', $instrument->id);

            return;
        }
        $device = $instrument->device_id ? Device::query()->with('site')->find($instrument->device_id) : null;
        $tz = $device?->site?->timezone ?: 'Europe/Berlin';
        $s = $this->status($instrument, CarbonImmutable::now(new DateTimeZone($tz))->format('Y-m-d'));
        $this->dueDates->record('instrument', $instrument, 'calibration', $device?->id, $device?->organization_id, $tz, [
            'status' => $s['status'], 'due_on' => $s['valid_until'], 'days_remaining' => $s['days_remaining'], 'reason' => $s['reason'],
        ]);
    }

    /**
     * Einsatz bei einer Durchführung festhalten und markieren, wenn die Kalibrierung am Einsatztag nicht gültig war.
     *
     * @param  array<int, string>  $instrumentIds
     * @return array<int, InstrumentUsage>
     */
    public function recordUsage(Device $device, string $usableType, string $usableId, string $usedOn, array $instrumentIds): array
    {
        $out = [];
        foreach (array_unique($instrumentIds) as $id) {
            $instrument = MeasuringInstrument::query()->whereKey($id)->first();
            if (! $instrument || $instrument->isRetired()) {
                throw ValidationException::withMessages(['instrument_ids' => __('instruments.unknown')]);
            }
            $s = $this->status($instrument, $usedOn);
            $valid = in_array($s['status'], ['ok', 'soon'], true);
            $out[] = InstrumentUsage::query()->create([
                'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'measuring_instrument_id' => $instrument->id, 'calibration_id' => $s['calibration_id'],
                'usable_type' => $usableType, 'usable_id' => $usableId, 'used_on' => $usedOn, 'calibration_valid' => $valid, 'reason' => $valid ? null : ($s['reason'] ?? 'none'),
            ]);
        }

        return $out;
    }

    private function spec(MeasuringInstrument $instrument): RuleSpec
    {
        return new RuleSpec('time', $instrument->calibration_interval_months, 'months', null, 'last_done', null, null, $instrument->warn_days);
    }

    private function assertDevice(?string $id): void
    {
        // Das Messmittel kann zusätzlich als Gerät geführt werden; das Gerät muss für den Benutzer sichtbar (Mandant) sein.
        if ($id !== null && ! Device::query()->whereKey($id)->exists()) {
            throw ValidationException::withMessages(['device_id' => __('instruments.device_unknown')]);
        }
    }
}
