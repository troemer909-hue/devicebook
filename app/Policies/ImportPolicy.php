<?php

namespace App\Policies;

/** Importe (und Vorlagen): Modul „devices“, Aktion „import“. Kunden- und Mandantentrennung regelt BasePolicy. */
class ImportPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'devices';
    }

    protected function permissionFor(string $ability): string
    {
        return 'import';
    }
}
