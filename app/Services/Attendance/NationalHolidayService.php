<?php

namespace App\Services\Attendance;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class NationalHolidayService
{
    private const SOURCE = 'indonesian-holidays-skb';

    public function forYear(int $year): ?array
    {
        $calendar = Cache::store('file')->get("national_holidays_id_{$year}");

        return is_array($calendar) && ($calendar['source'] ?? null) === self::SOURCE ? $calendar : null;
    }

    public function isHoliday(Carbon $date): bool
    {
        return isset(($this->forYear($date->year) ?? [])['dates'][$date->toDateString()]);
    }

    /** Ambil kalender saat Reminder dibuka; kegagalan API tidak menggagalkan halaman. */
    public function forReminder(int $year): ?array
    {
        $calendar = $this->forYear($year);
        $failureKey = "national_holidays_id_failed_{$year}_skb";
        if ($calendar || Cache::store('file')->has($failureKey)) {
            return $calendar;
        }

        try {
            return $this->pull($year);
        } catch (\Throwable $exception) {
            Cache::store('file')->put($failureKey, true, now()->addMinutes(30));
            report($exception);

            return null;
        }
    }

    public function pull(int $year): array
    {
        $response = Http::acceptJson()->withOptions([
            'verify' => base_path('resources/certs/cacert.pem'),
        ])->timeout(15)->get("https://indonesian-holidays.ahrulsyamil.com/holidays/{$year}", [
            'type' => 'national_holiday',
        ]);
        $payload = $response->json();
        if (! $response->successful() || ! is_array($payload)
            || (int) ($payload['meta']['year'] ?? 0) !== $year
            || ! is_array($payload['data'] ?? null) || ! array_is_list($payload['data'])) {
            throw new RuntimeException("API hari libur Indonesia gagal atau belum menyediakan tahun {$year} (HTTP {$response->status()}). Kalender sebelumnya tetap digunakan.");
        }

        $dates = [];
        foreach ($payload['data'] as $item) {
            if (! is_array($item) || ($item['type'] ?? null) !== 'national_holiday'
                || ($item['is_national'] ?? false) !== true) {
                throw new RuntimeException('API mengirim entri yang bukan libur nasional. Kalender sebelumnya tetap digunakan.');
            }
            $date = $item['date'] ?? '';
            if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
                || ! Carbon::hasFormat($date, 'Y-m-d') || (int) substr($date, 0, 4) !== $year) {
                throw new RuntimeException('API hari libur mengirim tanggal yang tidak valid. Kalender sebelumnya tetap digunakan.');
            }
            $dates[$date] = trim((string) ($item['name'] ?? '')) ?: 'Hari Libur Nasional';
        }
        if ($dates === []) {
            throw new RuntimeException('API hari libur tidak mengirim libur nasional. Kalender sebelumnya tetap digunakan.');
        }
        ksort($dates);
        $calendar = ['year' => $year, 'source' => self::SOURCE, 'dates' => $dates, 'pulled_at' => now()->toIso8601String()];
        Cache::store('file')->forever("national_holidays_id_{$year}", $calendar);

        return $calendar;
    }
}
