<?php

namespace App\Offers;

use App\Support\Portal;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

final class Stamp
{
    public static function strokes(string $input): array
    {
        $paths = json_decode($input, true, 5);
        $invalid = fn () => Portal::error('Draw your signature in the box before accepting.');
        if (! is_array($paths) || ! array_is_list($paths) || count($paths) > 100) {
            $invalid();
        }
        $n = 0;
        $len = 0;
        $xs = [];
        $ys = [];
        foreach ($paths as $path) {
            if (! is_array($path) || ! array_is_list($path) || count($path) < 2) {
                $invalid();
            }
            foreach ($path as $i => $point) {
                if (! is_array($point) || ! array_is_list($point) || count($point) !== 2 || ++$n > 6500) {
                    $invalid();
                }
                [$x,$y] = $point;
                if (! is_int($x) || ! is_int($y) || $x < 0 || $y < 0 || $x > 1000 || $y > 350) {
                    $invalid();
                }
                $xs[] = $x;
                $ys[] = $y;
                if ($i) {
                    $len += hypot($x - $path[$i - 1][0], $y - $path[$i - 1][1]);
                }
            }
        }
        if ($n < 5 || $len < 110 || max($xs) - min($xs) < 35 || max($ys) - min($ys) < 15) {
            $invalid();
        }

        return $paths;
    }

    // Import the exact approved PDF. Never rebuild its contents from editable profile fields.
    public static function sign(string $pdf, array $box, CandidateSignature $signature, string $date): string
    {
        require_once resource_path('offer-stamp/vendor/setasign/fpdf/fpdf.php');
        require_once resource_path('offer-stamp/vendor/setasign/fpdi/src/autoload.php');
        // Feed only a fresh, GD-encoded PNG into the local PDF parser. No URL wrappers,
        // public files, absolute server paths or writable temp directory are required.
        $out = new class ('P', 'pt') extends Fpdi {
            public ?string $mark = null;

            protected function _parsepng($file)
            {
                if ($file !== 'candidate' || ! $this->mark) {
                    throw new \RuntimeException('Unexpected signature image');
                }
                $stream = fopen('php://memory', 'w+b');
                try {
                    fwrite($stream, $this->mark);
                    rewind($stream);

                    return $this->_parsepngstream($stream, 'candidate');
                } finally {
                    fclose($stream);
                    $this->mark = null;
                }
            }
        };
        $out->SetAutoPageBreak(false);
        $n = $out->setSourceFile(StreamReader::createByString($pdf));
        if ($n !== (int) $box['page']) {
            Portal::error('The approval page does not match the document.');
        }
        for ($i = 1; $i <= $n; $i++) {
            $tpl = $out->importPage($i);
            $s = $out->getTemplateSize($tpl);
            $out->AddPage($s['orientation'], [$s['width'], $s['height']]);
            $out->useTemplate($tpl);
        }
        if ($signature->png !== null) {
            [$width, $height] = getimagesizefromstring($signature->png);
            $scale = min(148 / $width, 25 / $height);
            $out->mark = $signature->png;
            $out->Image('candidate', $box['x'] + 80 - $width * $scale / 2, $box['y'] + 13 - $height * $scale / 2, $width * $scale, $height * $scale, 'PNG');
        } else {
            self::draw($out, $box, $signature->strokes);
        }
        $out->SetFont('Helvetica', '', 9.7);
        $out->SetTextColor(36, 28, 83);
        $out->Text($box['x'] + 88, $box['date'] - 2, $date);

        return $out->Output('S');
    }

    private static function draw(Fpdi $out, array $box, array $strokes): void
    {
        $out->SetDrawColor(36, 28, 83);
        $out->SetLineWidth(.93);
        $xs = $ys = [];
        foreach ($strokes as $path) {
            foreach ($path as [$x,$y]) {
                $xs[] = $x;
                $ys[] = $y;
            }
        }
        $scale = min(148 / (max($xs) - min($xs)), 25 / (max($ys) - min($ys)));
        $left = $box['x'] + 80 - (max($xs) + min($xs)) * $scale / 2;
        $top = $box['y'] + 13 - (max($ys) + min($ys)) * $scale / 2;
        foreach ($strokes as $path) {
            foreach ($path as $j => [$x,$y]) {
                $px = $left + $x * $scale;
                $py = $top + $y * $scale;
                if ($j) {
                    $out->Line($lastX, $lastY, $px, $py);
                }
                $lastX = $px;
                $lastY = $py;
            }
        }
    }
}
