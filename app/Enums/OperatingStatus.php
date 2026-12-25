<?php

namespace App\Enums;

/** Betriebsstatus eines Geräts (Konzept 7.4). Getrennt vom Fristenstatus (App\Deadlines\DeadlineStatus). */
enum OperatingStatus: string
{
    case Active = 'active';
    case Fault = 'fault';
    case Blocked = 'blocked';
    case OutOfService = 'out_of_service';
    case Unclear = 'unclear';
}
