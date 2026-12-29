<?php

namespace App\Offers;

use App\Support\Portal;
use Carbon\CarbonImmutable;
use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;

/** Layout in PDF points. Text measurement and drawing use the same embedded fonts. */
final class OfferPdf
{
    public const TERMS = 'Keep company and client information confidential. Treat colleagues and customers professionally. Use only the systems, accounts and data you are authorized to access, and only for assigned work.';

    public const COMPLETION = 'Successful completion of the internship depends on satisfactory performance. This internship does not guarantee permanent employment.';

    private const VIOLET = [.318, .125, .741];

    private const PURPLE = [.376, .16, .847];

    private const INK = [.204, .188, .267];

    private const LIGHT = [.86, .82, .96];

    private const WHITE = [1, 1, 1];

    private CPDF $pdf;

    private float $width;

    private float $height;

    private float $left;

    private float $content;

    private float $y;

    private float $limit;

    private float $line;

    private float $size;

    private array $fonts;

    private array $footer;

    private bool $wide;

    private int $page = 0;

    public function __construct(private array $data, private ?object $sign = null, private bool $proof = false)
    {
        $this->wide = $wide = $data['letter']['orientation'] === 'landscape';
        $this->width = $wide ? 841.89 : 595.276;
        $this->height = $wide ? 595.276 : 841.89;
        $this->left = 54;
        $this->content = $this->width - 108;
        $this->size = $wide ? 9.7 : 10.7;
        $this->line = $wide ? 12.25 : 15.3;
        $dom = new Dompdf([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'tempDir' => storage_path('framework/cache'),
            'fontCache' => storage_path('framework/cache'),
            'isFontSubsettingEnabled' => true,
        ]);
        $this->pdf = new CPDF([0, 0, $this->width, $this->height], 'portrait', $dom);
        $fm = $dom->getFontMetrics();
        $this->fonts = [
            'body' => resource_path('certificates/fonts/JakartaMedium'),
            'bold' => resource_path('certificates/fonts/JakartaBold'),
            'title' => $fm->getFont('DejaVu Serif', 'bold'),
            'unicode' => $fm->getFont('DejaVu Sans', 'normal'),
        ];
        $this->footer = [];
        foreach (['address', 'email'] as $key) {
            $s = preg_replace('/\s+/u', ' ', trim($data['org'][$key]));
            foreach ($this->wrap($s, $wide ? 236 : 156, 8.6) as $line) {
                $this->footer[] = [$line, $key === 'email'];
            }
        }
        $this->limit = $this->height - max($wide ? 122 : 133, 86 + count($this->footer) * 11);
    }

    private function font(string $text, string $face): string
    {
        return $this->fonts[preg_match('/[^\x20-\x7e\x{00a0}-\x{00ff}\x{2000}-\x{206f}\r\n]/u', $text) ? 'unicode' : $face];
    }

    private function fitName(string $name, float $width, float $size, string $face = 'body'): float
    {
        while ($size > 7 && $this->measure($name, $size, $face) > $width) {
            $size = max(7, $size - .25);
        }
        if ($this->measure($name, $size, $face) > $width) {
            Portal::error('The organization or signatory text is too long to print. Shorten the display name or designation.');
        }

        return $size;
    }

    private function measure(string $s, float $size, string $face = 'body'): float
    {
        return $this->pdf->get_text_width($s, $this->font($s, $face), $size);
    }

    private function put(float $x, float $y, string $s, float $size, string $face = 'body', array $color = self::INK, bool $right = false): void
    {
        $f = $this->font($s, $face);
        if ($right) {
            $x -= $this->measure($s, $size, $face);
        }
        $this->pdf->text($x, $y + $size - $this->pdf->get_font_baseline($f, $size), $s, $f, $size, $color);
    }

    private function wrap(string $s, float $width, float $size, string $face = 'body'): array
    {
        $out = [];
        foreach (preg_split('/\R/u', trim($s), -1, PREG_SPLIT_NO_EMPTY) as $p) {
            $line = '';
            foreach (preg_split('/\s+/u', $p, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $next = $line === '' ? $word : $line.' '.$word;
                if ($this->measure($next, $size, $face) <= $width) {
                    $line = $next;

                    continue;
                }
                if ($line !== '') {
                    $out[] = $line;
                }
                $line = $word;
                if ($this->measure($word, $size, $face) > $width) {
                    $line = '';
                    foreach (mb_str_split($word) as $char) {
                        if ($this->measure($line.$char, $size, $face) > $width) {
                            $out[] = $line;
                            $line = '';
                        }
                        $line .= $char;
                    }
                }
            }
            if ($line !== '') {
                $out[] = $line;
            }
        }

        return $out;
    }

    private function image(string $src, float $x, float $y, float $w, float $h): void
    {
        if (! is_file($src) || ! ($i = @getimagesize($src)) || $i[2] !== IMAGETYPE_PNG) {
            Portal::error('The selected letter artwork could not be loaded.');
        }
        $k = min($w / $i[0], $h / $i[1]);
        $this->pdf->image($src, $x, $y + ($h - $i[1] * $k) / 2, $i[0] * $k, $i[1] * $k);
    }

    private function begin(): void
    {
        if ($this->page >= 16 || $this->limit < 270) {
            Portal::error('The offer exceeds the available page space. Check line breaks and the registered address.');
        }
        if ($this->page++) {
            $this->pdf->new_page();
        }
        $w = $this->width;
        $h = $this->height;
        $x = $this->left;
        $r = $w - $x;
        $d = $this->data;
        $this->pdf->image(resource_path($this->wide ? 'certificates/offer-letter.png' : 'certificates/offer-a4.png'), 0, 0, $w, $h);
        $this->image(Portal::asset($d['org']['logo']), $x - 4, 16, $this->wide ? 164 : 144, 38);
        $this->y = 99;
        $this->put($x, $this->y, 'OFFER LETTER', $this->page === 1 ? 26 : 18, 'title', self::VIOLET);
        $this->put($r, $this->y + 3, 'Private and confidential', 9.5, 'bold', self::PURPLE, true);
        $this->put($r, $this->y + 17, CarbonImmutable::parse($d['letter']['day'])->format('j F Y'), 9.5, 'body', self::INK, true);
        if ($this->proof || ! $this->sign) {
            $this->put($w * .69, 74, $this->proof ? 'PRIVATE PROOF  /  NOT ISSUED' : 'DRAFT  /  NOT APPROVED', 9, 'bold', [.65, .11, .22], true);
        }
        $this->y += $this->wide ? 34 : 44;
        $fx = $this->wide ? 124 : 106;
        $fy = $h - 88 - max(0, count($this->footer) - 2) * 11;
        $this->put($fx, $fy, $d['org']['organization'], $this->fitName($d['org']['organization'], $r - $fx - 160, 11.6, 'bold'), 'bold', self::VIOLET);
        $fy += 17;
        foreach ($this->footer as [$s,$email]) {
            $this->put($fx, $fy, $s, 8.6, 'body', $email ? self::VIOLET : self::INK);
            $fy += 11;
        }
        $this->put($r, $h - 55, $d['reference'], 10, 'bold', self::WHITE, true);
        $this->put($r, $h - 38, 'Page '.$this->page, 8.5, 'body', self::WHITE, true);
    }

    private function room(float $height): void
    {
        if ($this->y + $height > $this->limit) {
            $this->begin();
        }
    }

    private function row(string $label, string $text): void
    {
        $col = $label === '' ? 0 : ($this->wide ? 138 : 128);
        $lines = $this->wrap($text, $this->content - $col, $this->size);
        $gap = $this->wide ? 3 : 7;
        $count = count($lines);
        $this->room(($count <= 6 ? $count : min(3, $count)) * $this->line);
        $i = 0;
        while ($i < $count) {
            if ($this->y + $this->line > $this->limit) {
                $this->begin();
            }
            $n = min($count - $i, (int) floor(($this->limit - $this->y) / $this->line));
            if ($count - $i - $n === 1 && $n > 2) {
                $n--;
            }
            if ($label !== '') {
                $this->put($this->left, $this->y, $label, $this->size - .35, 'bold', self::VIOLET);
            }
            for ($j = 0; $j < $n; $j++) {
                $this->put($this->left + $col, $this->y, $lines[$i++], $this->size);
                $this->y += $this->line;
            }
            if ($i < $count) {
                $this->begin();
            }
        }
        $this->y += $gap;
    }

    public function render(): array
    {
        $d = $this->data;
        $l = $d['letter'];
        $p = $d['profile'];
        $wide = $this->wide;
        $x = $this->left;
        $this->begin();
        $this->row('', 'Dear '.$d['name'].',');
        $this->row('', 'We’re pleased to offer you the following position at '.$d['org']['organization'].'.');
        $title = $this->wrap($p['designation'], $this->content - 13, 15.5, 'bold');
        if (count($title) * 20 + 180 > $this->limit) {
            Portal::error('Reduce line breaks in the designation so it fits on one page.');
        }
        $this->room(count($title) * 20 + 38);
        $this->pdf->filled_rectangle($x, $this->y, 3.2, count($title) * 20, [.59, .41, 1]);
        foreach ($title as $s) {
            $this->put($x + 12, $this->y, $s, 15.5, 'bold', self::PURPLE);
            $this->y += 20;
        }
        $this->y += $wide ? 8 : 14;
        $period = empty($p['end']) ? 'Starting '.CarbonImmutable::parse($p['start'])->format('j F Y') : Portal::formatDuration($p['start'], $p['end']);
        $this->row('Engagement', $d['kind'].'  /  '.$period);
        $this->row('Team and manager', $p['unit'].' / '.$p['manager']);
        $this->row('Work arrangement', $l['arrangement']);
        $this->row('Compensation', $l['compensation']);
        $this->row('Responsibilities', $l['body']);
        $this->y += $wide ? 2 : 5;
        $terms = self::TERMS;
        $intern = $d['kind'] === 'Intern';
        $this->room($this->line * 4 + 10);
        $this->row('Terms of the offer', $terms);
        if ($intern) {
            $this->row('Completion', self::COMPLETION);
        }
        $return = 'Please sign and return this offer by '.CarbonImmutable::parse($l['deadline'])->format('j F Y').' using the private signing link or by email to '.$l['contact'].'.';
        $col = $this->content * .51;
        $right = $x + $col;
        $names = $this->wrap($d['name'], $this->content - $col, 10.5, 'bold');
        $height = max(99, 85 + count($names) * 13);
        if ($height + 150 > $this->limit) {
            Portal::error('Check the name and address. The signature area must fit on a single page.');
        }
        $this->room($height + ($wide ? 9 : 16) + count($this->wrap($return, $this->content, $this->size)) * $this->line);
        $this->row('', $return);
        $this->room($height);
        $y = min($this->limit - $height, $this->y + ($wide ? 3 : 10));
        $this->pdf->line($x, $y, $x + $this->content, $y, self::LIGHT, .7);
        $this->put($x, $y + 9, 'For the organization', 10, 'bold', self::VIOLET);
        $this->put($right, $y + 9, 'Candidate acceptance', 10, 'bold', self::VIOLET);
        if ($this->sign) {
            $this->image(Portal::asset($this->sign->image), $x, $y + 20, 143, 40);
        }
        $this->put($x, $y + 60, $d['org']['signer'] ?? 'Signatory pending', $this->fitName($d['org']['signer'] ?? 'Signatory pending', $right - $x - 16, 10.5, 'bold'), 'bold');
        $this->put($x, $y + 74, $d['org']['position'] ?? 'Designation pending', $this->fitName($d['org']['position'] ?? 'Designation pending', $right - $x - 16, 9.5));
        $this->put($x, $y + 87, $d['org']['organization'], $this->fitName($d['org']['organization'], $right - $x - 16, 9.5));
        $this->put($right, $y + 23, 'I accept this offer and its terms.', 9.2);
        $this->pdf->line($right, $y + 62, $right + 160, $y + 62, [.32, .3, .44], .55);
        $ny = $y + 65;
        foreach ($names as $name) {
            $this->put($right, $ny, $name, 10.5, 'bold');
            $ny += 13;
        }
        $this->put($right, $ny + 2, 'Acceptance date', 9.2);
        $this->pdf->line($right + 84, $ny + 13, $right + 186, $ny + 13, [.32, .3, .44], .55);
        $box = ['page' => $this->page, 'x' => $right, 'y' => $y + 34, 'date' => $ny + 12];
        $bytes = $this->pdf->output(['compress' => true]);
        if (! str_starts_with($bytes, '%PDF') || ! str_contains(substr($bytes, -512), '%%EOF')) {
            Portal::error('The PDF could not be created.');
        }

        return [$bytes, $box];
    }
}
