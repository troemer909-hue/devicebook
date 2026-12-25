<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\App;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Jeder im Code verwendete Textschlüssel muss in allen vier Sprachen existieren (DB-030). */
class LangUsageTest extends TestCase
{
    public function test_alle_verwendeten_textschluessel_existieren_in_allen_sprachen(): void
    {
        $keys = [];
        foreach ((new Finder)->files()->in([app_path()])->name('*.php') as $file) {
            // __('datei.schluessel'), trans('...'), Rule-Messages; dynamische Schlüssel (mit $ oder .') bleiben außen vor
            preg_match_all("/(?:__|trans)\(\s*'([a-z_]+\.[a-z0-9_.]*[a-z0-9_])'/", $file->getContents(), $m);
            array_push($keys, ...$m[1]);
        }
        $keys = array_values(array_unique($keys));
        $this->assertNotEmpty($keys);

        $missing = [];
        foreach (['de', 'en', 'ru', 'tr'] as $locale) {
            App::setLocale($locale);
            foreach ($keys as $key) {
                if (! app('translator')->has($key, $locale, false)) {
                    $missing[] = "$locale: $key";
                }
            }
        }
        $this->assertSame([], $missing, 'Fehlende Textschlüssel');
    }

    public function test_pruefung_erkennt_fehlende_schluessel(): void
    {
        App::setLocale('de');
        $this->assertFalse(app('translator')->has('auth.gibt_es_nicht', 'de', false));
        $this->assertTrue(app('translator')->has('auth.failed', 'de', false));
    }
}
