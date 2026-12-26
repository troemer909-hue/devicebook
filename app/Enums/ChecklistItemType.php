<?php

namespace App\Enums;

/** Punkttypen einer Checkliste (Konzept 10): Ja/Nein, Text, Messwert mit Einheit und Sollwert, Foto. */
enum ChecklistItemType: string
{
    case YesNo = 'yes_no';
    case Text = 'text';
    case Measurement = 'measurement';
    case Photo = 'photo';
}
