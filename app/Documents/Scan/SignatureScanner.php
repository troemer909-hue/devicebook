<?php

namespace App\Documents\Scan;

/** Erkennt nur die EICAR-Testsignatur (ungefährlich, branchenüblich). Für Entwicklung und Tests; im Betrieb ClamAV verwenden. */
class SignatureScanner implements VirusScanner
{
    public const EICAR = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

    public function scan(string $absolutePath): ScanResult
    {
        $content = @file_get_contents($absolutePath);
        if ($content === false) {
            return ScanResult::error('Datei nicht lesbar');
        }

        return str_contains($content, self::EICAR) ? ScanResult::infected('Eicar-Test-Signature') : ScanResult::clean();
    }
}
