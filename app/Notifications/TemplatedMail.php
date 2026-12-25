<?php

namespace App\Notifications;

use App\Models\MailLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Basis aller E-Mail-Vorlagen (DB-032): Versand immer über die Queue, in der Sprache des Empfängers
 * (Aufrufer setzt ->locale(...)), mit Eintrag im Versandprotokoll. Jede Vorlage liefert Beispieldaten für
 * den Vorlagentest (alle Vorlagen in allen vier Sprachen).
 */
abstract class TemplatedMail extends Notification implements ShouldQueue
{
    use Queueable;

    /** Beispielinstanz für Tests (z. B. mit Platzhalter-Token). */
    abstract public static function sample(): static;

    /** Kurzname der Vorlage für das Protokoll. */
    public function template(): string
    {
        return class_basename(static::class);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Wird von der Queue aufgerufen, wenn der Versand endgültig scheitert. */
    public function failed(Throwable $e): void
    {
        MailLog::query()->create([
            'template' => $this->template(),
            'locale' => $this->locale,
            'status' => 'failed',
            // Nur Art und gekürzte Meldung; Adressen aus Serverantworten werden entfernt
            'error' => mb_substr($e::class.': '.preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/', '[adresse]', $e->getMessage()), 0, 255),
        ]);
    }
}
