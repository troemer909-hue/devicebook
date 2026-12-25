<?php

namespace Tests\Unit\Deadlines;

use App\Deadlines\DeadlineCalculator;
use App\Deadlines\DeadlineInput;
use App\Deadlines\DeadlineResult;
use App\Deadlines\DeadlineStatus;
use App\Deadlines\RuleSpec;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tabellengetriebene Tests der Fristenberechnung. Bewusst ohne Laravel-TestCase: Der Dienst ist frameworkunabhängig (DB-043).
 * Standard: Europe/Berlin, „heute“ = 15.06.2026, Regel 12 Monate, Warnzeitraum 30 Tage, Bezug letzte Durchführung.
 */
class DeadlineCalculatorTest extends TestCase
{
    private const NOW = '2026-06-15T10:00:00+02:00';

    /** @param  array<string, mixed>  $o */
    private static function time(array $o = []): array
    {
        return array_merge(['intervalType' => 'time', 'timeValue' => 12, 'timeUnit' => 'months', 'warnDays' => 30], $o);
    }

    /** @param  array<string, mixed>  $o */
    private static function counter(array $o = []): array
    {
        return array_merge(['intervalType' => 'counter', 'counterInterval' => 500.0, 'warnCounter' => 50.0], $o);
    }

    /** @param  array<string, mixed>  $o */
    private static function both(array $o = []): array
    {
        return array_merge(['intervalType' => 'whichever_first', 'timeValue' => 12, 'timeUnit' => 'months', 'counterInterval' => 500.0, 'warnDays' => 30, 'warnCounter' => 50.0], $o);
    }

    /** @return iterable<string, array{0: array<string, mixed>|null, 1: array<string, mixed>, 2: array<string, mixed>}> */
    public static function cases(): iterable
    {
        // --- Zeitintervall, Grenzen um den Fälligkeitstag (heute = 15.06.2026)
        yield '01 fällig heute: noch nicht überfällig' => [self::time(), ['lastDoneDate' => '2025-06-15'], ['status' => 'soon', 'due' => '2026-06-15', 'days' => 0]];
        yield '02 gestern fällig: überfällig' => [self::time(), ['lastDoneDate' => '2025-06-14'], ['status' => 'overdue', 'due' => '2026-06-14', 'days' => -1]];
        yield '03 morgen fällig: bald fällig' => [self::time(), ['lastDoneDate' => '2025-06-16'], ['status' => 'soon', 'due' => '2026-06-16', 'days' => 1]];
        yield '04 Warnzeitraum beginnt genau 30 Tage vorher' => [self::time(), ['lastDoneDate' => '2025-07-15'], ['status' => 'soon', 'due' => '2026-07-15', 'days' => 30]];
        yield '05 einen Tag vor dem Warnzeitraum: in Ordnung' => [self::time(), ['lastDoneDate' => '2025-07-16'], ['status' => 'ok', 'due' => '2026-07-16', 'days' => 31]];
        yield '06 29 Tage vorher: bald fällig' => [self::time(), ['lastDoneDate' => '2025-07-14'], ['status' => 'soon', 'due' => '2026-07-14', 'days' => 29]];
        // --- Monatsenden und Schaltjahr
        yield '07 31.01. plus 1 Monat = 28.02.' => [self::time(['timeValue' => 1, 'timeUnit' => 'months', 'warnDays' => 0]), ['lastDoneDate' => '2026-01-31', 'now' => '2026-02-01T10:00:00+01:00'], ['status' => 'ok', 'due' => '2026-02-28', 'days' => 27]];
        yield '08 31.01.2024 plus 1 Monat = 29.02. (Schaltjahr)' => [self::time(['timeValue' => 1, 'timeUnit' => 'months', 'warnDays' => 0]), ['lastDoneDate' => '2024-01-31', 'now' => '2024-02-29T10:00:00+01:00'], ['status' => 'soon', 'due' => '2024-02-29', 'days' => 0]];
        yield '09 29.02.2024 plus 12 Monate = 28.02.2025' => [self::time(['warnDays' => 0]), ['lastDoneDate' => '2024-02-29', 'now' => '2025-02-28T10:00:00+01:00'], ['status' => 'soon', 'due' => '2025-02-28', 'days' => 0]];
        yield '10 29.02.2024 plus 1 Jahr = 28.02.2025' => [self::time(['timeValue' => 1, 'timeUnit' => 'years']), ['lastDoneDate' => '2024-02-29'], ['due' => '2025-02-28']];
        yield '11 29.02.2024 plus 4 Jahre = 29.02.2028' => [self::time(['timeValue' => 4, 'timeUnit' => 'years']), ['lastDoneDate' => '2024-02-29'], ['due' => '2028-02-29']];
        yield '12 31.08. plus 6 Monate = 28.02.' => [self::time(['timeValue' => 6]), ['lastDoneDate' => '2025-08-31'], ['due' => '2026-02-28']];
        yield '13 31.03. plus 1 Monat = 30.04.' => [self::time(['timeValue' => 1]), ['lastDoneDate' => '2026-03-31'], ['due' => '2026-04-30']];
        yield '14 31.05. plus 3 Monate = 31.08.' => [self::time(['timeValue' => 3]), ['lastDoneDate' => '2026-05-31'], ['due' => '2026-08-31']];
        yield '15 31.10. plus 4 Monate über den Jahreswechsel = 28.02.' => [self::time(['timeValue' => 4]), ['lastDoneDate' => '2026-10-31'], ['due' => '2027-02-28']];
        yield '16 31.12.2023 plus 2 Monate = 29.02.2024' => [self::time(['timeValue' => 2]), ['lastDoneDate' => '2023-12-31'], ['due' => '2024-02-29']];
        yield '17 30.01. plus 1 Monat = 28.02.' => [self::time(['timeValue' => 1]), ['lastDoneDate' => '2026-01-30'], ['due' => '2026-02-28']];
        yield '18 Schalttag selbst: 28.02.2024 plus 1 Jahr' => [self::time(['timeValue' => 1, 'timeUnit' => 'years']), ['lastDoneDate' => '2024-02-28'], ['due' => '2025-02-28']];
        yield '19 Tage über den Jahreswechsel: 20.12. plus 30 Tage' => [self::time(['timeValue' => 30, 'timeUnit' => 'days']), ['lastDoneDate' => '2025-12-20'], ['due' => '2026-01-19']];
        // --- Zeitumstellung und Zeitzone (Kalenderrechnung, „heute“ nach Standortzeit)
        yield '20 Frist endet am Tag der Umstellung (29.03.2026)' => [self::time(['timeValue' => 30, 'timeUnit' => 'days', 'warnDays' => 0]), ['lastDoneDate' => '2026-02-27', 'now' => '2026-03-29T12:00:00+02:00'], ['status' => 'soon', 'due' => '2026-03-29', 'days' => 0]];
        yield '21 Tage über das Ende der Sommerzeit' => [self::time(['timeValue' => 2, 'timeUnit' => 'days']), ['lastDoneDate' => '2026-10-24'], ['due' => '2026-10-26']];
        yield '22 ein Tag bis zur Umstellung: in Ordnung' => [self::time(['timeValue' => 1, 'timeUnit' => 'days', 'warnDays' => 0]), ['lastDoneDate' => '2026-03-28', 'now' => '2026-03-28T10:00:00+01:00'], ['status' => 'ok', 'due' => '2026-03-29', 'days' => 1]];
        yield '23 Mitternacht Standortzeit: UTC noch gestern, Berlin schon heute' => [self::time(['timeValue' => 2, 'timeUnit' => 'days', 'warnDays' => 0]), ['lastDoneDate' => '2026-03-28', 'now' => '2026-03-29T22:30:00+00:00'], ['status' => 'soon', 'due' => '2026-03-30', 'days' => 0]];
        yield '24 dieselbe Zeit in UTC-Standort: noch gestern' => [self::time(['timeValue' => 2, 'timeUnit' => 'days', 'warnDays' => 0]), ['lastDoneDate' => '2026-03-28', 'now' => '2026-03-29T22:30:00+00:00', 'timezone' => 'UTC'], ['status' => 'ok', 'due' => '2026-03-30', 'days' => 1]];
        yield '25 23:30 UTC im Sommer ist in Berlin schon der nächste Tag: überfällig' => [self::time(), ['lastDoneDate' => '2025-06-15', 'now' => '2026-06-15T23:30:00+00:00'], ['status' => 'overdue', 'due' => '2026-06-15', 'days' => -1]];
        yield '26 derselbe Zeitpunkt in New York: noch derselbe Tag' => [self::time(), ['lastDoneDate' => '2025-06-15', 'now' => '2026-06-15T23:30:00+00:00', 'timezone' => 'America/New_York'], ['status' => 'soon', 'due' => '2026-06-15', 'days' => 0]];
        yield '27 Umstellung im Herbst: 25.10. 02:30 Sommerzeit ist noch der 25.' => [self::time(['timeValue' => 1, 'timeUnit' => 'days', 'warnDays' => 0]), ['lastDoneDate' => '2026-10-24', 'now' => '2026-10-25T00:30:00+00:00'], ['status' => 'soon', 'due' => '2026-10-25', 'days' => 0]];
        yield '28 Umstellung im Herbst: kurz nach Mitternacht am 26.: überfällig' => [self::time(['timeValue' => 1, 'timeUnit' => 'days', 'warnDays' => 0]), ['lastDoneDate' => '2026-10-24', 'now' => '2026-10-25T23:30:00+00:00'], ['status' => 'overdue', 'due' => '2026-10-25', 'days' => -1]];
        // --- Jahre
        yield '29 drei Jahre, längst überfällig' => [self::time(['timeValue' => 3, 'timeUnit' => 'years']), ['lastDoneDate' => '2023-05-10'], ['status' => 'overdue', 'due' => '2026-05-10', 'days' => -36]];
        yield '30 zwei Jahre, in Ordnung' => [self::time(['timeValue' => 2, 'timeUnit' => 'years']), ['lastDoneDate' => '2025-01-01'], ['status' => 'ok', 'due' => '2027-01-01']];
        // --- Toleranz (Fälligkeitstag bleibt, überfällig erst danach)
        yield '31 Toleranz 7 Tage: fällig war 10.06., noch nicht überfällig' => [self::time(['toleranceValue' => 7, 'toleranceUnit' => 'days']), ['lastDoneDate' => '2025-06-10'], ['status' => 'soon', 'due' => '2026-06-10', 'days' => -5, 'overdueFrom' => '2026-06-18']];
        yield '32 Toleranz 7 Tage: letzter Tag der Toleranz' => [self::time(['toleranceValue' => 7, 'toleranceUnit' => 'days']), ['lastDoneDate' => '2025-06-10', 'now' => '2026-06-17T10:00:00+02:00'], ['status' => 'soon']];
        yield '33 Toleranz 7 Tage: danach überfällig' => [self::time(['toleranceValue' => 7, 'toleranceUnit' => 'days']), ['lastDoneDate' => '2025-06-10', 'now' => '2026-06-18T10:00:00+02:00'], ['status' => 'overdue']];
        yield '34 Toleranz 1 Monat ab Monatsende' => [self::time(['timeValue' => 1, 'toleranceValue' => 1, 'toleranceUnit' => 'months']), ['lastDoneDate' => '2026-01-31', 'now' => '2026-03-28T10:00:00+01:00'], ['status' => 'soon', 'due' => '2026-02-28', 'overdueFrom' => '2026-03-29']];
        yield '35 Toleranz 1 Monat: danach überfällig' => [self::time(['timeValue' => 1, 'toleranceValue' => 1, 'toleranceUnit' => 'months']), ['lastDoneDate' => '2026-01-31', 'now' => '2026-03-29T10:00:00+02:00'], ['status' => 'overdue']];
        // --- Warnzeitraum
        yield '36 Warnzeitraum 90 Tage' => [self::time(['warnDays' => 90]), ['lastDoneDate' => '2025-09-01'], ['status' => 'soon', 'due' => '2026-09-01']];
        yield '37 Warnzeitraum 0: morgen fällig ist in Ordnung' => [self::time(['warnDays' => 0]), ['lastDoneDate' => '2025-06-16'], ['status' => 'ok', 'days' => 1]];
        // --- Bezugsdatum
        yield '38 Inbetriebnahme als Bezug ignoriert spätere Durchführungen' => [self::time(['timeValue' => 24, 'reference' => 'commissioning']), ['commissioningDate' => '2024-06-15', 'lastDoneDate' => '2026-01-01'], ['status' => 'soon', 'due' => '2026-06-15', 'days' => 0]];
        yield '39 ohne Durchführung gilt die Inbetriebnahme' => [self::time(), ['commissioningDate' => '2025-06-20'], ['status' => 'soon', 'due' => '2026-06-20', 'days' => 5]];
        yield '40 festes Raster: verspätete Durchführung verschiebt nichts' => [self::time(['reference' => 'fixed_grid']), ['gridAnchorDate' => '2025-03-31', 'lastDoneDate' => '2025-05-20'], ['status' => 'overdue', 'due' => '2026-03-31', 'days' => -76]];
        yield '41 letzte Durchführung: dieselben Daten verschieben die Frist' => [self::time(), ['gridAnchorDate' => '2025-03-31', 'lastDoneDate' => '2025-05-20'], ['status' => 'overdue', 'due' => '2026-05-20', 'days' => -26]];
        yield '42 festes Raster ohne Anker nutzt die letzte Durchführung' => [self::time(['reference' => 'fixed_grid']), ['lastDoneDate' => '2025-09-30'], ['due' => '2026-09-30']];
        yield '43 kein Bezugsdatum: nicht bewertbar' => [self::time(), [], ['status' => 'not_assessable', 'reason' => 'no_reference_date']];
        yield '44 keine Regel: nicht bewertbar' => [null, ['lastDoneDate' => '2025-06-15'], ['status' => 'not_assessable', 'reason' => 'no_rule']];
        yield '45 Regel ohne Zeitwert: nicht bewertbar' => [self::time(['timeValue' => null]), ['lastDoneDate' => '2025-06-15'], ['status' => 'not_assessable', 'reason' => 'no_reference_date']];
        // --- Geplanter Termin verlängert nichts
        yield '46 geplanter Termin in der Zukunft ändert nichts' => [self::time(), ['lastDoneDate' => '2025-06-01', 'plannedDate' => '2027-01-01'], ['status' => 'overdue', 'due' => '2026-06-01', 'days' => -14]];
        yield '47 geplanter Termin vor der Fälligkeit ändert nichts' => [self::time(), ['lastDoneDate' => '2025-09-01', 'plannedDate' => '2026-06-16'], ['status' => 'ok', 'due' => '2026-09-01']];
        // --- Zählerbasiert
        yield '48 Zähler in Ordnung' => [self::counter(), ['lastDoneCounter' => 1000.0, 'currentCounter' => 1200.0], ['status' => 'ok', 'dueCounter' => 1500.0, 'counterRemaining' => 300.0, 'driver' => 'counter']];
        yield '49 Zähler im Warnbereich' => [self::counter(), ['lastDoneCounter' => 1000.0, 'currentCounter' => 1460.0], ['status' => 'soon', 'counterRemaining' => 40.0]];
        yield '50 Zähler genau auf Fälligkeit: noch nicht überfällig' => [self::counter(), ['lastDoneCounter' => 1000.0, 'currentCounter' => 1500.0], ['status' => 'soon', 'counterRemaining' => 0.0]];
        yield '51 Zähler über Fälligkeit: überfällig' => [self::counter(), ['lastDoneCounter' => 1000.0, 'currentCounter' => 1501.0], ['status' => 'overdue', 'counterRemaining' => -1.0]];
        yield '52 Zähler ohne aktuellen Stand: nicht bewertbar' => [self::counter(), ['lastDoneCounter' => 1000.0], ['status' => 'not_assessable', 'reason' => 'no_current_counter', 'dueCounter' => 1500.0]];
        yield '53 Zähler ohne Ausgangsstand: nicht bewertbar' => [self::counter(), ['currentCounter' => 10.0], ['status' => 'not_assessable', 'reason' => 'no_baseline_counter']];
        yield '54 Zähler: Inbetriebnahmestand als Ausgang' => [self::counter(['warnCounter' => null]), ['commissioningCounter' => 0.0, 'currentCounter' => 400.0], ['status' => 'ok', 'dueCounter' => 500.0, 'counterRemaining' => 100.0]];
        yield '55 Zähler mit Bezug Inbetriebnahme ignoriert die Durchführung' => [self::counter(['reference' => 'commissioning']), ['commissioningCounter' => 0.0, 'lastDoneCounter' => 900.0, 'currentCounter' => 480.0], ['status' => 'soon', 'dueCounter' => 500.0]];
        // --- „Was zuerst eintritt“
        yield '56 Zeit in Ordnung, Zähler überfällig' => [self::both(), ['lastDoneDate' => '2026-03-01', 'lastDoneCounter' => 1000.0, 'currentCounter' => 1600.0], ['status' => 'overdue', 'driver' => 'counter', 'due' => '2027-03-01']];
        yield '57 Zeit überfällig, Zähler in Ordnung' => [self::both(), ['lastDoneDate' => '2025-01-01', 'lastDoneCounter' => 1000.0, 'currentCounter' => 1100.0], ['status' => 'overdue', 'driver' => 'time']];
        yield '58 Zeit bald fällig, Zähler in Ordnung' => [self::both(), ['lastDoneDate' => '2025-06-20', 'lastDoneCounter' => 1000.0, 'currentCounter' => 1100.0], ['status' => 'soon', 'driver' => 'time']];
        yield '59 Zeit in Ordnung, Zähler ohne Stand: nicht bewertbar' => [self::both(), ['lastDoneDate' => '2026-03-01', 'lastDoneCounter' => 1000.0], ['status' => 'not_assessable', 'reason' => 'no_current_counter']];
        yield '60 Zeit überfällig, Zähler ohne Stand: sicher überfällig' => [self::both(), ['lastDoneDate' => '2025-01-01', 'lastDoneCounter' => 1000.0], ['status' => 'overdue', 'driver' => 'time']];
        yield '61 beide in Ordnung' => [self::both(), ['lastDoneDate' => '2026-03-01', 'lastDoneCounter' => 1000.0, 'currentCounter' => 1100.0], ['status' => 'ok', 'due' => '2027-03-01', 'dueCounter' => 1500.0]];
        yield '62 Zähler überfällig, Zeit ohne Bezugsdatum: sicher überfällig' => [self::both(), ['lastDoneCounter' => 1000.0, 'currentCounter' => 1600.0], ['status' => 'overdue', 'driver' => 'counter']];
        yield '63 Zähler in Ordnung, Zeit ohne Bezugsdatum: nicht bewertbar' => [self::both(), ['lastDoneCounter' => 1000.0, 'currentCounter' => 1100.0], ['status' => 'not_assessable', 'reason' => 'no_reference_date']];
    }

    /**
     * @param  array<string, mixed>|null  $rule
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $expect
     */
    #[DataProvider('cases')]
    public function test_berechnung(?array $rule, array $input, array $expect): void
    {
        $result = (new DeadlineCalculator)->calculate($rule === null ? null : new RuleSpec(...$rule), $this->input($input));

        if (isset($expect['status'])) {
            $this->assertSame($expect['status'], $result->status->value, 'Status');
        }
        $map = ['due' => 'dueDate', 'days' => 'daysRemaining', 'dueCounter' => 'dueCounter', 'counterRemaining' => 'counterRemaining', 'driver' => 'driver', 'reason' => 'reason', 'overdueFrom' => 'overdueFrom'];
        foreach ($map as $key => $prop) {
            if (array_key_exists($key, $expect)) {
                $this->assertEquals($expect[$key], $result->$prop, $key);
            }
        }
    }

    public function test_geplanter_termin_aendert_das_ergebnis_nicht(): void
    {
        $calc = new DeadlineCalculator;
        $rule = new RuleSpec(...self::time());
        $without = $calc->calculate($rule, $this->input(['lastDoneDate' => '2025-06-01']));
        foreach (['2026-06-10', '2026-12-31', '2030-01-01', '2020-01-01'] as $planned) {
            $this->assertEquals($without, $calc->calculate($rule, $this->input(['lastDoneDate' => '2025-06-01', 'plannedDate' => $planned])), "Termin $planned");
        }
    }

    public function test_dokumentierte_durchfuehrung_berechnet_neu(): void
    {
        $calc = new DeadlineCalculator;
        $rule = new RuleSpec(...self::time());
        $before = $calc->calculate($rule, $this->input(['lastDoneDate' => '2025-06-01']));
        $after = $calc->calculate($rule, $this->input(['lastDoneDate' => '2026-06-10']));
        $this->assertSame(DeadlineStatus::Overdue, $before->status);
        $this->assertSame('2027-06-10', $after->dueDate);
        $this->assertSame(DeadlineStatus::Ok, $after->status);
    }

    public function test_naechste_faelligkeit_und_regel_aus_array(): void
    {
        $rule = RuleSpec::fromArray(['interval_type' => 'time', 'time_value' => 6, 'time_unit' => 'months', 'reference' => 'last_done', 'warn_days' => 14, 'counter_interval' => null]);
        $calc = new DeadlineCalculator;
        $this->assertSame('2026-02-28', $calc->nextDueDate($rule, $this->input(['lastDoneDate' => '2025-08-31'])));
        $this->assertNull($calc->nextDueDate(new RuleSpec(...self::counter()), $this->input(['lastDoneCounter' => 1.0])));
        $this->assertInstanceOf(DeadlineResult::class, $calc->calculate($rule, $this->input([])));
    }

    public function test_ungueltige_regel_wird_abgelehnt(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new RuleSpec('irgendwie');
    }

    /** @param  array<string, mixed>  $input */
    private function input(array $input): DeadlineInput
    {
        $input['now'] = new DateTimeImmutable($input['now'] ?? self::NOW);

        return new DeadlineInput(...$input);
    }
}
