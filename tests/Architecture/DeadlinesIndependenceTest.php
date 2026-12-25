<?php

namespace Tests\Architecture;

use PHPUnit\Framework\TestCase;

/** Die Fristenberechnung muss ohne Framework testbar sein (DB-043). */
class DeadlinesIndependenceTest extends TestCase
{
    public function test_fristenberechnung_nutzt_kein_framework_und_keine_datenbank(): void
    {
        $files = glob(dirname(__DIR__, 2).'/app/Deadlines/*.php');
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $code = file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/\b(Illuminate\\\\|App\\\\Models\\\\|App\\\\Tenancy\\\\|DB::|Carbon|now\(\)|today\(\)|config\()/', $code, basename($file).' hängt vom Framework ab');
        }
    }
}
