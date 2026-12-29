<?php

namespace App\Offers;

use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

final class CandidateSignature
{
    private function __construct(
        public readonly string $method,
        public readonly string $consent,
        public readonly array $strokes = [],
        public readonly ?string $name = null,
        public readonly ?string $png = null,
    ) {
    }

    // Only call after checking the invitation, OTP, reviewed digest and locked offer.
    public static function fromRequest(Request $request, string $expectedName): self
    {
        $request->validate(['signature_method' => 'sometimes|required|string|in:draw,type,upload', 'consent' => 'accepted']);
        $method = $request->input('signature_method', 'draw');
        $request->validate([
            'typed_name' => $method === 'type' ? 'required|string|max:150' : 'prohibited',
            'drawing' => $method === 'draw' ? 'required|string|max:95000' : 'prohibited',
            'signature_image' => $method === 'upload' ? 'required|file|max:2048' : 'prohibited',
        ], [
            'signature_image.max' => 'Choose a PNG or JPG signature up to 2 MB.',
            'signature_image.uploaded' => 'The image could not be uploaded. Try a smaller PNG or JPG.',
            'typed_name.required' => 'Type your full name to sign.',
        ]);

        if ($method === 'draw') {
            // A form already open during the update used the original drawing-only consent.
            $terms = $request->has('signature_method') ? Offers::ELECTRONIC_CONSENT : Offers::CONSENT;

            return new self('draw', $terms, strokes: Stamp::strokes($request->input('drawing')));
        }
        if ($method === 'upload') {
            return new self('upload', Offers::ELECTRONIC_CONSENT, png: self::image($request->file('signature_image')));
        }

        $clean = static fn (string $name) => trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $name = $clean($request->input('typed_name'));
        if ($name === '' || mb_strtolower($name) !== mb_strtolower($clean($expectedName))) {
            Portal::error('Type your full name as it appears on the offer.');
        }

        return new self('type', Offers::ELECTRONIC_CONSENT, name: $name, png: self::typed($name));
    }

    private static function typed(string $name): string
    {
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSerif-Italic');
        if (! function_exists('imagettftext') || ! is_readable($font.'.ttf') || ! is_readable($font.'.ufm')) {
            Portal::error('Typed signatures need GD with FreeType and the bundled font. Please upload or draw your signature instead.');
        }
        // Never silently replace letters in the candidate's name with missing-glyph boxes.
        preg_match_all('/^U (\d+) ;/m', file_get_contents($font.'.ufm'), $matches);
        $supported = array_flip($matches[1]);
        foreach (mb_str_split($name) as $letter) {
            if (! isset($supported[mb_ord($letter)])) {
                Portal::error('The signature font cannot display your full name. Please upload or draw your signature.');
            }
        }
        $font .= '.ttf';
        $box = imagettfbbox(72, 0, $font, $name);
        $width = max($box[2], $box[4]) - min($box[0], $box[6]);
        $size = min(72, 72 * 1700 / max(1, $width));
        $canvas = self::paper(1800, 190);
        if (! imagettftext($canvas, $size, 0, 35, 130, 0x241C53, $font, $name)) {
            Portal::error('Unable to render your name. Choose another signing method.');
        }

        return self::crop($canvas);
    }

    private static function paper(int $w, int $h): \GdImage
    {
        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, 0xFFFFFF);

        return $canvas;
    }

    private static function image(UploadedFile $file): string
    {
        if (! function_exists('imagecreatefromjpeg') || ! function_exists('imagecreatefrompng')) {
            Portal::error('Image signing requires PHP GD. Please choose another method.');
        }
        $path = $file->getRealPath();
        $info = $path ? @getimagesize($path) : false;
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)
            || ! in_array(strtolower($file->getClientOriginalExtension()), ['png', 'jpg', 'jpeg'], true)) {
            Portal::error('Choose a PNG or JPG image of your signature.');
        }
        [$width, $height, $format] = $info;
        if ($width < 24 || $height < 8 || max($width, $height) > 4096 || $width * $height > 6000000) {
            Portal::error('Crop the image to your signature. Use an image up to 6 megapixels and 4096 pixels per side.');
        }
        // Always decode and rebuild. The original upload and metadata never enter document storage.
        $source = $format === IMAGETYPE_PNG ? @imagecreatefrompng($path) : @imagecreatefromjpeg($path);
        if (! $source) {
            Portal::error('This image could not be read. Save a new PNG or JPG and try again.');
        }
        $scale = min(1, 1280 / $width, 1280 / $height, sqrt(650000 / ($width * $height)));
        $canvas = self::paper((int) round($width * $scale), (int) round($height * $scale));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, imagesx($canvas), imagesy($canvas), $width, $height);
        unset($source);
        if ($format === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($path, 'IFD0')['Orientation'] ?? 1);
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($canvas, IMG_FLIP_HORIZONTAL);
            }
            $angle = match ($orientation) {
                3, 4 => 180, 5, 8 => 90, 6, 7 => -90, default => 0
            };
            if ($angle) {
                $canvas = imagerotate($canvas, $angle, 0xFFFFFF);
            }
        }

        return self::crop($canvas);
    }

    private static function crop(\GdImage $image): string
    {
        $left = $w = imagesx($image);
        $top = $h = imagesy($image);
        $right = $bottom = $ink = 0;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $p = imagecolorat($image, $x, $y);
                if ((($p >> 16) & 255) * 3 + (($p >> 8) & 255) * 6 + ($p & 255) < 1740) {
                    $ink++;
                    $left = min($left, $x);
                    $top = min($top, $y);
                    $right = max($right, $x);
                    $bottom = max($bottom, $y);
                }
            }
        }
        if ($ink < 30 || $ink > $w * $h * .68 || $right - $left < 16 || $bottom - $top < 4) {
            Portal::error('We could not see a clear signature. Use dark ink on a white or transparent background.');
        }
        $left = max(0, $left - 3);
        $top = max(0, $top - 3);
        $cropped = imagecrop($image, [
            'x' => $left,
            'y' => $top,
            'width' => min($w, $right + 4) - $left,
            'height' => min($h, $bottom + 4) - $top,
        ]);
        ob_start();
        try {
            if (! imagepng($cropped)) {
                Portal::error('We could not prepare the signature. Please try a different image.');
            }

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public function evidence(): array
    {
        return [
            'signature_method' => $this->method,
            'typed_name' => $this->name,
            'signature_sha256' => hash('sha256', $this->png ?? json_encode($this->strokes, JSON_THROW_ON_ERROR)),
            'consent' => $this->consent,
        ];
    }
}
