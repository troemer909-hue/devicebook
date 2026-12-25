<?php

namespace App\Deadlines;

/** Fristenstatus (Konzept 7.4 A). Er ist unabhängig vom Betriebsstatus des Geräts und sperrt nichts. */
enum DeadlineStatus: string
{
    case Ok = 'ok';
    case Soon = 'soon';
    case Overdue = 'overdue';
    case NotAssessable = 'not_assessable';

    public function severity(): int
    {
        return match ($this) {
            self::Ok => 0, self::Soon => 1, self::Overdue => 2, self::NotAssessable => -1,
        };
    }
}
