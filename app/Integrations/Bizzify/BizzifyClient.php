<?php

namespace App\Integrations\Bizzify;

/** Zugriff auf die Bizzify-Schnittstelle (DB-097/098); austauschbar, damit DeviceBook ohne Bizzify und in Tests ohne Netz läuft. */
interface BizzifyClient
{
    /** @return array<int, array{id: string, name: string}> */
    public function contacts(string $query): array;

    /** @return array<int, array{id: string, serial_number: ?string, product_name: ?string, contact_id: ?string, sold_on: ?string}> */
    public function serialNumbers(): array;

    /** @param  array<string, mixed>  $payload  @return string Kennung der Rückmeldung bei Bizzify */
    public function sendServiceFeedback(array $payload): string;
}
