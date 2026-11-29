<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;

/**
 * Makes uploaded photos smaller before they are stored, from the web and the phone app alike:
 * the longest side is brought down to MAX_SIDE and the photo is saved again at QUALITY.
 * JPEG stays JPEG (turned upright from its EXIF orientation first); PNG and WebP become WebP,
 * which keeps transparency. The original is kept when the result would not be smaller, when
 * the photo cannot be read, or when it is too large to open safely in memory.
 */
class PhotoCompressor
{
    /**
     * Quality of the saved photo, 0–100.
     */
    public const QUALITY = 80;

    /**
     * Longest side in pixels after compression.
     */
    public const MAX_SIDE = 1920;

    /**
     * Photos above this many pixels are stored as uploaded: opening them would need more
     * memory than a request has (4 bytes per pixel).
     */
    private const MAX_PIXELS = 20_000_000;

    private const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public static function isPhoto(UploadedFile $file): bool
    {
        return in_array($file->getMimeType(), self::TYPES, true);
    }

    /**
     * The compressed photo, or null when the original should be stored.
     *
     * @return array{contents: string, extension: string, mime: string}|null
     */
    public function compress(UploadedFile $file): ?array
    {
        $mime = $file->getMimeType();

        if (! self::isPhoto($file) || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        // Without EXIF a phone photo could end up sideways; keep the original instead.
        if ($mime === 'image/jpeg' && ! function_exists('exif_read_data')) {
            return null;
        }

        $size = @getimagesize($file->getRealPath());

        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }

        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($image === false) {
            return null;
        }

        if ($mime === 'image/jpeg') {
            $image = $this->upright($image, $file);
        }

        $image = $this->scaled($image);
        $asWebp = $mime !== 'image/jpeg';

        ob_start();

        if ($asWebp) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagewebp($image, null, self::QUALITY);
        } else {
            imageinterlace($image, true);
            imagejpeg($image, null, self::QUALITY);
        }

        $contents = (string) ob_get_clean();
        imagedestroy($image);

        if ($contents === '' || strlen($contents) >= (int) $file->getSize()) {
            return null;
        }

        return [
            'contents' => $contents,
            'extension' => $asWebp ? 'webp' : 'jpg',
            'mime' => $asWebp ? 'image/webp' : 'image/jpeg',
        ];
    }

    /**
     * Turn a camera photo the way its EXIF orientation says, since the tag is not kept.
     */
    private function upright(GdImage $image, UploadedFile $file): GdImage
    {
        $orientation = (int) ((@exif_read_data($file->getRealPath()) ?: [])['Orientation'] ?? 1);

        $turned = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if ($turned !== $image && $turned !== false) {
            imagedestroy($image);

            return $turned;
        }

        return $image;
    }

    private function scaled(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest <= self::MAX_SIDE) {
            return $image;
        }

        $ratio = self::MAX_SIDE / $longest;
        $scaled = imagescale($image, max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)), IMG_BICUBIC);

        if ($scaled === false) {
            return $image;
        }

        imagedestroy($image);

        return $scaled;
    }
}
