<?php

namespace App\Policies;

/** Übergabeprotokolle und Archivkopien: Modul „devices“; sichtbar für den Vorbesitzer (Kundenorganisation) und die Serviceorganisation. */
class DeviceHandoverPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'devices';
    }
}
