<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tarik log mesin pada awal dan akhir hari kerja dalam waktu Jakarta.
Schedule::command('attendance:sync-machine')->weekdays()->at('09:00')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('attendance:sync-machine')->weekdays()->at('17:00')->timezone('Asia/Jakarta')->withoutOverlapping();

// Beri waktu sinkronisasi sore selesai sebelum menandai pegawai tanpa scan sebagai ALPA.
Schedule::command('attendance:mark-absent')->weekdays()->at('17:10')->timezone('Asia/Jakarta');
