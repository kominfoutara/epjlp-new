<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageCompressionService
{
    public const DEFAULT_TRIGGER_BYTES = 5 * 1024 * 1024; // > 5 MB memicu auto-kompresi
    public const DEFAULT_TARGET_BYTES = 2 * 1024 * 1024;  // Target hasil kompresi <= 2 MB (< 5 MB)
    protected const MAX_SAFE_PIXELS = 40_000_000;         // Cegah OOM saat upload foto beresolusi ekstrem serentak

    /**
     * Simpan file gambar yang diunggah. Jika ukuran > 5 MB, otomatis dikompresi hingga <= 2 MB.
     * Menggunakan UUID agar aman dari tabrakan nama saat upload serentak.
     *
     * @return string Nama file tersimpan (tanpa prefix direktori)
     */
    public function storeUploadedImage(
        UploadedFile $file,
        string $directory,
        string $filenamePrefix,
        string $disk = 'public',
        int $triggerBytes = self::DEFAULT_TRIGGER_BYTES,
        int $targetBytes = self::DEFAULT_TARGET_BYTES
    ): string {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $filename = $this->uniqueFilename($filenamePrefix, $ext);

        if ($file->getSize() <= $triggerBytes || !extension_loaded('gd')) {
            $file->storeAs($directory, $filename, $disk);

            return $filename;
        }

        $rawBinary = @file_get_contents($file->getRealPath());
        if ($rawBinary === false) {
            $file->storeAs($directory, $filename, $disk);

            return $filename;
        }

        $compressed = $this->compressBinaryToTarget($rawBinary, $ext, $targetBytes);
        unset($rawBinary);

        if ($compressed === null) {
            $file->storeAs($directory, $filename, $disk);

            return $filename;
        }

        $savedFilename = $this->uniqueFilename($filenamePrefix, $compressed['ext']);
        Storage::disk($disk)->put($directory . '/' . $savedFilename, $compressed['bytes']);
        unset($compressed);

        return $savedFilename;
    }

    /**
     * Simpan gambar biner (misalnya hasil dekode base64 kamera). Jika > 5 MB, otomatis dikompresi hingga <= 2 MB.
     *
     * @return string Nama file tersimpan (tanpa prefix direktori)
     */
    public function storeBase64Image(
        string $rawBinary,
        string $extension,
        string $directory,
        string $filenamePrefix,
        string $disk = 'public',
        int $triggerBytes = self::DEFAULT_TRIGGER_BYTES,
        int $targetBytes = self::DEFAULT_TARGET_BYTES
    ): string {
        $ext = strtolower($extension ?: 'jpg');

        if (strlen($rawBinary) > $triggerBytes && extension_loaded('gd')) {
            $compressed = $this->compressBinaryToTarget($rawBinary, $ext, $targetBytes);
            if ($compressed !== null) {
                $savedFilename = $this->uniqueFilename($filenamePrefix, $compressed['ext']);
                Storage::disk($disk)->put($directory . '/' . $savedFilename, $compressed['bytes']);
                unset($compressed);

                return $savedFilename;
            }
        }

        $filename = $this->uniqueFilename($filenamePrefix, $ext);
        Storage::disk($disk)->put($directory . '/' . $filename, $rawBinary);

        return $filename;
    }

    /**
     * Kompresi bertahap pada biner gambar hingga berukuran <= $targetBytes (default 2 MB).
     * Segera memperkecil kanvas ke 1920px dan membebaskan bitmap asli untuk menghemat RAM saat trafik ramai.
     *
     * @return array{bytes: string, ext: string}|null
     */
    public function compressBinaryToTarget(
        string $binary,
        string $originalExt,
        int $targetBytes = self::DEFAULT_TARGET_BYTES
    ): ?array {
        $info = @getimagesizefromstring($binary);
        if (is_array($info) && isset($info[0], $info[1])) {
            if (((int) $info[0] * (int) $info[1]) > self::MAX_SAFE_PIXELS) {
                return null;
            }
        }

        $srcImage = @imagecreatefromstring($binary);
        unset($binary); // Bebaskan buffer biner mentah secepatnya

        if (!$srcImage instanceof \GdImage) {
            return null;
        }

        $origWidth = imagesx($srcImage);
        $origHeight = imagesy($srcImage);
        if ($origWidth <= 0 || $origHeight <= 0) {
            unset($srcImage);

            return null;
        }

        // Perkecil sekali ke maks 1920px dan segera bebaskan bitmap sumber raksasa dari RAM
        $workImage = $this->resizeGdImage($srcImage, $origWidth, $origHeight, 1920, true);
        unset($srcImage);

        $workWidth = imagesx($workImage);
        $workHeight = imagesy($workImage);
        $ext = strtolower($originalExt);
        $best = null;

        // 1. Jika PNG, coba pertahankan PNG terkompresi di 1920px terlebih dahulu bila bisa <= target
        if ($ext === 'png') {
            $pngBytes = $this->encodeGdImage($workImage, 'png', 9);
            if ($pngBytes !== null) {
                $best = ['bytes' => $pngBytes, 'ext' => 'png'];
                if (strlen($pngBytes) <= $targetBytes) {
                    unset($workImage);

                    return $best;
                }
            }
        }

        // 2. Iterasi dimensi & kualitas agar pasti <= target (2 MB)
        $dimensionSteps = [1920, 1600, 1280, 1024, 800];
        $qualitySteps = [80, 72, 62, 52, 42];
        $useWebp = ($ext === 'webp' && function_exists('imagewebp'));

        foreach ($dimensionSteps as $maxDimension) {
            if ($useWebp) {
                $resized = $this->resizeGdImage($workImage, $workWidth, $workHeight, $maxDimension, true);
                foreach ($qualitySteps as $quality) {
                    $encoded = $this->encodeGdImage($resized, 'webp', $quality);
                    if ($encoded === null) {
                        continue;
                    }
                    if ($best === null || strlen($encoded) < strlen($best['bytes'])) {
                        $best = ['bytes' => $encoded, 'ext' => 'webp'];
                    }
                    if (strlen($encoded) <= $targetBytes) {
                        unset($resized, $workImage);

                        return ['bytes' => $encoded, 'ext' => 'webp'];
                    }
                }
                unset($resized);
            }

            $resizedJpg = $this->resizeGdImage($workImage, $workWidth, $workHeight, $maxDimension, false);
            foreach ($qualitySteps as $quality) {
                $encoded = $this->encodeGdImage($resizedJpg, 'jpg', $quality);
                if ($encoded === null) {
                    continue;
                }
                if ($best === null || strlen($encoded) < strlen($best['bytes'])) {
                    $best = ['bytes' => $encoded, 'ext' => 'jpg'];
                }
                if (strlen($encoded) <= $targetBytes) {
                    unset($resizedJpg, $workImage);

                    return ['bytes' => $encoded, 'ext' => 'jpg'];
                }
            }
            unset($resizedJpg);
        }

        unset($workImage);

        return $best;
    }

    protected function uniqueFilename(string $prefix, string $extension): string
    {
        return $prefix . Str::uuid()->toString() . '.' . $extension;
    }

    protected function resizeGdImage(
        \GdImage $srcImage,
        int $origWidth,
        int $origHeight,
        int $maxDimension,
        bool $preserveAlpha
    ): \GdImage {
        if ($origWidth > $maxDimension || $origHeight > $maxDimension) {
            if ($origWidth > $origHeight) {
                $newWidth = $maxDimension;
                $newHeight = max(1, (int) round(($origHeight * $maxDimension) / $origWidth));
            } else {
                $newHeight = $maxDimension;
                $newWidth = max(1, (int) round(($origWidth * $maxDimension) / $origHeight));
            }
        } else {
            $newWidth = $origWidth;
            $newHeight = $origHeight;
        }

        $dest = imagecreatetruecolor($newWidth, $newHeight);

        if ($preserveAlpha) {
            imagealphablending($dest, false);
            imagesavealpha($dest, true);
            $transparent = imagecolorallocatealpha($dest, 0, 0, 0, 127);
            imagefill($dest, 0, 0, $transparent);
        } else {
            // Latar putih untuk konversi gambar transparan ke JPEG agar tidak berubah hitam
            $white = imagecolorallocate($dest, 255, 255, 255);
            imagefill($dest, 0, 0, $white);
            imagealphablending($dest, true);
        }

        imagecopyresampled($dest, $srcImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

        return $dest;
    }

    protected function encodeGdImage(\GdImage $image, string $format, int $quality): ?string
    {
        ob_start();
        $ok = match ($format) {
            'png' => imagepng($image, null, max(0, min(9, $quality))),
            'webp' => function_exists('imagewebp') ? imagewebp($image, null, $quality) : false,
            default => imagejpeg($image, null, $quality),
        };
        $data = ob_get_clean();

        if (!$ok || !is_string($data) || $data === '') {
            return null;
        }

        return $data;
    }
}
