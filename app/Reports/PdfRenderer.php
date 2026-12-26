<?php

namespace App\Reports;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * PDF-Engine (DB-073): rendert ein ReportDocument mit dompdf. Schrift „DejaVu Sans“ (deckt lateinische, kyrillische und türkische Zeichen ab),
 * Teilmengen werden eingebettet. Zeitstempel und Datei-ID, die dompdf sonst aus der aktuellen Zeit bildet, werden aus dem Dokument abgeleitet,
 * damit dieselbe Eingabe byteweise dasselbe PDF ergibt.
 */
class PdfRenderer
{
    public function render(ReportDocument $doc): string
    {
        $dompdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true, 'defaultFont' => 'DejaVu Sans', 'isFontSubsettingEnabled' => true, 'chroot' => storage_path()]));
        $dompdf->setPaper('A4');
        $dompdf->loadHtml($this->html($doc));
        $dompdf->render();
        $dompdf->addInfo('Title', $doc->title);

        return $this->normalise((string) $dompdf->output(), $doc);
    }

    private function html(ReportDocument $doc): string
    {
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<html lang="'.$e($doc->locale).'"><head><meta charset="utf-8"><style>'
            .'@page{margin:18mm 16mm 20mm 16mm}body{font-family:"DejaVu Sans",sans-serif;font-size:9.5pt;color:#111}'
            .'h1{font-size:16pt;margin:0 0 4mm}h2{font-size:11.5pt;margin:7mm 0 2mm;border-bottom:0.3mm solid #444;padding-bottom:1mm}'
            .'table{border-collapse:collapse;width:100%}td,th{padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-wrap:break-word}'
            .'table.kv td.k{width:34%;color:#444}table.grid th,table.grid td{border:0.2mm solid #888}table.grid th{background:#eee}'
            .'.img{margin:2mm 0;page-break-inside:avoid}.cap{font-size:8pt;color:#444}tr{page-break-inside:avoid}'
            .'.foot{position:fixed;bottom:-12mm;left:0;right:0;font-size:8pt;color:#555;text-align:center}</style></head><body>';
        $html .= '<h1>'.$e($doc->title).'</h1>';
        if ($doc->facts !== []) {
            $html .= '<table class="kv">';
            foreach ($doc->facts as [$k, $v]) {
                $html .= '<tr><td class="k">'.$e($k).'</td><td>'.nl2br($e($v)).'</td></tr>';
            }
            $html .= '</table>';
        }
        foreach ($doc->sections as $s) {
            $html .= '<h2>'.$e((string) ($s['heading'] ?? '')).'</h2>';
            if (! empty($s['text'])) {
                $html .= '<p>'.nl2br($e((string) $s['text'])).'</p>';
            }
            if (! empty($s['rows'])) {
                $html .= '<table class="kv">';
                foreach ($s['rows'] as [$k, $v]) {
                    $html .= '<tr><td class="k">'.$e($k).'</td><td>'.nl2br($e($v)).'</td></tr>';
                }
                $html .= '</table>';
            }
            foreach ($s['images'] ?? [] as $img) {
                $html .= '<div class="img"><img src="'.$e((string) $img['src']).'" style="max-width:120mm;max-height:90mm"><br><span class="cap">'.$e((string) $img['caption']).'</span></div>';
            }
            if (! empty($s['table'])) {
                $html .= '<table class="grid"><tr>';
                foreach ($s['table']['columns'] as $c) {
                    $html .= '<th>'.$e($c).'</th>';
                }
                $html .= '</tr>';
                foreach ($s['table']['rows'] as $row) {
                    $html .= '<tr>'.implode('', array_map(fn ($c) => '<td>'.nl2br($e((string) $c)).'</td>', $row)).'</tr>';
                }
                $html .= '</table>';
            }
        }
        if ($doc->footer) {
            $html .= '<div class="foot">'.$e($doc->footer).'</div>';
        }

        return $html.'</body></html>';
    }

    /** Ersetzt die zeitabhängigen Teile durch gleich lange, aus dem Dokument abgeleitete Werte (die Dateistruktur bleibt gültig). */
    private function normalise(string $pdf, ReportDocument $doc): string
    {
        $date = gmdate("\D\:YmdHis+00'00'", (int) strtotime($doc->generatedAt));
        $id = md5($doc->hash());
        $pdf = (string) preg_replace_callback("~/(CreationDate|ModDate) \\(D:\\d{14}\\+00'00'\\)~", fn ($m) => "/{$m[1]} ($date)", $pdf);
        $pdf = (string) preg_replace_callback('~/ID\[<[0-9a-f]{32}><[0-9a-f]{32}>\]~', fn () => "/ID[<$id><$id>]", $pdf);

        return $pdf;
    }
}
