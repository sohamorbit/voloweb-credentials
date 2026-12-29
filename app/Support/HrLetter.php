<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final class HrLetter
{
    public static function pdf(object $person, array $profile, string $kind, array $input, string $ref): string
    {
        $org = Portal::settings();
        $layout = Designs::wave();
        $layout['background'] = 'builtin:hr-landscape';
        $elements = [$layout['elements'][0]];
        $violet = '#5120bd';
        $purple = '#6029d8';
        $label = function (string $text, $x, $y, $w, $h, $size = 12, $font = 'Medium', $color = '#343044', $align = 'left') use (&$elements) {
            $kind = 'text';
            $elements[] = compact('kind', 'text', 'x', 'y', 'w', 'h', 'size', 'font', 'color', 'align');
        };
        $date = fn ($d) => CarbonImmutable::parse($d)->format('j F Y');
        if ($kind !== 'Experience') {
            Portal::error('Use the private HR approval flow for offers.');
        }
        $label('EXPERIENCE LETTER', 19, 36, 258, 16, 29, 'Formal', $violet);
        $label('Private and confidential', 19, 54, 120, 7, 11, 'Strong', $purple);
        $label($date($input['day']), 160, 54, 115, 7, 11, 'Strong', $purple, 'right');
        $label('To whom it may concern,', 19, 63, 255, 8, 13);
        $label('This letter confirms that '.$person->name.' worked at '.$org['organization'].' in the following role.', 19, 72, 255, 8, 12);
        $elements[] = ['kind' => 'block', 'x' => 19, 'y' => 82, 'w' => 1.2, 'h' => 10, 'color' => '#9869ff'];
        $label($profile['designation'], 24, 81, 247, 11, 18, 'Strong', $purple);
        $term = $profile['end'] ? Portal::formatDuration($profile['start'], $profile['end']) : 'Starting '.$date($profile['start']);
        $rows = [
            'Engagement' => $person->kind.'   /   '.$term,
            'Team and manager' => $profile['unit'].'   /   '.$profile['manager'],
        ];
        $y = 94;
        foreach ($rows as $key => $value) {
            $label($key, 19, $y, 47, 7, 11, 'Strong');
            $label($value, 67, $y, 209, 7, 11);
            $y += 7.4;
        }
        $label($input['body'], 19, $y, 254, 26, 11.5);
        $label($input['wishes'], 19, 136, 255, 10, 11.5);
        $label('For '.$org['organization'], 19, 147, 120, 7, 11, 'Strong', $purple);
        $label('Authorized signatory', 19, 169, 112, 7, 11, 'Strong');
        $label($org['organization'], 45, 181, 94, 9, 14, 'Display', $violet);
        $label(parse_url($org['website'], PHP_URL_HOST), 45, 191, 72, 7, 11, 'Medium');
        $label($ref, 193, 194, 85, 8, 11, 'Strong', '#ffffff', 'right');
        if ($input['orientation'] === 'portrait') {
            $layout['width'] = 210;
            $layout['height'] = 297;
            $layout['background'] = 'builtin:hr-portrait';
            $boxes = [
                [17, 6, 55, 12.5],
                [19, 39, 173, 16],
                [19, 58, 100, 7],
                [118, 58, 72, 7],
                [19, 68, 172, 9],
                [19, 79, 172, 13],
                [19, 95, 1.2, 12],
                [24, 94, 165, 14],
            ];
            $at = 112;
            foreach ($rows as $key => $value) {
                $boxes[] = [19, $at, 46, 12];
                $boxes[] = [67, $at, 124, 12];
                $at += 13;
            }
            $boxes[] = [19, $at + 1, 171, 51];
            $boxes[] = [19, 192, 171, 19];
            $boxes[] = [19, 215, 88, 8];
            $boxes[] = [19, 241, 88, 8];
            $boxes[] = [38, 266, 78, 9];
            $boxes[] = [38, 276, 62, 7];
            $boxes[] = [122, 276, 69, 8];
            foreach ($boxes as $i => $box) {
                [$elements[$i]['x'],$elements[$i]['y'],$elements[$i]['w'],$elements[$i]['h']] = $box;
            }
        }
        $layout['elements'] = $elements;

        return (new Renderer())->render(['logo' => $org['logo']], $layout, hrLetter: true);
    }
}
