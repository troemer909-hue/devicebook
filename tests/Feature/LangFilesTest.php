<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Serverseitige Texte müssen in allen vier Sprachen dieselben Schlüssel haben (CLAUDE.md, Regel 4). */
class LangFilesTest extends TestCase
{
    private function keys(array $a, string $prefix = ''): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            is_array($v) ? array_push($out, ...$this->keys($v, "$prefix$k.")) : $out[] = "$prefix$k";
        }
        sort($out);

        return $out;
    }

    public function test_alle_sprachen_haben_dieselben_schluessel_und_keine_leeren_texte(): void
    {
        foreach (glob(base_path('lang/de/*.php')) as $file) {
            $name = basename($file);
            $reference = require $file;
            foreach (['en', 'ru', 'tr'] as $locale) {
                $path = base_path("lang/$locale/$name");
                $this->assertFileExists($path, "$locale/$name fehlt");
                $messages = require $path;
                $this->assertSame($this->keys($reference), $this->keys($messages), "Schlüssel in $locale/$name weichen von de ab");
                array_walk_recursive($messages, fn ($v) => $this->assertNotSame('', trim((string) $v)));
            }
        }
    }
}
