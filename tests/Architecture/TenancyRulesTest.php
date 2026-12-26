<?php

namespace Tests\Architecture;

use App\Audit\AuditEvent;
use App\Models\ErasureLog;
use App\Models\RetentionLog;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/** Architekturregeln der Mandantentrennung (ADR 0002). */
class TenancyRulesTest extends TestCase
{
    use RefreshDatabase;

    /** Modelle mit tenant_id, die bewusst nicht gefiltert sind (mit Begründung). */
    /** Ausnahmen mit Begründung: das Audit-Log hat eigene Scopes (nullable tenant_id, nur anfügbar); Lösch- und Aufbewahrungsprotokoll tragen nur Zähler, haben bewusst keinen Fremdschlüssel und müssen die gelöschten Daten überdauern (DB-101). */
    private const AUSNAHMEN = [AuditEvent::class, ErasureLog::class, RetentionLog::class];

    public function test_keine_scope_umgehung_oder_rohabfrage_ausserhalb_der_basisschicht(): void
    {
        $verboten = ['withoutGlobalScopes', 'withoutGlobalScope(', 'DB::table(', 'DB::select(', 'DB::statement(', 'DB::raw(', 'DB::unprepared('];
        $treffer = [];
        foreach ($this->phpFiles(app_path()) as $file) {
            if (str_starts_with($file, app_path('Tenancy').DIRECTORY_SEPARATOR)) {
                continue;
            }
            $inhalt = file_get_contents($file);
            foreach ($verboten as $muster) {
                if (str_contains($inhalt, $muster)) {
                    $treffer[] = str_replace(base_path().'/', '', $file).' → '.$muster;
                }
            }
        }
        $this->assertSame([], $treffer, "Verbotene Zugriffe außerhalb von app/Tenancy:\n".implode("\n", $treffer));
    }

    public function test_jedes_modell_mit_tenant_id_nutzt_die_basisschicht(): void
    {
        $fehlend = [];
        foreach ($this->phpFiles(app_path('Models')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $model = new $class;
            if (! Schema::hasColumn($model->getTable(), 'tenant_id')) {
                continue;
            }
            $uses = class_uses_recursive($class);
            $geschuetzt = in_array(BelongsToTenant::class, $uses, true) || in_array(BelongsToTenantOrGlobal::class, $uses, true);
            if (! $geschuetzt && ! in_array($class, self::AUSNAHMEN, true)) {
                $fehlend[] = $class;
            }
        }
        $this->assertSame([], $fehlend, 'Modelle mit tenant_id ohne BelongsToTenant: '.implode(', ', $fehlend));
    }

    /** @return string[] */
    private function phpFiles(string $dir): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)) as $f) {
            if ($f->getExtension() === 'php') {
                $files[] = $f->getPathname();
            }
        }

        return $files;
    }
}
