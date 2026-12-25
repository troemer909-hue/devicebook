<?php

namespace App\Enums;

/** Unterstützte Oberflächensprachen (Konzept 17.4). */
enum Locale: string
{
    case De = 'de';
    case En = 'en';
    case Ru = 'ru';
    case Tr = 'tr';
}
