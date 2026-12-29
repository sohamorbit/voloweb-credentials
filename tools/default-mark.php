<?php

// Rebuild the generic fallback assets using the bundled OFL font and GD.
$font = __DIR__.'/../resources/certificates/fonts/JakartaBold.ttf';
foreach (['mark' => 240, 'credentials' => 1440] as $name => $width) {
    $im = imagecreatetruecolor($width, 240);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    $ink = imagecolorallocate($im, 35, 30, 58);
    $purple = imagecolorallocate($im, 101, 50, 206);
    $white = imagecolorallocate($im, 255, 255, 255);
    imagefilledellipse($im, 120, 120, 224, 224, $purple);
    imagesetthickness($im, 19);
    imageline($im, 62, 121, 103, 161, $white);
    imageline($im, 103, 161, 175, 80, $white);
    if ($name === 'credentials') {
        imagettftext($im, 138, 0, 275, 184, $ink, $font, 'Credentials');
    }
    imagepng($im, __DIR__.'/../public/'.$name.'.png', 9);
}
