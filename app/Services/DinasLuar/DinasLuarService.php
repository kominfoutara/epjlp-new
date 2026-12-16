<?php

namespace App\Services\DinasLuar;

use App\Models\Attendance;
use App\Models\DinasLuar;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DinasLuarService
{
    /**
     * Simpan pengajuan dinas luar baru (termasuk swafoto wajib & berkas PDF pendukung).
     */
    public function submitDinasLuar(User $user, array $data, $photo = null, ?UploadedFile $pdfFile = null): DinasLuar
    {
        $photoPath = null;
        $pdfPath = null;

        // Validasi Wajib: Live Location (Lokasi GPS)
        if (($data['tipe'] ?? null) !== 'CUTI' && (empty($data['latitude']) || empty($data['longitude']))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'latitude' => 'Lokasi GPS (live location) wajib aktif dan terdeteksi saat mengajukan dinas luar.',
            ]);
        }

        if ($pdfFile && ! Schema::hasColumn('dinas_luar', 'berkas_pdf')) {
            throw ValidationException::withMessages([
                'berkas_pdf' => 'Unggah PDF belum tersedia karena kolom berkas_pdf belum ada. Hubungi admin untuk menerapkan migrasi, atau kirim pengajuan tanpa PDF.',
            ]);
        }

        if (($data['tipe'] ?? null) === 'CUTI') {
            $start = Carbon::parse($data['waktu'])->toDateString();
            $end = Carbon::parse($data['tanggal_selesai'])->toDateString();
            $hasOverlap = DinasLuar::where('user_id', $user->id)
                ->whereIn('status_verifikasi', ['Menunggu', 'Disetujui'])
                ->overlapsDates($start, $end)
                ->exists();
            if ($hasOverlap) {
                throw ValidationException::withMessages([
                    'waktu' => 'Rentang cuti bertabrakan dengan pengajuan lain yang masih menunggu atau sudah disetujui.',
                ]);
            }
        }

        // 1. Proses Swafoto Lapangan (Opsional: Kamera Live base64 atau berkas gambar)
        if (is_string($photo) && str_starts_with($photo, 'data:image')) {
            $imageParts = explode(';base64,', $photo);
            if (count($imageParts) === 2) {
                $imageTypeAux = explode('image/', $imageParts[0]);
                $rawExt = strtolower($imageTypeAux[1] ?? 'jpeg');
                $allowedExtensions = ['jpeg', 'jpg', 'png', 'webp'];
                $imageType = in_array($rawExt, $allowedExtensions) ? $rawExt : 'jpeg';

                $imageBase64 = base64_decode($imageParts[1]);
                if ($imageBase64 !== false) {
                    $fileName = 'dinas_luar/' . uniqid('dl_selfie_', true) . '.' . $imageType;
                    Storage::disk('public')->put($fileName, $imageBase64);
                    $photoPath = $fileName;
                }
            }
        } elseif ($photo instanceof UploadedFile) {
            $allowedExtensions = ['jpeg', 'jpg', 'png', 'webp'];
            $extension = strtolower($photo->getClientOriginalExtension());
            if (!in_array($extension, $allowedExtensions)) {
                $extension = 'jpg';
            }
            $filename = uniqid('dl_selfie_', true) . '.' . $extension;
            $photoPath = $photo->storeAs('dinas_luar', $filename, 'public');
        }

        // 2. Proses Berkas Dokumen PDF Pendukung (Opsional: Surat Tugas / SPT)
        if ($pdfFile instanceof UploadedFile) {
            $filename = uniqid('dl_doc_', true) . '.pdf';

            // Auto compress jika ukuran dokumen PDF di atas 10MB
            if ($pdfFile->getSize() > 10 * 1024 * 1024) {
                $pdfPath = $this->compressAndStorePdf($pdfFile, $filename);
            } else {
                $pdfPath = $pdfFile->storeAs('dinas_luar', $filename, 'public');
            }
        }

        $attributes = [
            'user_id' => $user->id,
            'tipe' => $data['tipe'],
            'keterangan' => $data['keterangan'] ?? null,
            'status_verifikasi' => 'Menunggu',
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'alamat' => $data['alamat'] ?? null,
            'foto' => $photoPath,
            'waktu' => $data['waktu'] ?? Carbon::now(),
        ];
        if (($data['tipe'] ?? null) === 'CUTI') {
            $attributes['tanggal_selesai'] = $data['tanggal_selesai'];
        }
        if ($pdfPath !== null) {
            $attributes['berkas_pdf'] = $pdfPath;
        }

        return DinasLuar::create($attributes);
    }

    /**
     * Verifikasi pengajuan dinas luar oleh Kasi atau Admin.
     */
    public function verify(DinasLuar $dl, string $status, User $verifier): bool
    {
        DB::beginTransaction();
        try {
            $dl->update([
                'status_verifikasi' => $status,
                'verified_by' => $verifier->id,
                'verified_at' => Carbon::now(),
            ]);

            // Satu pengajuan cuti dapat mencakup beberapa tanggal kalender.
            if ($status === 'Disetujui' && $dl->user && $dl->user->pin) {
                for ($day = $dl->waktu->copy()->startOfDay(), $last = ($dl->tanggal_selesai ?? $dl->waktu)->copy()->startOfDay(); $day->lte($last); $day->addDay()) {
                    $attendance = Attendance::firstOrNew([
                        'pin' => $dl->user->pin,
                        'tanggal' => $day->toDateString(),
                    ]);
                    $attendance->keterangan = $dl->tipe;
                    $attendance->save();
                }
            } elseif ($status === 'Ditolak' && $dl->user && $dl->user->pin) {
                $nationalHolidays = app(\App\Services\Attendance\NationalHolidayService::class);
                for ($day = $dl->waktu->copy()->startOfDay(), $last = ($dl->tanggal_selesai ?? $dl->waktu)->copy()->startOfDay(); $day->lte($last); $day->addDay()) {
                    $date = $day->toDateString();
                    $attendance = Attendance::where('pin', $dl->user->pin)->where('tanggal', $date)->first();
                    if ($attendance?->keterangan === $dl->tipe && ($attendance->absen_masuk || $attendance->absen_pulang)) {
                        $attendance->keterangan = 'WFO';
                        $attendance->save();
                        continue;
                    }
                    if ($day->isWeekend() || $nationalHolidays->isHoliday($day)) {
                        if ($attendance?->keterangan === $dl->tipe && !$attendance->absen_masuk && !$attendance->absen_pulang) {
                            $attendance->keterangan = 'Belum Ada Data';
                            $attendance->save();
                        }
                        continue;
                    }
                    $isPastOrCutoff = ($date < Carbon::today()->toDateString()) ||
                        ($date === Carbon::today()->toDateString() && (int) Carbon::now()->format('H') >= 17);
                    if ($isPastOrCutoff && (!$attendance || (empty($attendance->absen_masuk) && empty($attendance->absen_pulang)))) {
                        $attendance ??= new Attendance(['pin' => $dl->user->pin, 'tanggal' => $date]);
                        $attendance->keterangan = 'ALPA';
                        $attendance->save();
                    } elseif ($attendance?->keterangan === $dl->tipe && !$attendance->absen_masuk && !$attendance->absen_pulang) {
                        $attendance->keterangan = 'Belum Ada Data';
                        $attendance->save();
                    }
                }
            }

            DB::commit();
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Verifikasi massal untuk beberapa pengajuan dinas luar sekaligus.
     */
    public function verifyBulk(array $ids, string $status, User $verifier): int
    {
        $dls = DinasLuar::whereIn('id', $ids)
            ->where('status_verifikasi', 'Menunggu')
            ->get();
        $updated = 0;

        foreach ($dls as $dl) {
            $this->verify($dl, $status, $verifier);
            $updated++;
        }

        return $updated;
    }

    /**
     * Kompresi otomatis berkas dokumen PDF berukuran > 10MB sebelum disimpan ke storage.
     */
    protected function compressAndStorePdf(UploadedFile $file, string $filename): string
    {
        $realPath = $file->getRealPath();
        $targetPath = 'dinas_luar/' . $filename;
        $content = @file_get_contents($realPath);

        if ($content === false || !str_starts_with($content, '%PDF-')) {
            return $file->storeAs('dinas_luar', $filename, 'public');
        }

        // Kompresi stream PDF yang belum terkompresi menggunakan zlib / FlateDecode
        $compressedContent = preg_replace_callback(
            '/<<([^>]*)>>\s*stream[\r\n]+(.*?)[\r\n]+endstream/s',
            function ($matches) {
                $dict = $matches[1];
                $stream = $matches[2];

                if (!str_contains($dict, '/Filter') && strlen($stream) > 1024 && function_exists('gzcompress')) {
                    $deflated = gzcompress($stream, 9);
                    if ($deflated !== false && strlen($deflated) < strlen($stream)) {
                        $newDict = preg_replace('/\/Length\s+\d+/', '/Length ' . strlen($deflated), $dict);
                        if (!str_contains($newDict, '/Filter')) {
                            $newDict .= ' /Filter /FlateDecode';
                        }
                        return '<<' . $newDict . '>> stream' . "\n" . $deflated . "\n" . 'endstream';
                    }
                }
                return $matches[0];
            },
            $content
        );

        $finalContent = ($compressedContent !== null && strlen($compressedContent) < strlen($content))
            ? $compressedContent
            : $content;

        Storage::disk('public')->put($targetPath, $finalContent);

        return $targetPath;
    }

    /**
     * Kompresi otomatis gambar berukuran > 10MB sebelum disimpan ke storage.
     */
    protected function compressAndStoreImage(UploadedFile $file, string $filename): string
    {
        $realPath = $file->getRealPath();
        $imageInfo = @getimagesize($realPath);
        if (!$imageInfo) {
            return $file->storeAs('dinas_luar', $filename, 'public');
        }

        $mime = $imageInfo['mime'];
        $srcImage = match ($mime) {
            'image/jpeg', 'image/jpg' => @imagecreatefromjpeg($realPath),
            'image/png' => @imagecreatefrompng($realPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($realPath) : null,
            default => null,
        };

        if (!$srcImage) {
            return $file->storeAs('dinas_luar', $filename, 'public');
        }

        $origWidth = imagesx($srcImage);
        $origHeight = imagesy($srcImage);
        $maxDimension = 1920;

        if ($origWidth > $maxDimension || $origHeight > $maxDimension) {
            if ($origWidth > $origHeight) {
                $newWidth = $maxDimension;
                $newHeight = (int) round(($origHeight * $maxDimension) / $origWidth);
            } else {
                $newHeight = $maxDimension;
                $newWidth = (int) round(($origWidth * $maxDimension) / $origHeight);
            }
        } else {
            $newWidth = $origWidth;
            $newHeight = $origHeight;
        }

        $destImage = imagecreatetruecolor($newWidth, $newHeight);

        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($destImage, false);
            imagesavealpha($destImage, true);
        }

        imagecopyresampled($destImage, $srcImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

        $tempPath = tempnam(sys_get_temp_dir(), 'dl_compress_');
        if ($mime === 'image/png') {
            imagepng($destImage, $tempPath, 7);
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            imagewebp($destImage, $tempPath, 80);
        } else {
            imagejpeg($destImage, $tempPath, 80);
        }

        imagedestroy($srcImage);
        imagedestroy($destImage);

        $targetPath = 'dinas_luar/' . $filename;
        Storage::disk('public')->put($targetPath, file_get_contents($tempPath));
        @unlink($tempPath);

        return $targetPath;
    }
}
