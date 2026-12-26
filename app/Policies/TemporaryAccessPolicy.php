<?php

namespace App\Policies;

/** Zeitlich begrenzte Zugänge: Modul „users“ (ansehen = view, einladen/widerrufen = manage). */
class TemporaryAccessPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'users';
    }
}
