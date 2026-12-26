<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use App\Service\AppointmentManager;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Appointment */
class AppointmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $internal = $request->user()->hasPermission('content.view_internal');
        $conflicts = $internal ? app(AppointmentManager::class)->conflicts($this->resource) : collect();

        return [
            'id' => $this->id, 'service_request_id' => $this->service_request_id, 'device_id' => $this->device_id, 'technician_id' => $this->technician_id,
            'starts_at' => $this->starts_at?->toIso8601String(), 'ends_at' => $this->ends_at?->toIso8601String(), 'status' => $this->status, 'note' => $this->note, 'cancel_reason' => $this->cancel_reason,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            // Doppelbuchungen sind Disposition und gehören dem Service: Kunden sehen sie nie
            'conflicts' => $conflicts->map(fn ($c) => ['id' => $c->id, 'service_request_id' => $c->service_request_id, 'starts_at' => $c->starts_at->toIso8601String(), 'ends_at' => $c->ends_at->toIso8601String(), 'status' => $c->status])->values(),
        ];
    }
}
