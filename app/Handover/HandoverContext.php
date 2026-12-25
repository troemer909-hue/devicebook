<?php

namespace App\Handover;

use App\Models\Device;
use App\Models\Organization;
use App\Models\User;

/** Zustand einer laufenden Übergabe, den die Kategorien gemeinsam benutzen. */
final class HandoverContext
{
    /** @var Device[] Gerät und mitübergebene Komponenten */
    public array $devices;

    /** @var array<string, mixed> */
    public array $archive = [];

    /** @param  array{site_id: string, room_id: ?string, department_id: ?string}  $place */
    public function __construct(
        public readonly Device $device,
        public readonly Organization $from,
        public readonly Organization $to,
        public readonly User $user,
        public readonly string $handoverId,
        public readonly array $place,
    ) {
        $this->devices = [$device];
    }

    public function keep(string $key, array $entry): void
    {
        $this->archive[$key][] = $entry;
    }

    /** @return string[] */
    public function deviceIds(): array
    {
        return array_map(fn (Device $d) => $d->id, $this->devices);
    }
}
