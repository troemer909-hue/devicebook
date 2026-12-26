<?php

namespace Tests\Unit\Service;

use App\Service\ServiceStatus;
use App\Service\ServiceWorkflow;
use PHPUnit\Framework\TestCase;

/** DB-080: Tabellentest des Statusautomaten (Konzept 12.2). */
class ServiceWorkflowTest extends TestCase
{
    private const ACTORS = [['customer'], ['tech'], ['leader'], ['tech', 'leader']];

    /** Erwartete Matrix: Von → Nach → Akteure, die den Übergang auslösen dürfen. Alles andere ist unzulässig. */
    private function erlaubt(): array
    {
        $s = ['tech', 'leader'];
        $all = ['customer', 'tech', 'leader'];

        return [
            'new' => ['in_progress' => $s, 'query' => $s, 'cancelled' => $all],
            'query' => ['in_progress' => $all, 'cancelled' => $all],
            'in_progress' => ['scheduled' => $s, 'query' => $s, 'awaiting_parts' => $s, 'cancelled' => $s],
            'scheduled' => ['in_work' => $s, 'in_progress' => $s, 'cancelled' => $s],
            'in_work' => ['awaiting_parts' => $s, 'review' => $s],
            'awaiting_parts' => ['in_work' => $s, 'in_progress' => $s],
            'review' => ['completed' => ['leader'], 'in_work' => ['leader']],
            'completed' => [],
            'cancelled' => [],
        ];
    }

    public function test_alle_paarungen_von_nach_akteur_entsprechen_der_tabelle(): void
    {
        $matrix = $this->erlaubt();
        $n = 0;
        foreach (ServiceStatus::cases() as $from) {
            foreach (ServiceStatus::cases() as $to) {
                foreach (['customer', 'tech', 'leader'] as $actor) {
                    $expected = in_array($actor, $matrix[$from->value][$to->value] ?? [], true);
                    $this->assertSame($expected, ServiceWorkflow::allowed($from->value, $to->value, [$actor]), "$actor: {$from->value} → {$to->value}");
                    $n++;
                }
            }
        }
        $this->assertSame(9 * 9 * 3, $n);
    }

    public function test_endstatus_haben_keine_uebergaenge_und_kunden_duerfen_nur_stornieren_und_antworten(): void
    {
        foreach (['completed', 'cancelled'] as $final) {
            $this->assertSame([], ServiceWorkflow::targets($final, ['leader', 'tech', 'customer']));
            $this->assertTrue(ServiceStatus::from($final)->isFinal());
        }
        foreach (ServiceStatus::cases() as $from) {
            foreach (ServiceWorkflow::targets($from->value, ['customer']) as $to) {
                $this->assertContains($to, ['cancelled', 'in_progress'], 'Kunde: nur stornieren oder auf Rückfrage antworten');
                if ($to === 'in_progress') {
                    $this->assertSame('query', $from->value);
                }
            }
        }
        $this->assertSame([], ServiceWorkflow::targets('review', ['tech', 'customer']), 'Abschlussprüfung nur durch die Serviceleitung');
    }

    public function test_begruendung_bei_stornierung_und_rueckgabe_aus_der_abschlusspruefung(): void
    {
        $this->assertTrue(ServiceWorkflow::needsReason('new', 'cancelled'));
        $this->assertTrue(ServiceWorkflow::needsReason('review', 'in_work'));
        $this->assertFalse(ServiceWorkflow::needsReason('review', 'completed'));
        $this->assertFalse(ServiceWorkflow::needsReason('new', 'in_progress'));
    }
}
