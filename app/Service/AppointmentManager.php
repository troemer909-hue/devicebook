<?php

namespace App\Service;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Events\ServiceAppointmentChanged;
use App\Models\Appointment;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Termine im Service (DB-084): Vorschlag durch den Service, Bestätigung durch Kunde oder Service, Verschieben und Absagen.
 * Doppelbuchungen eines Technikers werden gemeldet (`conflicts`), nicht verhindert: die Disposition entscheidet.
 */
class AppointmentManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  starts_at, ends_at, technician_id?, note?
     * @return array{0: Appointment, 1: Collection<int, Appointment>}
     */
    public function propose(User $user, ServiceRequest $request, array $data): array
    {
        $this->assertOpen($request);
        $technician = $data['technician_id'] ?? $request->assignee_id;
        $this->assertTechnician($request, $technician);
        [$start, $end] = $this->range($data);

        $appointment = DB::transaction(function () use ($user, $request, $data, $technician, $start, $end) {
            $a = Appointment::query()->create([
                'tenant_id' => $request->tenant_id, 'organization_id' => $request->organization_id, 'service_request_id' => $request->id, 'device_id' => $request->device_id,
                'technician_id' => $technician, 'starts_at' => $start, 'ends_at' => $end, 'status' => 'proposed', 'note' => $data['note'] ?? null, 'proposed_by' => $user->id,
                'content_language' => $user->locale ?? 'de',
            ]);
            $this->audit->record(AuditEventType::ServiceAppointment, $request, ['appointment' => $a->id, 'change' => 'proposed'], $user);

            return $a;
        });
        ServiceAppointmentChanged::dispatch($request->tenant_id, $request->id, $appointment->id, 'proposed', $user->id);

        return [$appointment, $this->conflicts($appointment)];
    }

    /**
     * @param  array<string, mixed>  $data  starts_at?, ends_at?, technician_id?, note?
     * @return array{0: Appointment, 1: Collection<int, Appointment>}
     */
    public function reschedule(User $user, Appointment $appointment, array $data): array
    {
        $request = $this->request($appointment);
        $this->assertOpen($request);
        if ($appointment->status === 'cancelled') {
            throw ValidationException::withMessages(['status' => __('service.appointment_cancelled')]);
        }
        $technician = array_key_exists('technician_id', $data) ? $data['technician_id'] : $appointment->technician_id;
        $this->assertTechnician($request, $technician);
        [$start, $end] = $this->range($data + ['starts_at' => $appointment->starts_at, 'ends_at' => $appointment->ends_at]);

        DB::transaction(function () use ($user, $appointment, $request, $data, $technician, $start, $end) {
            // Eine Änderung muss der Betreiber erneut bestätigen
            $appointment->forceFill([
                'technician_id' => $technician, 'starts_at' => $start, 'ends_at' => $end, 'note' => array_key_exists('note', $data) ? $data['note'] : $appointment->note,
                'status' => 'proposed', 'confirmed_by' => null, 'confirmed_at' => null,
            ])->save();
            $this->audit->record(AuditEventType::ServiceAppointment, $request, ['appointment' => $appointment->id, 'change' => 'rescheduled'], $user);
        });
        ServiceAppointmentChanged::dispatch($request->tenant_id, $request->id, $appointment->id, 'rescheduled', $user->id);

        return [$appointment->refresh(), $this->conflicts($appointment)];
    }

    public function confirm(User $user, Appointment $appointment): Appointment
    {
        $request = $this->request($appointment);
        $this->assertOpen($request);
        if ($appointment->status !== 'proposed') {
            throw ValidationException::withMessages(['status' => __('service.appointment_not_proposed')]);
        }
        $appointment->forceFill(['status' => 'confirmed', 'confirmed_by' => $user->id, 'confirmed_at' => now()])->save();
        $this->audit->record(AuditEventType::ServiceAppointment, $request, ['appointment' => $appointment->id, 'change' => 'confirmed'], $user);
        ServiceAppointmentChanged::dispatch($request->tenant_id, $request->id, $appointment->id, 'confirmed', $user->id);

        return $appointment->refresh();
    }

    public function cancel(User $user, Appointment $appointment, string $reason): Appointment
    {
        $request = $this->request($appointment);
        if ($appointment->status === 'cancelled') {
            throw ValidationException::withMessages(['status' => __('service.appointment_cancelled')]);
        }
        $appointment->forceFill(['status' => 'cancelled', 'cancel_reason' => $reason])->save();
        $this->audit->record(AuditEventType::ServiceAppointment, $request, ['appointment' => $appointment->id, 'change' => 'cancelled'], $user);
        ServiceAppointmentChanged::dispatch($request->tenant_id, $request->id, $appointment->id, 'cancelled', $user->id);

        return $appointment->refresh();
    }

    /** Überschneidende, nicht abgesagte Termine desselben Technikers. @return Collection<int, Appointment> */
    public function conflicts(Appointment $appointment): Collection
    {
        if ($appointment->technician_id === null || $appointment->status === 'cancelled') {
            return new Collection;
        }

        return Appointment::query()->where('technician_id', $appointment->technician_id)->where('status', '!=', 'cancelled')->whereKeyNot($appointment->id)
            ->where('starts_at', '<', $appointment->ends_at)->where('ends_at', '>', $appointment->starts_at)->orderBy('starts_at')->get();
    }

    private function request(Appointment $appointment): ServiceRequest
    {
        return ServiceRequest::query()->findOrFail($appointment->service_request_id);
    }

    private function assertOpen(ServiceRequest $request): void
    {
        if (in_array($request->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => __('service.closed')]);
        }
    }

    private function assertTechnician(ServiceRequest $request, ?string $id): void
    {
        if ($id === null) {
            return;
        }
        $u = User::query()->whereKey($id)->where('tenant_id', $request->tenant_id)->first();
        if (! $u || ! $u->hasPermission('service.work')) {
            throw ValidationException::withMessages(['technician_id' => __('service.assignee_unknown')]);
        }
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(array $data): array
    {
        $start = Carbon::parse($data['starts_at'])->utc();
        $end = Carbon::parse($data['ends_at'])->utc();
        if (! $end->greaterThan($start)) {
            throw ValidationException::withMessages(['ends_at' => __('service.appointment_range')]);
        }

        return [$start, $end];
    }
}
