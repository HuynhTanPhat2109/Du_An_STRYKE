<?php

namespace App\Services;

/** Validate new HTTP image uploads. Historical receipt reads use their own bounded checks. */
final class UploadedImage
{
    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public static function extension(string $file, int $maxBytes, int $maxSide, int $maxPixels): ?string
    {
        $bytes = @filesize($file);
        if ($bytes === false || $bytes < 1 || $bytes > $maxBytes) return null;
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        $size = @getimagesize($file);
        if (!isset(self::EXTENSIONS[$mime]) || !$size || $size['mime'] !== $mime
            || $size[0] < 1 || $size[1] < 1 || $size[0] > $maxSide || $size[1] > $maxSide
            || $size[0] * $size[1] > $maxPixels || !function_exists('imagecreatefromstring')) {
            return null;
        }

        $contents = @file_get_contents($file, false, null, 0, $maxBytes + 1);
        if ($contents === false || strlen($contents) !== $bytes || @imagecreatefromstring($contents) === false) return null;
        return self::EXTENSIONS[$mime];
    }

    public static function store(string $source, string $destination): bool
    {
        if (!is_uploaded_file($source)) return false;
        $input = @fopen($source, 'rb');
        if ($input === false) return false;
        try {
            $output = @fopen($destination, 'xb'); // Never replace an existing upload.
            if ($output === false) return false;
            $size = (int) (fstat($input)['size'] ?? 0);
            $complete = $size > 0 && @stream_copy_to_stream($input, $output) === $size && @fflush($output);
            fclose($output);
            if (!$complete) @unlink($destination);
            return $complete;
        } finally {
            fclose($input);
        }
    }
}
