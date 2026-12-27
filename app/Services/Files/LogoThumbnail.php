<?php

namespace App\Services\Files;

final class LogoThumbnail
{
    public static function png(string $bytes, int $width, int $height): string
    {
        $image = imagecreatefromstring($bytes);
        $scale = min(1, $width / imagesx($image), $height / imagesy($image));
        if ($scale < 1) {
            $targetWidth = max(1, (int) round(imagesx($image) * $scale));
            $targetHeight = max(1, (int) round(imagesy($image) * $scale));
            $preview = imagecreatetruecolor($targetWidth, $targetHeight);
            imagealphablending($preview, false);
            imagecopyresampled($preview, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, imagesx($image), imagesy($image));
            $image = $preview;
        }
        imagesavealpha($image, true);
        ob_start();
        try {
            imagepng($image);

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
