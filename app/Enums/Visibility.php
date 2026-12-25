<?php

namespace App\Enums;

/** Sichtbarkeitsstufe von Inhalten (Konzept 5.1, 22.4). */
enum Visibility: string
{
    case Internal = 'internal';
    case CustomerVisible = 'customer_visible';
}
