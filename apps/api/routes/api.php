<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AiAssistantController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BmkgController;
use App\Http\Controllers\Api\BpsIndicatorController;
use App\Http\Controllers\Api\ClimateController;
use App\Http\Controllers\Api\DashboardAnalyticsController;
use App\Http\Controllers\Api\DistrictController;
use App\Http\Controllers\Api\ExtPriceController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OptController;
use App\Http\Controllers\Api\OptProposalController;
use App\Http\Controllers\Api\PeriodController;
use App\Http\Controllers\Api\PestClusterController;
use App\Http\Controllers\Api\PhenomenonController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SlsController;
use App\Http\Controllers\Api\StrategicDataController;
use App\Http\Controllers\Api\UserController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

// Health Check
Route::get('/health', HealthController::class)->name('api.health');

// Autentikasi Publik
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->name('auth.login');
});

// Master Wilayah (Publik / Referensi Form)
Route::prefix('districts')->group(function () {
    Route::get('/', [DistrictController::class, 'index'])->name('districts.index');
    Route::get('/{district}/villages', [DistrictController::class, 'villages'])->name('districts.villages');
    Route::get('/{district}/sls-stats', [SlsController::class, 'statsByDistrict'])->name('districts.sls-stats');
    Route::get('/{district}/sls-geo', [SlsController::class, 'geoByDistrict'])->name('districts.sls-geo');
});
Route::get('/villages/{village}/sls', [SlsController::class, 'byVillage'])->name('villages.sls');
Route::get('/villages/{village}/sls-geo', [SlsController::class, 'geoByVillage'])->name('villages.sls-geo');
Route::get('/regions/locate', [DistrictController::class, 'locate'])
    ->middleware('throttle:60,1')
    ->name('regions.locate');
Route::get('/regions/summary', [DistrictController::class, 'summary'])->name('regions.summary');

// Master OPT (Baca Publik untuk Form Draf)
Route::prefix('opts')->group(function () {
    Route::get('/', [OptController::class, 'index'])->name('opts.index');
    Route::get('/{opt}', [OptController::class, 'show'])->name('opts.show');
});

// Endpoint Terautentikasi (Sanctum)
Route::middleware(['auth:sanctum', 'password.changed', 'ai.readonly'])->group(function () {
    // Asisten data AI (read-only, asinkron) — sidecar Agent Squad di apps/ai.
    Route::middleware('permission:dashboard.view')->prefix('v1/ai')->group(function () {
        Route::get('/status', [AiAssistantController::class, 'status'])->name('ai.status');
        Route::get('/queries', [AiAssistantController::class, 'index'])->name('ai.queries.index');
        Route::post('/queries', [AiAssistantController::class, 'ask'])->name('ai.queries.store');
        Route::get('/queries/{aiQuery}', [AiAssistantController::class, 'show'])->name('ai.queries.show');
    });

    // Audit Log Sistem (khusus pemegang permission audit.view)
    Route::middleware('permission:audit.view')->get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

    // Notifikasi In-App
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    });

    // Profil & Sesi
    Route::prefix('auth')->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/change-password', [AuthController::class, 'changePassword'])->name('auth.change-password');
        Route::put('/theme', [AuthController::class, 'updateTheme'])->name('auth.theme');
    });

    // Manajemen Pengguna (Khusus Admin)
    Route::middleware('permission:users.manage')->prefix('users')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('users.index');
        Route::post('/', [UserController::class, 'store'])->name('users.store');
        Route::get('/{user}', [UserController::class, 'show'])->name('users.show');
        Route::put('/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/{user}/toggle-active', [UserController::class, 'toggleStatus'])->name('users.toggle-active');
        Route::post('/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });

    // Manajemen Master OPT (Hanya Admin & Operator)
    Route::middleware('permission:opts.manage')->prefix('opts')->group(function () {
        Route::post('/', [OptController::class, 'store'])->name('opts.store');
        Route::put('/{opt}', [OptController::class, 'update'])->name('opts.update');
        Route::post('/{opt}/photo', [OptController::class, 'uploadPhoto'])->name('opts.photo');
        Route::delete('/{opt}', [OptController::class, 'destroy'])->name('opts.destroy');
    });

    // Data Referensi BPS (v1) — P0-1
    Route::prefix('v1/reference')->group(function () {
        Route::get('/ksa', [ReferenceController::class, 'ksaIndex'])
            ->middleware('permission:reference-data.view')->name('reference.ksa.index');
        Route::get('/ksa-phases', [ReferenceController::class, 'ksaPhases'])
            ->middleware('permission:reference-data.view')->name('reference.ksa-phases');
        Route::get('/crop-phases', [ReferenceController::class, 'cropPhases'])
            ->middleware('permission:reference-data.view')->name('reference.crop-phases');
        Route::get('/commodities', [ReferenceController::class, 'commodities'])
            ->middleware('permission:reference-data.view')->name('reference.commodities');
        // Prakiraan cuaca BMKG (data terbuka; atribusi wajib) — ringkasan per kecamatan.
        Route::get('/bmkg/forecast', [BmkgController::class, 'forecast'])
            ->middleware('permission:reference-data.view')->name('reference.bmkg.forecast');
        Route::get('/bmkg/alerts', [BmkgController::class, 'alerts'])
            ->middleware('permission:reference-data.view')->name('reference.bmkg.alerts');
        // Harga bahan pokok SISKAPERBAPO (Disperindag Jatim) — rata-rata kab/kota tingkat konsumen.
        Route::get('/prices/items', [ExtPriceController::class, 'items'])
            ->middleware(['permission:reference-data.view', 'role:'.User::BPS_DATA_ROLES])->name('reference.prices.items');
        Route::get('/prices/series', [ExtPriceController::class, 'series'])
            ->middleware(['permission:reference-data.view', 'role:'.User::BPS_DATA_ROLES])->name('reference.prices.series');
        // Cuaca harian/bulanan historis (estimasi ERA5 via Open-Meteo) per kecamatan/kabupaten.
        Route::get('/climate/series', [ClimateController::class, 'series'])
            ->middleware(['permission:reference-data.view', 'role:'.User::BPS_DATA_ROLES])->name('reference.climate.series');
        // Inflasi & IHK Kabupaten Jember (tabel dinamis WebAPI BPS).
        Route::get('/inflation/series', [BpsIndicatorController::class, 'inflation'])
            ->middleware(['permission:reference-data.view', 'role:'.User::BPS_DATA_ROLES])->name('reference.inflation.series');
        // Data strategis BPS (KSA, ATAP, fase padi, provitas, ubinan, fenomena).
        Route::get('/bps-stats', [StrategicDataController::class, 'stats'])
            ->middleware(['permission:reference-data.view', 'role:'.User::BPS_DATA_ROLES])->name('reference.bps-stats');
        Route::get('/bps-stats/ranking', [StrategicDataController::class, 'ranking'])
            ->middleware(['permission:reference-data.view', 'role:'.User::BPS_DATA_ROLES])->name('reference.bps-stats.ranking');
        Route::get('/ubinan', [StrategicDataController::class, 'ubinanSummary'])
            ->middleware(['permission:reference-data.view', 'role:'.User::BPS_DATA_ROLES])->name('reference.ubinan');
        Route::get('/ubinan/points', [StrategicDataController::class, 'ubinanPoints'])
            ->middleware(['permission:reference-data.view', 'role:'.User::BPS_DATA_ROLES])->name('reference.ubinan.points');
        Route::get('/bps-phenomena', [StrategicDataController::class, 'bpsPhenomena'])
            ->middleware('permission:reference-data.view')->name('reference.bps-phenomena');
        Route::get('/metadata', [ReferenceController::class, 'metadata'])
            ->middleware('permission:reference-data.view')->name('reference.metadata');
        Route::get('/imports', [ReferenceController::class, 'imports'])
            ->middleware('permission:reference-data.view')->name('reference.imports');
        Route::post('/ksa/import', [ReferenceController::class, 'ksaImport'])
            ->middleware('permission:reference-data.manage')->name('reference.ksa.import');
        Route::post('/lbs/import', [ReferenceController::class, 'lbsImport'])
            ->middleware('permission:reference-data.manage')->name('reference.lbs.import');
        Route::post('/bps-releases/import', [ReferenceController::class, 'bpsReleasesImport'])
            ->middleware('permission:reference-data.manage')->name('reference.bps-releases.import');
    });

    // Penutupan periode & snapshot (J-3)
    Route::get('/v1/periods', [PeriodController::class, 'index'])
        ->middleware('permission:dashboard.view')->name('periods.index');
    Route::post('/v1/periods/close', [PeriodController::class, 'close'])
        ->middleware('permission:periods.close')->name('periods.close');
    Route::post('/v1/periods/{closure}/reopen', [PeriodController::class, 'reopen'])
        ->middleware('permission:periods.close')->name('periods.reopen');

    // Analitik & evaluasi akurasi (v1)
    Route::prefix('v1/analytics')->group(function () {
        Route::get('/accuracy', [AnalyticsController::class, 'accuracy'])
            ->middleware('permission:dashboard.view')->name('analytics.accuracy');
        Route::get('/dashboard-summary', [DashboardAnalyticsController::class, 'summary'])
            ->middleware('permission:dashboard.view')->name('analytics.dashboard-summary');
        Route::get('/mitra-workload', [AnalyticsController::class, 'mitraWorkload'])
            ->middleware('permission:reports.verify|periods.close')->name('analytics.mitra-workload');
        Route::get('/monitoring', [AnalyticsController::class, 'monitoring'])
            ->middleware('permission:reports.verify|periods.close')->name('analytics.monitoring');
        Route::get('/harvest-outlook', [StrategicDataController::class, 'harvestOutlook'])
            ->middleware(['permission:reference-data.view', 'role:'.User::BPS_DATA_ROLES])->name('analytics.harvest-outlook');
        Route::get('/rice-balance', [StrategicDataController::class, 'riceBalance'])
            ->middleware(['permission:reference-data.view', 'role:'.User::BPS_DATA_ROLES])->name('analytics.rice-balance');
    });

    // Template fenomena pendukung PDRB (v1) — P2-1
    Route::get('/v1/phenomena/pdrb', [PhenomenonController::class, 'pdrb'])
        ->middleware('permission:dashboard.view')->name('phenomena.pdrb');
    Route::get('/v1/phenomena/district-geo', [PhenomenonController::class, 'districtGeo'])
        ->middleware('permission:dashboard.view')->name('phenomena.v1.district-geo');
    Route::get('/v1/phenomena/trend', [PhenomenonController::class, 'trend'])
        ->middleware('permission:dashboard.view')->name('phenomena.v1.trend');

    // Rekapitulasi & narasi fenomena BPS (KSA / Ubinan / PDRB)
    Route::prefix('phenomena')->group(function () {
        Route::get('/district-geo', [PhenomenonController::class, 'districtGeo'])
            ->middleware('permission:dashboard.view')->name('phenomena.district-geo');
        Route::get('/trend', [PhenomenonController::class, 'trend'])
            ->middleware('permission:dashboard.view')->name('phenomena.trend');
        Route::get('/summary', [PhenomenonController::class, 'summary'])
            ->middleware('permission:dashboard.view')->name('phenomena.summary');
        Route::get('/export', [PhenomenonController::class, 'export'])
            ->middleware('permission:exports.generate')->name('phenomena.export');
        Route::get('/export-xlsx', [PhenomenonController::class, 'exportXlsx'])
            ->middleware('permission:exports.generate')->name('phenomena.export.xlsx');
        // Ekspor data mikro (mengandung nomor laporan & identitas lapangan).
        Route::get('/export-microdata', [PhenomenonController::class, 'export'])
            ->middleware('permission:exports.microdata')->name('phenomena.export.microdata');
    });

    // Usulan OPT dari lapangan
    Route::prefix('opt-proposals')->group(function () {
        Route::get('/', [OptProposalController::class, 'index'])->name('opt-proposals.index');
        Route::post('/', [OptProposalController::class, 'store'])->middleware('permission:opt-proposals.create')->name('opt-proposals.store');
        Route::post('/{optProposal}/approve', [OptProposalController::class, 'approve'])->middleware('permission:opt-proposals.review')->name('opt-proposals.approve');
        Route::post('/{optProposal}/reject', [OptProposalController::class, 'reject'])->middleware('permission:opt-proposals.review')->name('opt-proposals.reject');
    });

    // Modul Pelaporan (Fase 2: Hama & Irigasi)
    Route::prefix('reports')->group(function () {
        // Baca laporan: wajib permission reports.view; cakupan data per peran di controller.
        Route::middleware('permission:reports.view')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('reports.index');
            Route::get('/metrics', [ReportController::class, 'metrics'])->name('reports.metrics');
            Route::get('/pest-clusters', [PestClusterController::class, 'index'])->name('reports.pest-clusters');
            Route::get('/{report}', [ReportController::class, 'show'])->name('reports.show');
            Route::get('/{report}/followups', [ReportController::class, 'indexFollowups'])->name('reports.followups.index');
            Route::get('/{report}/weather-comparison', [ReportController::class, 'weatherComparison'])->name('reports.weather-comparison');
        });
        Route::post('/', [ReportController::class, 'store'])->name('reports.store')->middleware('permission:reports.create');
        Route::put('/{report}', [ReportController::class, 'update'])->name('reports.update')->middleware('permission:reports.update');
        Route::delete('/{report}', [ReportController::class, 'destroy'])->name('reports.destroy')->middleware('permission:reports.delete');
        Route::post('/{report}/submit', [ReportController::class, 'submit'])->name('reports.submit')->middleware('permission:reports.submit');
        Route::post('/{report}/photos', [ReportController::class, 'uploadPhoto'])->name('reports.photos')->middleware('permission:reports.create');
        Route::delete('/{report}/photos/{photo}', [ReportController::class, 'destroyPhoto'])->name('reports.photos.destroy')->middleware('permission:reports.create')->scopeBindings();
        Route::post('/{report}/followups', [ReportController::class, 'storeFollowup'])->name('reports.followups.store')->middleware('permission:reports.view');

        // Verifikasi & Penolakan Laporan (Admin, Operator, Statistisi)
        Route::middleware('permission:reports.verify')->group(function () {
            Route::post('/{report}/verify', [ReportController::class, 'verify'])->name('reports.verify');
            Route::post('/{report}/reject', [ReportController::class, 'reject'])->name('reports.reject');
        });

        // Arsip Laporan (Admin, Operator)
        Route::post('/{report}/archive', [ReportController::class, 'archive'])->name('reports.archive')->middleware('permission:reports.archive');
    });
});
