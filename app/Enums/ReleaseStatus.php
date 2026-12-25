<?php

namespace App\Enums;

/** Freigabestatus von Typversionen und Vorlagen (Konzept 6.1): Entwurf, fachlich freigegeben, zurückgezogen. */
enum ReleaseStatus: string
{
    case Draft = 'draft';
    case Approved = 'approved';
    case Withdrawn = 'withdrawn';
}
