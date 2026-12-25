<?php

namespace App\Enums;

/** Welche Kundenorganisationen ein Benutzer sieht. */
enum OrganizationScope: string
{
    case All = 'all';
    case Assigned = 'assigned';
}
