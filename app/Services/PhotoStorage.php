<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PhotoStorage
{
    /**
     * Compress an uploaded image to reduce storage size.
     * Returns the stored path.
     */
    public function store(UploadedFile $file, string $directory): string
    {
        $image = @imagecreatefromstring(file_get_contents($file->getPathname()));
        if (! $image) {
            // Fallback: store without compression if GD can't process it
            return $file->store($directory, 'local');
        }

        // Phone cameras store the rotation as metadata, which is lost once the image is re-encoded
        $orientation = $file->getMimeType() === 'image/jpeg' ? (@exif_read_data($file->getPathname())['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0);
        }

        // WebP cannot be written from palette images such as GIF and 8-bit PNG
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        // Resize if larger than 1280px on any side (optimal resolution for physical tools inspection)
        $width = imagesx($image);
        $height = imagesy($image);
        $maxDimension = 1280;

        if ($width > $maxDimension || $height > $maxDimension) {
            $ratio = min($maxDimension / $width, $maxDimension / $height);
            $newWidth = (int) round($width * $ratio);
            $newHeight = (int) round($height * $ratio);
            $resized = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            imagedestroy($image);
            $image = $resized;
        }

        // Prefer modern WebP format for ultra-lightweight file size (~80% lighter than standard JPEG)
        if (function_exists('imagewebp')) {
            $filename = uniqid('img_', true).'.webp';
            $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.$filename;
            imagewebp($image, $tempPath, 72);
        } else {
            $filename = uniqid('img_', true).'.jpg';
            $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.$filename;
            imagejpeg($image, $tempPath, 70);
        }

        imagedestroy($image);

        $storedPath = $directory.'/'.$filename;
        Storage::disk('local')->put($storedPath, file_get_contents($tempPath));
        @unlink($tempPath);

        return $storedPath;
    }
}
