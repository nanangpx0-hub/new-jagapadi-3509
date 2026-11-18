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
