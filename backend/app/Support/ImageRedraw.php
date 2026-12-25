<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/** Draws an uploaded picture again, which drops anything hidden inside the file. */
class ImageRedraw
{
    public const RULES = ['required', 'file', 'mimetypes:image/png,image/jpeg,image/webp', 'max:2048', 'dimensions:max_width=5000,max_height=5000'];

    public static function png(string $bytes, int $maxSide): string
    {
        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            throw ValidationException::withMessages(['image' => __('This image could not be read. Please try another file.')]);
        }
        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, $maxSide / max($w, $h));
        $target = imagecreatetruecolor(max(1, (int) ($w * $scale)), max(1, (int) ($h * $scale)));
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, imagesx($target), imagesy($target), $w, $h);

        ob_start();
        imagepng($target);

        return ob_get_clean();
    }
}
