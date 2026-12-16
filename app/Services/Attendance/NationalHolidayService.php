<?php

namespace App\Services\Attendance;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class NationalHolidayService
{
    private const SOURCE = 'indonesian-holidays-skb-national-and-joint-leave';

    public function forYear(int $year): ?array
    {
        $rows = DB::table('kalender_hari_libur')->whereBetween('tanggal', ["{$year}-01-01", "{$year}-12-31"])->orderBy('tanggal')->get();
        if ($rows->isNotEmpty()) {
            $dates = [];
            $types = [];
            foreach ($rows as $row) {
                $label = ($row->jenis === 'joint_leave' ? 'Cuti Bersama' : 'Libur Nasional') . ': ' . $row->nama;
                $dates[$row->tanggal][] = $label . ($row->sumber === 'admin' ? ' (Admin)' : '');
                $types[$row->tanggal][] = $row->jenis;
            }
            return ['year' => $year, 'source' => self::SOURCE, 'dates' => array_map(fn ($labels) => implode(' / ', array_unique($labels)), $dates), 'types' => $types, 'pulled_at' => $rows->max('updated_at')];
        }
        $calendar = Cache::store('file')->get("national_holidays_id_{$year}");

        return is_array($calendar) && in_array($calendar['source'] ?? null, [self::SOURCE, 'indonesian-holidays-skb'], true) ? $calendar : null;
    }

    public function isHoliday(Carbon $date): bool
    {
        return isset(($this->forYearOrPull($date->year) ?? [])['dates'][$date->toDateString()]);
    }

    /** Ambil kalender bila belum tersedia; kegagalan API tidak menggagalkan halaman. */
    public function forYearOrPull(int $year): ?array
    {
        $calendar = $this->forYear($year);
        $failureKey = "national_holidays_id_failed_{$year}_skb_joint_leave";
        if (DB::table('kalender_hari_libur')->whereBetween('tanggal', ["{$year}-01-01", "{$year}-12-31"])->where('sumber', 'api')->exists() || Cache::store('file')->has($failureKey)) {
            return $calendar;
        }

        try {
            return $this->pull($year);
        } catch (\Throwable $exception) {
            Cache::store('file')->put($failureKey, true, now()->addMinutes(30));
            report($exception);

            return $calendar;
        }
    }

    public function forReminder(int $year): ?array
    {
        return $this->forYearOrPull($year);
    }

    public function pull(int $year): array
    {
        $response = Http::acceptJson()->withOptions([
            'verify' => base_path('resources/certs/cacert.pem'),
        ])->timeout(15)->get("https://indonesian-holidays.ahrulsyamil.com/holidays/{$year}");
        $payload = $response->json();
        if (! $response->successful() || ! is_array($payload)
            || (int) ($payload['meta']['year'] ?? 0) !== $year
            || ! is_array($payload['data'] ?? null) || ! array_is_list($payload['data'])) {
            throw new RuntimeException("API hari libur Indonesia gagal atau belum menyediakan tahun {$year} (HTTP {$response->status()}). Kalender sebelumnya tetap digunakan.");
        }

        $dates = [];
        $types = [];
        foreach ($payload['data'] as $item) {
            if (! is_array($item)) {
                throw new RuntimeException('API mengirim data hari libur yang tidak valid. Kalender sebelumnya tetap digunakan.');
            }
            $type = $item['type'] ?? null;
            if (! in_array($type, ['national_holiday', 'joint_leave'], true)
                || ($type === 'national_holiday' && ($item['is_national'] ?? false) !== true)) {
                throw new RuntimeException('API mengirim jenis hari libur yang tidak valid. Kalender sebelumnya tetap digunakan.');
            }
            $date = $item['date'] ?? '';
            if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
                || ! Carbon::hasFormat($date, 'Y-m-d') || (int) substr($date, 0, 4) !== $year) {
                throw new RuntimeException('API hari libur mengirim tanggal yang tidak valid. Kalender sebelumnya tetap digunakan.');
            }
            $name = trim((string) ($item['name'] ?? '')) ?: ($type === 'joint_leave' ? 'Cuti Bersama' : 'Hari Libur Nasional');
            $label = ($type === 'joint_leave' ? 'Cuti Bersama' : 'Libur Nasional') . ': ' . $name;
            $dates[$date] ??= [];
            $types[$date] ??= [];
            if (! in_array($label, $dates[$date], true)) {
                $dates[$date][] = $label;
            }
            if (! in_array($type, $types[$date], true)) {
                $types[$date][] = $type;
            }
        }
        if ($dates === []) {
            throw new RuntimeException('API tidak mengirim hari libur nasional atau cuti bersama. Kalender sebelumnya tetap digunakan.');
        }
        ksort($dates);
        ksort($types);
        $calendar = ['year' => $year, 'source' => self::SOURCE, 'dates' => array_map(fn ($labels) => implode(' / ', $labels), $dates), 'types' => $types, 'pulled_at' => now()->toIso8601String()];
        DB::transaction(function () use ($year, $payload) {
            DB::table('kalender_hari_libur')->whereBetween('tanggal', ["{$year}-01-01", "{$year}-12-31"])->where('sumber', 'api')->delete();
            foreach ($payload['data'] as $item) {
                DB::table('kalender_hari_libur')->insertOrIgnore([
                    'tanggal' => $item['date'], 'jenis' => $item['type'], 'nama' => trim((string) ($item['name'] ?? '')) ?: 'Hari Libur',
                    'sumber' => 'api', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        Cache::store('file')->forever("national_holidays_id_{$year}", $calendar);

        return $this->forYear($year) ?? $calendar;
    }
}
