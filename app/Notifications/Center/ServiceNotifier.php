<?php

namespace App\Notifications\Center;

use App\Enums\UserStatus;
use App\Events\ServiceAppointmentChanged;
use App\Events\ServiceRequestChanged;
use App\Models\Appointment;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Empfänger und Inhalt der Service-Benachrichtigungen (DB-088). Kunden erfahren nur, was für sie sichtbar ist: interne Antworten gehen nie an den
 * Betreiber. Der Auslöser selbst wird nie benachrichtigt.
 */
class ServiceNotifier
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function request(ServiceRequestChanged $e): void
    {
        $r = ServiceRequest::query()->where('tenant_id', $e->tenantId)->find($e->serviceRequestId);
        if (! $r) {
            return;
        }
        $staff = fn () => User::query()->where('tenant_id', $e->tenantId)->where('status', UserStatus::Active->value)->get()->filter(fn (User $u) => $u->hasPermission('service.manage'));
        $recipients = match ($e->change) {
            'created' => $staff(),
            'assigned' => $this->users([$r->assignee_id]),
            'status' => $this->users([$r->requested_by, $r->assignee_id]),
            'reply' => $e->visibility === 'internal' ? $this->users([$r->assignee_id]) : $this->users([$r->requested_by, $r->assignee_id]),
            default => collect(),
        };
        $params = ['service_request_id' => $r->id, 'reference' => $r->reference(), 'change' => $e->change, 'status' => $e->status ?? $r->status];
        foreach ($recipients->reject(fn (User $u) => $u->id === $e->actorId)->unique('id') as $user) {
            $this->dispatcher->notify($user, 'service.'.$e->change, 'service', 'service:'.$e->change.':'.$r->id.':'.$e->ref, $params, '/service/'.$r->id);
        }
    }

    public function appointment(ServiceAppointmentChanged $e): void
    {
        $a = Appointment::query()->where('tenant_id', $e->tenantId)->find($e->appointmentId);
        $r = $a ? ServiceRequest::query()->find($a->service_request_id) : null;
        if (! $a || ! $r) {
            return;
        }
        $params = ['service_request_id' => $r->id, 'reference' => $r->reference(), 'change' => $e->change, 'starts_at' => $a->starts_at->toIso8601String(), 'ends_at' => $a->ends_at->toIso8601String()];
        foreach ($this->users([$a->technician_id, $r->requested_by])->reject(fn (User $u) => $u->id === $e->actorId)->unique('id') as $user) {
            $this->dispatcher->notify($user, 'appointment.'.$e->change, 'appointment', 'appointment:'.$e->change.':'.$a->id.':'.$a->updated_at->format('YmdHisu'), $params, '/service/'.$r->id);
        }
    }

    /**
     * @param  array<int, ?string>  $ids
     * @return Collection<int, User>
     */
    private function users(array $ids): Collection
    {
        $ids = array_values(array_filter($ids));

        return $ids === [] ? collect() : User::query()->whereIn('id', $ids)->get();
    }
}
