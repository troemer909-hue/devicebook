<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    /** In GitHub Actions erscheinen Testfehler zusätzlich als Annotation (lesbar ohne Rohprotokoll). */
    protected function onNotSuccessfulTest(Throwable $t): never
    {
        if (getenv('GITHUB_ACTIONS') === 'true') {
            $line = preg_replace('/\s+/', ' ', static::class.'::'.$this->name().' – '.$t->getMessage().' @ '.basename($t->getFile()).':'.$t->getLine());
            fwrite(STDERR, "\n::error::".mb_substr((string) $line, 0, 900)."\n");
        }

        parent::onNotSuccessfulTest($t);
    }
}
