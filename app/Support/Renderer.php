<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Carbon\Carbon;
use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Illuminate\Support\Str;

class Renderer
{
    public const KINDS = 'name,title,designation,body,message,website,issuer,signer,position,id,url,duration,date,qr,logo,signature,border,block,text';

    public static function qr(string $value): string
    {
        $matrix = Encoder::encode($value, ErrorCorrectionLevel::M())->getMatrix();
        $n = $matrix->getWidth();
        $s = 14;
        $im = imagecreate(($n + 8) * $s, ($n + 8) * $s);
        imagecolorallocate($im, 255, 255, 255);
        $black = imagecolorallocate($im, 0, 0, 0);
        for ($x = 0; $x < $n; $x++) {
            for ($y = 0; $y < $n; $y++) {
                if ($matrix->get($x, $y) === 1) {
                    imagefilledrectangle($im, ($x + 4) * $s, ($y + 4) * $s, ($x + 5) * $s - 1, ($y + 5) * $s - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($im);

        return ob_get_clean();
    }

    public static function qrData(string $s): string
    {
        return 'data:image/png;base64,'.base64_encode(self::qr($s));
    }

    public static function filename(array $d, string $format = 'pdf'): string
    {
        return (Str::slug($d['organization'] ?? 'Organization', '_') ?: 'credential').'_'.(Str::slug($d['name'], '_') ?: 'recipient').'_'.$d['number'].'.'.$format;
    }

    public static function text(array $d): array
    {
        return [
            'title' => $d['title'] ?? 'Credential title',
            'name' => $d['name'] ?? 'Recipient name',
            'designation' => $d['designation'] ?? '',
            'body' => implode("\n", array_filter([$d['description'] ?? '', $d['achievement'] ?? '', $d['message'] ?? ''])),
            'signer' => $d['signer'] ?? '',
            'position' => $d['signature_title'] ?? '',
            'date' => empty($d['issue_date']) ? 'Issue date pending' : 'Issued '.Carbon::parse($d['issue_date'])->format('d M Y'),
            'duration' => Portal::formatDuration($d['start'] ?? null, $d['end'] ?? null),
            'url' => parse_url(config('app.url'), PHP_URL_HOST),
            'id' => $d['number'] ?? 'ID assigned on issue',
        ];
    }

    public function render(array $d, array $layout, string $format = 'pdf', ?string $link = null, bool $fast = false, bool $privateProof = false, bool $demo = false, bool $hrLetter = false): string
    {
        $pt = 72 / 25.4;
        $w = $layout['width'] * $pt;
        $h = $layout['height'] * $pt;
        $scale = $fast ? min(3, 1024 / $w) : min(300 / 72, sqrt(11200000 / ($w * $h)));
        $dom = new Dompdf([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'fontCache' => storage_path('framework/cache'),
            'isFontSubsettingEnabled' => true,
        ]);
        $pdf = new CPDF([0, 0, $w, $h], 'portrait', $dom);
        $fm = $dom->getFontMetrics();
        $im = $format === 'png' ? imagecreatetruecolor((int) round($w * $scale), (int) round($h * $scale)) : null;
        $fields = self::text($d);
        $modern = ($layout['background'] ?? null) === Designs::FOUNDER_ART;
        $wave = in_array($layout['background'] ?? null, [Designs::WAVE_ART, 'builtin:hr-portrait', 'builtin:hr-landscape'], true);
        $fields['website'] = parse_url($d['website'] ?? config('app.url'), PHP_URL_HOST);
        $fields['issuer'] = ($d['organization'] ?? 'Organization').' Credentials';
        $fields['message'] = $d['message'] ?? '';
        $founder = $modern || ($layout['background'] ?? null) === Designs::LEGACY_ART;
        if ($demo && $link !== null) {
            throw new \InvalidArgumentException('Preview and issuance are separate actions.');
        }
        $payload = $demo ? "Credentials\nDEMO ONLY - NOT ISSUED\n".($d['number'] ?? 'ID pending')."\nThis is a layout preview." : $link;
        if ($demo && empty($d['issue_date'])) {
            $fields['date'] = 'Issued '.today()->format('d M Y');
        }
        if ($wave) {
            $fields['name'] = mb_strtoupper($fields['name']);
            $fields['title'] = mb_strtoupper($fields['title']);
            $fields['date'] = ! empty($d['issue_date']) ? Carbon::parse($d['issue_date'])->format('j F Y') : ($demo ? today()->format('j F Y') : 'Pending');
            $fields['body'] = implode("\n", array_filter([$d['description'] ?? '', $d['achievement'] ?? '']));
        }
        if ($founder) {
            $fields['name'] = mb_strtoupper($fields['name']);
            $fields['signer'] = mb_strtoupper($fields['signer']);
            $subtitle = trim(preg_replace('/\bcertificate\b/iu', '', $fields['title']));
            $fields['title'] = implode(' ', mb_str_split(mb_strtoupper($subtitle ?: $fields['title'])));
        }
        if (! $link && app()->isLocal()) {
            $fields['url'] = parse_url(config('app.url'), PHP_URL_HOST);
        }$tmp = null;
        $all = [
            ['kind' => 'block', 'color' => $layout['paper']],
            ...($layout['background'] ? [['kind' => 'background']] : []),
            ...array_filter($layout['elements'], fn ($e) => $e['kind'] !== 'qr'),
            ...array_filter($layout['elements'], fn ($e) => $e['kind'] === 'qr'),
        ];
        if ($hrLetter && ($link !== null || $demo || ! $wave || array_diff(array_column($layout['elements'], 'kind'), ['logo', 'block', 'text']))) {
            throw new \InvalidArgumentException('Private letters may contain branding and text only.');
        }
        if (! $link && ! $hrLetter) {
            $all[] = [
                'kind' => 'text',
                'x' => $wave ? 18 : 3,
                'y' => $wave ? $layout['height'] * .815 : $layout['height'] - ($founder ? 8 : 6),
                'w' => $wave ? $layout['width'] * .49 : $layout['width'] - 6,
                'h' => 5,
                'size' => ($wave || $founder) ? 9 : 8,
                'font' => 'Bold',
                'color' => '#a12336',
                'align' => 'center',
                'text' => $demo ? (empty($d['issue_date']) ? 'DEMO ONLY   /   SAMPLE ISSUE DATE   /   NOT ISSUED' : 'DEMO ONLY   /   NOT ISSUED') : 'DRAFT   /   NOT ISSUED   /   NOT VALID FOR VERIFICATION',
            ];
        }
        try {
            foreach ($all as $el) {
                $k = $el['kind'];
                if ($wave && ! $payload && $k === 'qr') {
                    continue;
                }
                if ($founder && ! $payload) {
                    if ($k === 'qr' || ($modern && ($el['text'] ?? '') === 'SCAN TO VERIFY')) {
                        continue;
                    }
                    if (in_array($k, ['date', 'url', 'id']) || ($el['text'] ?? '') === 'C R E D E N T I A L   I D') {
                        $el['x'] += $modern ? 17 : -17;
                    }
                }
                $x = ($el['x'] ?? 0) * $pt;
                $y = ($el['y'] ?? 0) * $pt;
                $bw = isset($el['w']) ? $el['w'] * $pt : $w;
                $bh = isset($el['h']) ? $el['h'] * $pt : $h;
                $rgb = array_map('hexdec', str_split(substr($el['color'] ?? '#000000', 1), 2));
                $color = array_map(fn ($v) => $v / 255, $rgb);
                $ink = $im ? imagecolorallocate($im, ...$rgb) : null;
                $px = fn ($v) => (int) round($v * $scale);
                if (in_array($k, ['block', 'border'])) {
                    if ($im) {
                        if ($k === 'block') {
                            imagefilledrectangle($im, $px($x), $px($y), $px($x + $bw), $px($y + $bh), $ink);
                        } else {
                            imagesetthickness($im, max(1, $px($el['size'])));
                            imagerectangle($im, $px($x), $px($y), $px($x + $bw), $px($y + $bh), $ink);
                        }
                    } elseif ($k === 'block') {
                        $pdf->filled_rectangle($x, $y, $bw, $bh, $color);
                    } else {
                        $pdf->rectangle($x, $y, $bw, $bh, $color, $el['size']);
                    }

                    continue;
                }
                if (in_array($k, ['qr', 'signature', 'logo', 'background'])) {
                    if ($k === 'signature' && ((! $link && ! $privateProof) || empty($d['signature_image']))) {
                        continue;
                    }
                    if ($k === 'qr') {
                        if (! $payload) {
                            $k = 'text';
                            $el = array_replace($el, ['text' => 'QR on issue', 'size' => 9, 'font' => 'Sans', 'align' => 'center']);
                        } else {
                            $tmp ??= tempnam(sys_get_temp_dir(), 'vwqr');
                            file_put_contents($tmp, self::qr($payload));
                            $src = $tmp;
                        }
                    } else {
                        $src = ($founder && ! $modern && $k === 'logo' && empty($d['logo'])) ? public_path('credentials.png') : Portal::asset($k === 'background' ? $layout['background'] : ($d[$k === 'logo' ? 'logo' : 'signature_image'] ?? null));
                    }
                    if ($k !== 'text') {
                        [$iw,$ih] = getimagesize($src);
                        if ($k !== 'background') {
                            $ratio = min($bw / $iw, $bh / $ih);
                            $y += ($bh - $ratio * $ih) / 2;
                            $x += ($bw - $ratio * $iw) / 2;
                            $bw = $ratio * $iw;
                            $bh = $ratio * $ih;
                        }
                        if ($im) {
                            $img = imagecreatefrompng($src);
                            imagecopyresampled($im, $img, $px($x), $px($y), 0, 0, max(1, $px($bw)), max(1, $px($bh)), $iw, $ih);
                            unset($img);
                        } else {
                            $pdf->image($src, $x, $y, $bw, $bh);
                        }

                        continue;
                    }
                }
                $text = trim($k === 'text' ? ($el['text'] ?? '') : ($fields[$k] ?? ''));
                if ($text === '') {
                    continue;
                }
                $custom = ['Display' => 'JakartaDisplay', 'Strong' => 'JakartaBold', 'Medium' => 'JakartaMedium'][$el['font']] ?? null;
                $font = $custom && ! preg_match('/[^\x20-\x7e\x{00a0}-\x{00ff}\x{2000}-\x{206f}\r\n]/u', $text) ? resource_path('certificates/fonts/'.$custom) : $fm->getFont(in_array($el['font'], ['Serif', 'Formal']) ? 'DejaVu Serif' : 'DejaVu Sans', in_array($el['font'], ['Bold', 'Formal']) ? 'bold' : 'normal');
                $size = (float) $el['size'];
                $ok = false;
                while ($size >= ($hrLetter ? 9 : 5)) {
                    $lines = [];
                    $widest = 0;
                    foreach (preg_split('/\R/u', $text) as $part) {
                        $line = '';
                        $tracked = $founder && in_array($k, ['title', 'text']) && str_contains($part, '   ');
                        foreach (preg_split($tracked ? '/ {3,}/u' : '/\s+/u', $part) as $word) {
                            $new = trim($line.($tracked ? '    ' : ' ').$word);
                            if ($line !== '' && $pdf->get_text_width($new, $font, $size) > $bw - 1) {
                                $lines[] = $line;
                                $line = $word;
                            } else {
                                $line = $new;
                            }
                        }$lines[] = $line;
                    }
                    foreach ($lines as $line) {
                        $widest = max($widest, $pdf->get_text_width($line, $font, $size));
                    }
                    if (count($lines) * $size * 1.28 <= $bh + 0.5 && $widest <= $bw) {
                        $ok = true;
                        break;
                    }
                    $size -= .5;
                }
                if (! $ok) {
                    Portal::error("The $k text does not fit. Shorten it or enlarge its template area.");
                }
                $by = $y + ($bh - count($lines) * $size * 1.28) / 2;
                foreach ($lines as $line) {
                    $remain = $bw - $pdf->get_text_width($line, $font, $size);
                    $bx = $x + match ($el['align']) {
                        'center' => $remain / 2,'right' => $remain,default => 0
                    };
                    $baseline = $by + $size * (($custom || $wave) ? 1.09 : 1);
                    if ($im) {
                        imagettftext($im, $size * $scale * .75, 0, $px($bx), $px($baseline), $ink, $font.'.ttf', $line);
                    } else {
                        $top = ($custom || $wave) ? $baseline - $pdf->get_font_height($font, $size) / $dom->getOptions()->getFontHeightRatio() : $by;
                        $pdf->text($bx, $top, $line, $font, $size, $color);
                    }
                    $by += $size * 1.28;
                }
            }
            if ($im) {
                ob_start();
                imagepng($im, null, $fast ? 1 : 5);

                return ob_get_clean();
            }

            return $pdf->output(['compress' => true]);
        } finally {
            if ($tmp && is_file($tmp)) {
                unlink($tmp);
            }
        }
    }
}
