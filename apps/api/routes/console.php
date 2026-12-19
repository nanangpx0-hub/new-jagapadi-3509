<?php

use App\Jobs\FetchBpsReleases;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// P3-5: integrasi WebAPI BPS (bukan scraping) — penarikan rilis ARAM/ATAP bulanan.
Schedule::job(new FetchBpsReleases((int) now()->year))->monthlyOn(1, '02:00')->timezone('Asia/Jakarta');

// Prakiraan cuaca BMKG per desa (API data terbuka, bukan scraping), 2x sehari.
// Berjalan ±5 menit. TANPA runInBackground: di Windows proses latar belakang ikut
// dihentikan saat tugas Task Scheduler selesai. Task dipasang dengan instans paralel
// agar jadwal menit berikutnya tetap jalan; withoutOverlapping mencegah duplikasi.
foreach ((array) config('bmkg.schedule_times', ['07:30', '19:30']) as $time) {
    Schedule::command('bmkg:fetch-forecasts')
        ->dailyAt((string) $time)
        ->timezone('Asia/Jakarta')
        ->withoutOverlapping(30)
        ->name('bmkg-forecasts-'.$time);
}

// Harga konsumen bahan pokok SISKAPERBAPO (Disperindag Jatim): kemarin & hari ini.
Schedule::command('ext:siskaperbapo')
    ->dailyAt('19:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(60)
    ->name('siskaperbapo-harian');

// Cuaca harian historis ERA5 (Open-Meteo) per kecamatan: lanjut dari data terakhir, mingguan.
Schedule::command('ext:climate-era5')
    ->weeklyOn(1, '03:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(60)
    ->name('climate-era5-mingguan');

// Curah hujan CHIRPS per poligon kecamatan (ClimateSERV); data final tertunda ±7 minggu -> bulanan.
Schedule::command('ext:climate-chirps')
    ->monthlyOn(5, '04:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(120)
    ->name('climate-chirps-bulanan');

// Peringatan dini cuaca BMKG (CAP nowcasting) untuk Jember, tiap 15 menit.
Schedule::command('bmkg:fetch-alerts')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->name('bmkg-peringatan');

// Inflasi & IHK Jember (WebAPI BPS): rilis awal bulan -> tarik tahun lalu & tahun ini tiap tgl 3 dan 10.
foreach ([3, 10] as $day) {
    Schedule::command('bps:inflasi')
        ->monthlyOn($day, '09:00')
        ->timezone('Asia/Jakarta')
        ->withoutOverlapping(60)
        ->name('bps-inflasi-'.$day);
}

// Pekerja antrean (QUEUE_CONNECTION=database) tanpa proses permanen: setiap menit
// memproses job yang menunggu lalu berhenti. Penjadwal dipicu Task Scheduler
// Windows "JAGAPADI Laravel Scheduler" (scripts/windows/pasang-penjadwal-laravel.ps1).
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3 --backoff=30')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->name('queue-worker');

// Pekerja antrean asisten AI (antrean `ai`, terpisah agar inferensi LLM yang lambat tidak
// menahan job lain). Hanya aktif bila AI_ENABLED=true. tries=1: pertanyaan tidak diulang otomatis.
Schedule::command('queue:work --queue='.config('ai.queue').' --stop-when-empty --max-time=50 --tries=1 --timeout='.((int) config('ai.timeout') + 30))
    ->everyMinute()
    ->withoutOverlapping(10)
    ->when(fn (): bool => (bool) config('ai.enabled'))
    ->name('queue-worker-ai');
