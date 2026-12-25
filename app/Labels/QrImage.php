<?php

namespace App\Labels;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use RuntimeException;

/** QR-Code als PNG (GD), ohne Imagick; mit ruhiger Zone und Fehlerkorrektur M. */
class QrImage
{
    public static function dataUri(string $content, int $moduleSize = 10): string
    {
        $matrix = Encoder::encode($content, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $n = $matrix->getWidth();
        $quiet = 4;
        $size = ($n + 2 * $quiet) * $moduleSize;
        $image = imagecreatetruecolor($size, $size) ?: throw new RuntimeException('GD nicht verfügbar');
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefilledrectangle($image, 0, 0, $size, $size, $white);
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $px = ($x + $quiet) * $moduleSize;
                    $py = ($y + $quiet) * $moduleSize;
                    imagefilledrectangle($image, $px, $py, $px + $moduleSize - 1, $py + $moduleSize - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
