<?php

namespace App\Documents\Scan;

/** Prüft über den ClamAV-Dienst (clamd, Befehl INSTREAM per TCP oder Unix-Socket). Jeder Verbindungs- oder Protokollfehler ist „error“. */
class ClamAvScanner implements VirusScanner
{
    public function scan(string $absolutePath): ScanResult
    {
        $cfg = (array) config('documents.clamav');
        $target = ! empty($cfg['socket']) ? 'unix://'.$cfg['socket'] : 'tcp://'.$cfg['host'].':'.$cfg['port'];
        $fp = @stream_socket_client($target, $errno, $errstr, (float) $cfg['timeout']);
        $file = @fopen($absolutePath, 'rb');
        if (! $fp || ! $file) {
            return ScanResult::error('ClamAV nicht erreichbar');
        }
        stream_set_timeout($fp, (int) $cfg['timeout']);
        try {
            fwrite($fp, "zINSTREAM\0");
            while (! feof($file)) {
                $chunk = fread($file, 8192);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                fwrite($fp, pack('N', strlen($chunk)).$chunk);
            }
            fwrite($fp, pack('N', 0));
            $answer = trim((string) stream_get_contents($fp), "\0 \n");
        } finally {
            fclose($file);
            fclose($fp);
        }

        return self::interpret($answer);
    }

    /** Antwortformat: „stream: OK“, „stream: <Signatur> FOUND“ oder „… ERROR“. */
    public static function interpret(string $answer): ScanResult
    {
        if (preg_match('/^stream:\s*OK$/', $answer)) {
            return ScanResult::clean();
        }
        if (preg_match('/^stream:\s*(.+)\s+FOUND$/', $answer, $m)) {
            return ScanResult::infected($m[1]);
        }

        return ScanResult::error($answer === '' ? 'Keine Antwort von ClamAV' : 'Unerwartete Antwort von ClamAV');
    }
}
