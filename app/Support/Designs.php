<?php

namespace App\Support;

class Designs
{
    public const LEGACY_ART = 'builtin:founder-v1';

    public const FOUNDER_ART = 'builtin:founder-v2';



    public const WAVE_ART = 'builtin:voloweb-wave-v1';

    public const WISH = 'We wish you continued success in your career and future projects.';

    public const INTRO = 'successfully completed an internship as a';

    public static function wave(): array
    {
        $layers = [];
        $add = function (string $kind, float $x, float $y, float $w, float $h, float $size = 12, string $color = '#39354c', string $font = 'Medium', string $text = '', string $align = 'left') use (&$layers) {
            $layers[] = compact('kind', 'x', 'y', 'w', 'h', 'size', 'color', 'font', 'align', 'text');
        };
        $violet = '#5120bd';
        $purple = '#6029d8';
        $ink = '#343044';
        $add('logo', 18, 5.5, 61, 13.6);
        $add('title', 19, 36.4, 260, 18, 29, $violet, 'Formal');
        $add('text', 19.3, 63.2, 212, 9, 13, $ink, 'Medium', 'This is to certify that');
        $add('name', 18.6, 74, 260, 19, 38, $violet, 'Formal');
        $add('block', 19.3, 99.5, 1.45, 19.8, 1, '#9869ff');
        $add('body', 25, 98, 250, 10, 13, $ink);
        $add('designation', 25, 108, 250, 12, 18, $purple, 'Strong');
        $add('duration', 19.3, 124, 240, 8.5, 12, $ink, 'Strong');
        $add('message', 19.3, 133, 257, 10, 12.5, $ink);
        $add('text', 19.3, 149.2, 75, 7.4, 12, $purple, 'Strong', 'Issued by');
        $add('signer', 19.3, 156.4, 75, 7, 13, $ink, 'Strong');
        $add('position', 19.3, 163.3, 75, 6.7, 11.5, $ink);
        $add('signature', 87, 143, 74, 24.7);
        $add('text', 171, 149.2, 95, 7.4, 12, $purple, 'Strong', 'Date of issuance');
        $add('date', 171, 156.4, 95, 7, 13, $ink);
        $add('issuer', 45, 181.2, 85, 9, 14, $violet, 'Display');
        $add('website', 45, 190.7, 73, 7, 11.5, $ink, 'Medium');
        $add('text', 190, 193.4, 65, 5.8, 10.2, '#ffffff', 'Strong', 'Certificate ID', 'right');
        $add('id', 185, 199.4, 70, 6.8, 11.8, '#ffffff', 'Strong', '', 'right');
        $add('qr', 261, 177.4, 28.5, 28.5);

        return [
            'name' => 'Signature Wave',
            'width' => 297,
            'height' => 210,
            'paper' => '#ffffff',
            'background' => self::WAVE_ART,
            'elements' => $layers,
        ];
    }

    public static function founder(): array
    {
        $layers = [];
        $add = function (string $kind, float $x, float $y, float $w, float $h, float $size = 12, string $color = '#342457', string $font = 'Medium', string $text = '') use (&$layers) {
            $align = 'center';
            $layers[] = compact('kind', 'x', 'y', 'w', 'h', 'size', 'color', 'font', 'align', 'text');
        };
        $purple = '#7039ee';
        $add('logo', 120.45, 4.35, 60, 13.3);
        $add('text', 17, 25.2, 263, 43, 84, '#ffffff', 'Display', 'CERTIFICATE');
        $add('title', 25, 66.5, 247, 14, 18, '#ffffff', 'Medium');
        $add('name', 27, 100, 243, 25, 48, $purple, 'Display');
        $add('designation', 22, 126, 253, 10, 17, '#392364', 'Strong');
        $add('body', 30, 135.5, 237, 13, 13, '#4e4072');
        $add('duration', 40, 148, 217, 7, 11, '#614b90', 'Medium');
        $add('signature', 35, 155.8, 81, 26);
        $add('signer', 30, 182, 91, 9, 16, $purple, 'Display');
        $add('position', 32, 191, 87, 7, 12);
        $add('qr', 239, 158, 35, 35);
        $add('text', 170, 163, 70, 7, 9, '#695692', 'Strong', 'C R E D E N T I A L   I D');
        $add('id', 170, 170, 70, 8, 13, $purple, 'Display');
        $add('date', 170, 179, 70, 7, 10.5);
        $add('url', 170, 186, 70, 6.5, 10, '#63469a');
        $add('text', 232, 192.4, 49, 5.5, 8.5, '#6840b9', 'Strong', 'SCAN TO VERIFY');

        return [
            'name' => 'Founder',
            'width' => 297,
            'height' => 210,
            'paper' => '#ffffff',
            'background' => self::FOUNDER_ART,
            'elements' => $layers,
        ];
    }

    public static function defaults(): array
    {
        $list = [];
        foreach ([
            ['Corporate premium', '#6234c8', '#fcfbff'],
            ['Minimal modern', '#181925', '#ffffff'],
            ['Technology & engineering', '#007c91', '#f5fcff'],
            ['Elegant academic', '#93672c', '#fffdf6'],
            ['Professional experience', '#254881', '#ffffff'],
        ] as $i => [$name,$accent,$paper]) {
            $a = $i === 4;
            $W = $a ? 210 : 297;
            $H = $a ? 297 : 210;
            $ink = '#191832';
            $elements = [];
            $add = function ($kind, $x, $y, $w, $h, $size = 12, $color = null, $font = 'Sans', $align = 'center', $text = '') use (&$elements, $ink) {
                $color ??= $ink;
                $elements[] = compact('kind', 'x', 'y', 'w', 'h', 'size', 'color', 'font', 'align', 'text');
            };
            $left = in_array($i, [1, 2, 4]);
            $align = $left ? 'left' : 'center';
            $font = $i === 3 ? 'Serif' : 'Sans';
            $in = $a ? 19 : 23;
            $wide = $W - 2 * $in;
            if ($i === 0 || $i === 3) {
                $add('border', 7, 7, $W - 14, $H - 14, 2, $accent);
                $add('border', 9, 9, $W - 18, $H - 18, 0.6, $accent);
                foreach ([7, $W - 43] as $x) {
                    foreach ([6, $H - 8] as $y) {
                        $add('block', $x, $y, 36, 2, 1, $accent);
                    }
                }
            } elseif ($i === 2) {
                $add('block', 0, 0, 10, 210, 1, '#10223c');
                $add('block', 10, 0, 2, 210, 1, $accent);
                for ($k = 0; $k < 6; $k++) {
                    $add('block', 259 + $k * 5, 0, 2, 17 + $k * 3, 1, $accent);
                }
            } else {
                $add('block', 0, 0, $W, 3, 1, $accent);
                $add('block', $in, $H - 18, $wide, 0.45, 1, $accent);
            }
            $add('logo', $left ? $in : ($W - 47) / 2, 17, 47, 11);
            $add('text', $in, $a ? 40 : 34, $wide, 6, 10, $accent, 'Bold', $align, $i === 2 ? 'E N G I N E E R I N G' : 'C R E D E N T I A L S');
            $add('title', $in, $a ? 52 : 43, $wide, $a ? 26 : 19, $a ? 28 : 32, $ink, $font === 'Serif' ? 'Serif' : 'Bold', $align);
            $add('text', $in, $a ? 86 : 66, $wide, 7, 12, '#626274', 'Sans', $align, 'Presented to');
            $add('name', $in, $a ? 98 : 75, $wide, 19, $a ? 30 : 37, $accent, $i === 2 ? 'Bold' : 'Serif', $align);
            $add('designation', $in, $a ? 122 : 96, $wide, 10, 15, $ink, 'Bold', $align);
            $add('body', $in, $a ? 140 : 108, $wide, $a ? 46 : 19, $a ? 14 : 13, '#454455', $font, $align);
            $add('duration', $in, $a ? 190 : 129, $wide, 8, 12, $ink, 'Sans', $align);
            $add('block', $in, $a ? 207 : 143, $wide, .35, 1, $accent);
            $y = $a ? 219 : 150;
            $add('signature', $in, $y, 48, 12);
            $add('signer', $in, $y + 13, $a ? 72 : 84, 7, 12, $ink, 'Bold', 'left');
            $add('position', $in, $y + 20, 70, 7, 10, '#505164', 'Sans', 'left');
            $add('date', $a ? $in : 112, $a ? 252 : $y + 12, 76, 7, 11, $ink, 'Sans', 'left');
            $add('id', $a ? $in : 112, $a ? 260 : $y + 20, 88, 7, 10, $accent, 'Bold', 'left');
            $add('qr', $W - $in - 33, $a ? 226 : 150, 33, 33);
            $add('url', $W - $in - 64, $a ? 260 : 184, 64, 6, 8, $ink, 'Sans', 'right');
            $list[] = ['name' => $name, 'width' => $W, 'height' => $H, 'paper' => $paper, 'elements' => $elements];
        }

        $list[] = self::founder();
        $list[] = self::wave();

        return $list;
    }
}
