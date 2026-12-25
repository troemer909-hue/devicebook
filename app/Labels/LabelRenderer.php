<?php

namespace App\Labels;

use Dompdf\Dompdf;
use Dompdf\Options;

/** Erzeugt das PDF eines Etikettenauftrags aus (Anzeigedaten, Token-URL)-Paaren. */
class LabelRenderer
{
    /**
     * @param  list<array{url: string, name: string, serial: ?string, site: ?string}>  $labels
     * @param  array{layout: string, show_name: bool, show_serial: bool, show_site: bool, footer: ?string}  $options
     */
    public function render(array $labels, array $options): string
    {
        $layout = config('labels.layouts')[$options['layout']];
        $mm = fn (float|int $v) => $v * 72 / 25.4;
        $dompdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true, 'defaultFont' => 'DejaVu Sans', 'chroot' => storage_path()]));
        $grid = ($layout['page'] ?? null) === 'a4';
        $dompdf->setPaper($grid ? 'A4' : [0, 0, $mm($layout['width']), $mm($layout['height'])]);
        $dompdf->loadHtml($this->html($labels, $options, $layout, $grid));
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * @param  list<array{url: string, name: string, serial: ?string, site: ?string}>  $labels
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $layout
     */
    private function html(array $labels, array $options, array $layout, bool $grid): string
    {
        $w = $layout['width'];
        $h = $layout['height'];
        $qr = $layout['qr'];
        $font = $layout['font'];
        $cell = function (array $l) use ($options, $w, $h, $qr, $font) {
            $lines = [];
            if ($options['show_name']) {
                $lines[] = '<b>'.e($l['name']).'</b>';
            }
            if ($options['show_serial'] && $l['serial'] !== null) {
                $lines[] = 'SN '.e($l['serial']);
            }
            if ($options['show_site'] && $l['site'] !== null) {
                $lines[] = e($l['site']);
            }
            if (! empty($options['footer'])) {
                $lines[] = '<i>'.e($options['footer']).'</i>';
            }

            return '<table class="l" style="width:'.$w.'mm;height:'.$h.'mm"><tr>'
                .'<td class="q" style="width:'.($qr + 2).'mm"><img src="'.QrImage::dataUri($l['url']).'" style="width:'.$qr.'mm;height:'.$qr.'mm"></td>'
                .'<td class="t" style="font-size:'.$font.'pt">'.implode('<br>', $lines).'</td></tr></table>';
        };
        $css = '@page{margin:0}body{margin:0;font-family:"DejaVu Sans",sans-serif}table.l{border-collapse:collapse;table-layout:fixed;overflow:hidden}td.q{vertical-align:middle;text-align:center;padding:0}td.t{vertical-align:middle;padding:0 1mm;word-wrap:break-word}.pg{page-break-after:always}.pg:last-child{page-break-after:auto}';
        if (! $grid) {
            return '<html><head><meta charset="utf-8"><style>'.$css.'</style></head><body>'
                .implode('', array_map(fn ($l) => '<div class="pg" style="width:'.$w.'mm;height:'.$h.'mm;overflow:hidden">'.$cell($l).'</div>', $labels)).'</body></html>';
        }
        $per = $layout['cols'] * $layout['rows'];
        $pages = '';
        foreach (array_chunk($labels, $per) as $chunk) {
            $rows = '';
            foreach (array_chunk($chunk, $layout['cols']) as $row) {
                $rows .= '<tr>'.implode('', array_map(fn ($l) => '<td style="padding:0;width:'.$w.'mm;height:'.$h.'mm">'.$cell($l).'</td>', $row)).'</tr>';
            }
            $pages .= '<div class="pg"><table style="border-collapse:collapse;margin:8mm 0 0 0">'.$rows.'</table></div>';
        }

        return '<html><head><meta charset="utf-8"><style>'.$css.'</style></head><body>'.$pages.'</body></html>';
    }
}
