<?php

namespace App\Http\Resources;

use App\Models\Warranty;
use App\Warranty\WarrantyManager;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Warranty */
class WarrantyResource extends JsonResource
{
    private bool $detail = false;

    public function withDetail(): static
    {
        $this->detail = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('extensions');
        $s = app(WarrantyManager::class)->status($this->resource);

        return [
            'id' => $this->id, 'device_id' => $this->device_id, 'device_name' => $this->device_name ?? null, 'kind' => $this->kind, 'provider' => $this->provider,
            'starts_on' => $this->starts_on->toDateString(), 'ends_on' => $this->ends_on->toDateString(), 'effective_ends_on' => $s['ends_on'], 'warn_days' => $this->warn_days,
            // Garantiestatus ist eine Fristenbewertung (ok, soon, overdue = abgelaufen); getrennt vom Betriebsstatus des Geräts
            'status' => $s['status'], 'days_remaining' => $s['days_remaining'], 'terms' => $this->terms, 'note' => $this->note,
            ...($this->detail ? [
                'extensions' => $this->extensions->map(fn ($e) => ['id' => $e->id, 'previous_ends_on' => $e->previous_ends_on->toDateString(), 'new_ends_on' => $e->new_ends_on->toDateString(), 'reason' => $e->reason])->values(),
                'claims' => $this->claims->map(fn ($c) => ['id' => $c->id, 'reported_on' => $c->reported_on->toDateString(), 'description' => $c->description, 'status' => $c->status, 'decision_note' => $c->decision_note, 'decided_on' => $c->decided_on?->toDateString(), 'service_request_id' => $c->service_request_id])->values(),
                'claim_notice' => __('warranty.claim_notice'),
            ] : []),
        ];
    }
}
