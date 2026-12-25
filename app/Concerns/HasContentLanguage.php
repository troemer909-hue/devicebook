<?php

namespace App\Concerns;

use App\Enums\Locale;

/**
 * Eingegebene Inhalte werden in der Eingabesprache gespeichert (CLAUDE.md Regel 5, Konzept 17.4.1).
 * Die Spalte content_language erhält beim Anlegen die Sprache des Benutzers der Anfrage, sofern nichts anderes
 * angegeben ist. Grundlage der Übersetzung auf Anforderung; es wird nie automatisch übersetzt.
 */
trait HasContentLanguage
{
    public static function bootHasContentLanguage(): void
    {
        static::creating(function ($model) {
            if (empty($model->content_language)) {
                $model->content_language = Locale::tryFrom(app()->getLocale())?->value ?? Locale::De->value;
            }
        });
    }

    public function initializeHasContentLanguage(): void
    {
        $this->mergeCasts(['content_language' => Locale::class]);
        $this->mergeFillable(['content_language']);
    }

    /** Sprache, in der die Texte dieses Datensatzes geschrieben wurden. */
    public function contentLanguage(): Locale
    {
        return $this->content_language instanceof Locale ? $this->content_language : (Locale::tryFrom((string) $this->content_language) ?? Locale::De);
    }
}
