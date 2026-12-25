<?php

namespace App\Http\Resources;

use App\Models\DeviceQrToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeviceQrToken */
class QrTokenResource extends JsonResource
{
    /** @var array<string, string> */
    private array $once = [];

    /** @param  mixed  $once  Klartext-Token und URL, nur direkt nach der Ausstellung (Sammlungen übergeben hier einen Index) */
    public function __construct($resource, mixed $once = [])
    {
        parent::__construct($resource);
        $this->once = is_array($once) ? $once : [];
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'device_id' => $this->device_id, 'status' => $this->status, 'issued_at' => $this->issued_at->toIso8601String(),
            'deactivated_at' => $this->deactivated_at?->toIso8601String(), 'deactivation_reason' => $this->deactivation_reason, ...$this->once,
        ];
    }
}
