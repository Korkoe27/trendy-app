<?php

namespace App\Support;

/**
 * Turns an uploaded picture into a small WebP for the menu: at most 400px on the longer side,
 * aspect ratio kept. A phone photo of a few megabytes comes out at tens of kilobytes.
 */
final class ProductImage
{
    public const MAX_SIDE = 400;

    public const MIME = 'image/webp';

    /** @return array{data: string, mime: string} */
    public static function fromFile(string $path): array
    {
        $bytes = @file_get_contents($path);
        $source = $bytes === false ? false : @imagecreatefromstring($bytes);

        if ($source === false) {
            throw new \RuntimeException('That picture could not be read. Try a different file.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagewebp($canvas, null, 80);
        $data = (string) ob_get_clean();

        return ['data' => $data, 'mime' => self::MIME];
    }
}
