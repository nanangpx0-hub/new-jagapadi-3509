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

// Pekerja antrean (QUEUE_CONNECTION=database) tanpa proses permanen: setiap menit
// memproses job yang menunggu lalu berhenti. Penjadwal dipicu Task Scheduler
// Windows "JAGAPADI Laravel Scheduler" (scripts/windows/pasang-penjadwal-laravel.ps1).
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3 --backoff=30')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->name('queue-worker');
