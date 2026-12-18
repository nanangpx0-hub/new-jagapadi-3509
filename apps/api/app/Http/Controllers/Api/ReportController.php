<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Commodity;
use App\Models\CropPhase;
use App\Models\KsaPhase;
use App\Models\Report;
use App\Models\ReportPestFollowup;
use App\Models\ReportPhoto;
use App\Models\Sls;
use App\Models\User;
use App\Models\Village;
use App\Services\ImageProcessor;
use App\Services\PrivacyService;
use App\Services\ReportService;
use App\Services\WeatherComparisonService;
use App\Support\Kamus;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReportController extends Controller
{
    private const MAX_PHOTOS_PER_REPORT = 5;

    public function __construct(
        private readonly ReportService $reportService,
        private readonly ImageProcessor $imageProcessor,
        private readonly PrivacyService $privacyService,
    ) {}

    /**
     * Menampilkan daftar laporan dengan filter dan pembatasan hak akses berbasis peran (RBAC).
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Report::with([
            'pestDetail.opt',
            'irrigationDetail',
            'fertilizerDetail',
            'harvestDetail',
            'weatherDetail',
            'equipmentDetail',
            'district',
            'village',
            'sls',
            'user:id,name,email,institution',
        ])
            ->latest('report_date');

        // Scoping data berdasarkan peran (default-deny: role tak dikenal hanya laporan sendiri)
        $this->applyReportScope($query, $user);

        // Filter Tambahan
        // Pengawas melihat semua laporan; mine=1 menyaring laporan buatannya sendiri.
        if ($request->boolean('mine')) {
            $query->where('user_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        // Tampilan dashboard/peta: hanya laporan yang sudah divalidasi.
        if ($request->boolean('verified_only')) {
            $query->whereIn('status', Report::AGGREGATABLE_STATUSES);
        }

        if ($request->filled('report_type')) {
            $query->where('report_type', $request->query('report_type'));
        }

        if ($request->filled('district_id')) {
            $query->where('district_id', $request->query('district_id'));
        }

        if ($request->filled('village_id')) {
            $query->where('village_id', $request->query('village_id'));
        }

        if ($request->filled('institution')) {
            $institution = (string) $request->query('institution');
            if (in_array($institution, User::INSTITUTIONS, true)) {
                $query->whereHas('user', fn ($q) => $q->where('institution', $institution));
            } else {
                $query->whereRaw('1 = 0');
            }
        }
        if ($request->boolean('has_quality_flags')) {
            $query->whereJsonLength('quality_flags', '>', 0);
        }

        // Peta sebaran: hanya laporan yang punya titik GPS.
        if ($request->boolean('has_coordinates')) {
            $query->whereNotNull('latitude')->whereNotNull('longitude');
        }

        if ($request->filled('intensity_level')) {
            $intensity = (string) $request->query('intensity_level');
            $query->whereHas('pestDetail', fn (Builder $q) => $q->where('intensity_level', $intensity));
        }

        $this->applyPeriodFilters($query, $request);

        // Ukuran halaman dapat dipilih klien (5–100), default 15 agar perilaku lama tetap sama.
        $perPage = min(100, max(5, (int) $request->query('per_page', 15)));
        $reports = $query->paginate($perPage);
        $items = $user->requiresViewerPrivacy()
            ? array_map(function (Report $report) use ($user): array {
                if ($report->user_id !== $user->id) {
                    return $this->privacyService->sanitizeReport($report->toArray());
                }

                return $report->toArray();
            }, $reports->items())
            : $reports->items();

        return response()->json([
            'status' => 'ok',
            'data' => $items,
            'meta' => [
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
                'per_page' => $reports->perPage(),
                'total' => $reports->total(),
            ],
        ]);
    }

    /**
     * Metrik ringkas untuk kartu KPI halaman Laporan (menghormati filter aktif).
     * Luas terdampak: SUM affected_area_ha laporan yang sudah divalidasi (Diverifikasi/Diarsipkan).
     */
    public function metrics(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $scoped = function () use ($user, $request): Builder {
            $query = Report::query()
                ->tap(fn ($q) => $this->applyReportScope($q, $user))
                ->when($request->boolean('mine'), fn ($q) => $q->where('user_id', $user->id))
                ->when($request->filled('report_type'), fn ($q) => $q->where('report_type', $request->query('report_type')))
                ->when($request->filled('district_id'), fn ($q) => $q->where('district_id', $request->query('district_id')))
                ->when($request->filled('institution'), function ($q) use ($request): void {
                    $institution = (string) $request->query('institution');
                    if (in_array($institution, User::INSTITUTIONS, true)) {
                        $q->whereHas('user', fn ($qq) => $qq->where('institution', $institution));
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                });
            $this->applyPeriodFilters($query, $request);

            return $query;
        };

        $affected = (float) $scoped()
            ->whereIn('reports.status', Report::AGGREGATABLE_STATUSES)
            ->join('report_pest_details', 'reports.id', '=', 'report_pest_details.report_id')
            ->sum('report_pest_details.affected_area_ha');

        return response()->json([
            'status' => 'ok',
            'data' => [
                'total' => (int) ($scoped)()->count(),
                'submitted' => (int) $scoped()->where('status', 'Submitted')->count(),
                'diverifikasi' => (int) $scoped()->where('status', 'Diverifikasi')->count(),
                'ditolak' => (int) $scoped()->where('status', 'Ditolak')->count(),
                'draf' => (int) $scoped()->where('status', 'Draf')->count(),
                'affected_area_ha' => round($affected, 2),
            ],
        ]);
    }

    /**
     * Filter periode BPS (tahun, bulan, subround, triwulan) dan konteks statistik.
     */
    private function applyPeriodFilters(Builder $query, Request $request): void
    {
        $year = $request->filled('year') ? (int) $request->query('year') : (int) now()->year;
        $months = range(1, 12);
        if ($request->filled('month')) {
            $month = (int) $request->query('month');
            if ($month < 1 || $month > 12) {
                $query->whereRaw('1 = 0');

                return;
            }
            $months = [$month];
        } else {
            $subroundMonths = match ((int) $request->query('subround', 0)) {
                1 => [1, 2, 3, 4],
                2 => [5, 6, 7, 8],
                3 => [9, 10, 11, 12],
                default => null,
            };
            $quarter = (int) $request->query('quarter', 0);
            $quarterMonths = $quarter >= 1 && $quarter <= 4
                ? range(($quarter - 1) * 3 + 1, $quarter * 3)
                : null;
            if ($subroundMonths !== null && $quarterMonths !== null) {
                $months = array_values(array_intersect($subroundMonths, $quarterMonths));
                if ($months === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }
            } elseif ($subroundMonths !== null || $quarterMonths !== null) {
                $months = $subroundMonths ?? $quarterMonths;
            }
        }
        // J-10: rentang tanggal pada kolom referensi (event_date) agar index terpakai.
        if ($request->filled('year') || $request->filled('month')
            || $request->filled('subround') || $request->filled('quarter')) {
            Report::applyReferencePeriod($query, $year, $months);
        }

        if ($request->filled('commodity')) {
            $query->where('commodity', (string) $request->query('commodity'));
        }

        if ($request->filled('statistical_impact')) {
            $needle = '%"'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $request->query('statistical_impact')).'"%';
            if (DB::connection()->getDriverName() === 'pgsql') {
                $query->whereRaw('statistical_impacts::text LIKE ?', [$needle]);
            } else {
                $query->where('statistical_impacts', 'like', $needle);
            }
        }
    }

    /**
     * Pembanding laporan cuaca dengan data cuaca eksternal (prakiraan BMKG, estimasi
     * CHIRPS & ERA5) pada wilayah dan tanggal kejadian. Akses sama dengan detail laporan.
     */
    public function weatherComparison(Request $request, Report $report, WeatherComparisonService $comparison): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $this->canViewReport($user, $report)) {
            return response()->json(['message' => 'Anda tidak memiliki akses ke laporan ini.'], 403);
        }
        if ($report->report_type !== 'weather') {
            return response()->json(['message' => 'Pembanding cuaca hanya untuk laporan cuaca.'], 422);
        }

        $report->loadMissing('weatherDetail');

        return response()->json([
            'status' => 'ok',
            'data' => $comparison->compare($report),
            'meta' => [
                'catatan' => 'Data eksternal adalah prakiraan/estimasi tingkat desa atau kecamatan, bukan pengamatan di lokasi laporan. Hanya sebagai bahan verifikasi.',
            ],
        ]);
    }

    /**
     * Detail satu laporan.
     */
    public function show(Request $request, Report $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Akses selaras dengan scoping index(): petugas/role lain hanya miliknya,
        // viewer (pimpinan) hanya laporan yang sudah divalidasi.
        if (! $this->canViewReport($user, $report)) {
            return response()->json(['message' => 'Anda tidak memiliki akses ke laporan ini.'], 403);
        }

        $report->load([
            'pestDetail.opt',
            'irrigationDetail',
            'fertilizerDetail',
            'harvestDetail',
            'weatherDetail',
            'equipmentDetail',
            'photos',
            'statusHistories.actor:id,name,email',
            'district',
            'village',
            'sls',
            'followups.user:id,name,email',
            'user:id,name,email,institution',
            'verifiedByUser:id,name,email',
        ]);

        $data = $report;
        if ($user->requiresViewerPrivacy() && $report->user_id !== $user->id) {
            $data = $this->privacyService->sanitizeReport($report->toArray());
        }

        return response()->json([
            'status' => 'ok',
            'data' => $data,
        ]);
    }

    /**
     * Membuat laporan baru (selalu Draf; sertakan `action=submit` + `photos[]`
     * untuk langsung mengirim sesuai PRD — minimal 1 foto wajib).
     */
    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Dukungan klien offline (PWA): field `payload` berisi JSON form
        $payloadRaw = $request->input('payload');
        if (is_string($payloadRaw) && $payloadRaw !== '') {
            $decoded = json_decode($payloadRaw, true);
            if (! is_array($decoded)) {
                throw ValidationException::withMessages([
                    'payload' => ['Payload JSON tidak valid.'],
                ]);
            }
            $request->merge($decoded);
        }

        // Idempotency: client_uuid yang sudah ada mengembalikan laporan yang sama (bukan duplikat)
        $clientUuid = $request->input('client_uuid');
        if (is_string($clientUuid) && $clientUuid !== '') {
            $existing = Report::where('client_uuid', $clientUuid)->first();
            if ($existing) {
                if (! $this->isOwnerOrAdmin($user, $existing)) {
                    return response()->json([
                        'message' => 'UUID klien sudah digunakan oleh laporan pengguna lain.',
                    ], 403);
                }
                $existing->load(['pestDetail.opt', 'irrigationDetail', 'fertilizerDetail', 'harvestDetail', 'weatherDetail', 'equipmentDetail', 'photos', 'district', 'village', 'sls']);

                return response()->json([
                    'status' => 'ok',
                    'message' => 'Laporan sudah tersinkron sebelumnya.',
                    'data' => $existing,
                ], 200);
            }
        }

        $pestReq = fn (): bool => $request->input('action') === 'submit' && $request->input('report_type') === 'pest';
        $irrigationReq = fn (): bool => $request->input('action') === 'submit' && $request->input('report_type') === 'irrigation';
        $fertilizerReq = fn (): bool => $request->input('action') === 'submit' && $request->input('report_type') === 'fertilizer';
        $harvestReq = fn (): bool => $request->input('action') === 'submit' && $request->input('report_type') === 'harvest';
        $weatherReq = fn (): bool => $request->input('action') === 'submit' && $request->input('report_type') === 'weather';
        $equipmentReq = fn (): bool => $request->input('action') === 'submit' && $request->input('report_type') === 'equipment';

        $rules = [
            'client_uuid' => ['nullable', 'uuid'],
            'payload' => ['nullable', 'string'],
            'report_type' => ['required', 'string', Kamus::in('report_type')],
            'action' => ['nullable', 'string', 'in:draft,submit'],
            'report_date' => ['nullable', 'date'],
            'event_date' => $this->eventDateRules(false, $request),
            'district_id' => ['required', 'exists:districts,id'],
            'village_id' => ['nullable', 'exists:villages,id'],
            'sls_id' => ['nullable', 'exists:sls,id'],
            'location_name' => ['nullable', 'string', 'max:255'],
            'address_detail' => ['nullable', 'string', 'max:300'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:5000'],

            // Konteks Statistik BPS (KSA / Ubinan / PDRB)
            'commodity' => $this->commodityRules(false),
            'ksa_segment_code' => ['nullable', 'string', 'max:20', 'regex:'.(string) config('bps.ksa.segment_regex')],
            'ksa_phase' => $this->ksaPhaseRules($request, false),
            'statistical_impacts' => ['nullable', 'array', 'max:5'],
            'statistical_impacts.*' => ['string', 'max:50', Kamus::in('statistical_impacts')],

            // Foto lampiran (opsional untuk draf; wajib minimal 1 saat submit)
            'photos' => [Rule::requiredIf(fn (): bool => $request->input('action') === 'submit'), 'array', 'max:'.self::MAX_PHOTOS_PER_REPORT],
            'photos.*' => ['file', 'image', 'mimes:jpeg,png,webp', 'max:5120'],

            // Detail Pest — wajib hanya saat submit (sesuai PRD §5; draf boleh parsial)
            'pest_detail' => [Rule::requiredIf($pestReq), 'array'],
            'pest_detail.opt_id' => [Rule::requiredIf($pestReq), 'exists:opts,id'],
            'pest_detail.crop_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'pest_detail.crop_age_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:36500'],
            'pest_detail.crop_phase' => $this->cropPhaseRules($request),
            'pest_detail.intensity_level' => [Rule::requiredIf($pestReq), 'string', Kamus::in('pest_detail.intensity_level')],
            'pest_detail.affected_area_ha' => [Rule::requiredIf($pestReq), 'numeric', 'min:0', 'max:999999.99'],
            'pest_detail.threatened_area_ha' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'pest_detail.population_intensity' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'pest_detail.etl_unit' => ['sometimes', 'nullable', 'string', 'max:50'],
            'pest_detail.control_recommendation' => ['sometimes', 'nullable', 'string'],

            // Detail Irrigation — wajib hanya saat submit
            'irrigation_detail' => [Rule::requiredIf($irrigationReq), 'array'],
            'irrigation_detail.irrigation_area_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'irrigation_detail.channel_type' => [Rule::requiredIf($irrigationReq), 'string', Kamus::in('irrigation_detail.channel_type')],
            'irrigation_detail.physical_condition' => [Rule::requiredIf($irrigationReq), 'string', Kamus::in('irrigation_detail.physical_condition')],
            'irrigation_detail.water_discharge_status' => [Rule::requiredIf($irrigationReq), 'string', Kamus::in('irrigation_detail.water_discharge_status')],
            'irrigation_detail.service_area_ha' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'irrigation_detail.repair_status' => ['sometimes', 'nullable', 'string', Kamus::in('irrigation_detail.repair_status')],
            'irrigation_detail.action_taken' => ['sometimes', 'nullable', 'string'],

            // §5.4 Pupuk
            'fertilizer_detail' => [Rule::requiredIf($fertilizerReq), 'array'],
            'fertilizer_detail.fertilizer_type' => [Rule::requiredIf($fertilizerReq), 'string', 'max:100', Kamus::in('fertilizer_detail.fertilizer_type')],
            'fertilizer_detail.dosage_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'fertilizer_detail.dosage_unit' => ['sometimes', 'nullable', 'string', 'max:50', Kamus::in('fertilizer_detail.dosage_unit')],
            'fertilizer_detail.application_method' => ['sometimes', 'nullable', 'string', 'max:100', Kamus::in('fertilizer_detail.application_method')],
            'fertilizer_detail.availability_status' => ['nullable', 'string', 'max:50', Kamus::in('fertilizer_detail.availability_status')],
            'fertilizer_detail.related_opt_id' => ['nullable', 'exists:opts,id'],

            // §5.5 Panen
            'harvest_detail' => [Rule::requiredIf($harvestReq), 'array'],
            'harvest_detail.commodity' => [
                Rule::requiredIf($harvestReq),
                ...array_slice($this->commodityRules(false), 1),
                $this->commodityConsistencyRule($request),
            ],
            'harvest_detail.variety' => ['nullable', 'string', 'max:100'],
            'harvest_detail.harvest_area_ha' => [Rule::requiredIf($harvestReq), 'numeric', 'min:0', 'max:9999.99'],
            'harvest_detail.harvest_volume' => [Rule::requiredIf($harvestReq), 'numeric', 'min:0', 'max:99999999.99'],
            'harvest_detail.volume_unit' => [Rule::requiredIf($harvestReq), 'string', 'max:20', Kamus::in('harvest_detail.volume_unit')],
            'harvest_detail.farmer_price_per_kg' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],

            // Panen versi Ubinan (P1-1); aturan bersama di harvestUbinanRules().
            // (field yield_type, price_quality, buyer_type, measurement_method,
            //  plot_weight_kg, plot_size_m2 ditambahkan via array_merge di bawah)

            // §5.6 Cuaca
            'weather_detail' => [Rule::requiredIf($weatherReq), 'array'],
            'weather_detail.weather_condition' => [Rule::requiredIf($weatherReq), 'string', 'max:100', Kamus::in('weather_detail.weather_condition')],
            'weather_detail.temperature_c' => ['nullable', 'numeric', 'between:10,45'],
            'weather_detail.humidity_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'weather_detail.rainfall_mm' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'weather_detail.wind_speed_kmh' => ['nullable', 'numeric', 'min:0', 'max:9999.9'],
            'weather_detail.wind_direction' => ['nullable', 'string', 'max:50'],
            'weather_detail.impacted_area_ha' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],

            // §5.7 Alsintan
            'equipment_detail' => [Rule::requiredIf($equipmentReq), 'array'],
            'equipment_detail.equipment_category' => [Rule::requiredIf($equipmentReq), 'string', 'max:100', Kamus::in('equipment_detail.equipment_category')],
            'equipment_detail.equipment_name' => [Rule::requiredIf($equipmentReq), 'string', 'max:200'],
            'equipment_detail.unit_count' => [Rule::requiredIf($equipmentReq), 'integer', 'min:1', 'max:1000000'],
            'equipment_detail.condition_status' => [Rule::requiredIf($equipmentReq), 'string', 'max:50', Kamus::in('equipment_detail.condition_status')],
            'equipment_detail.ownership_group' => ['nullable', 'string', 'max:150'],
        ];
        $rules = array_merge($rules, $this->harvestUbinanRules($request, false, null));
        $validated = $request->validate($rules);

        $this->assertRegionHierarchy(
            (int) $validated['district_id'],
            isset($validated['village_id']) ? (int) $validated['village_id'] : null,
            isset($validated['sls_id']) ? (int) $validated['sls_id'] : null,
        );

        /** @var array<int, UploadedFile> $photoFiles */
        $photoFiles = $request->file('photos', []);
        $payload = $validated;
        unset($payload['photos'], $payload['action'], $payload['payload']);

        $wantsSubmit = $request->input('action') === 'submit';

        $writtenPhotoPaths = [];
        try {
            /** @var Report $report */
            $report = DB::transaction(function () use ($payload, $user, $request, $photoFiles, $wantsSubmit, &$writtenPhotoPaths): Report {
                $created = $this->reportService->createReport($payload, $user, $request->ip());

                if (count($photoFiles) > 0) {
                    $photos = $this->attachPhotos($created, $photoFiles);
                    foreach ($photos as $photo) {
                        $writtenPhotoPaths[] = $photo->file_path;
                    }
                }

                if ($wantsSubmit) {
                    // submitReport() menegakkan minimal 1 foto & re-check spasial
                    $created = $this->reportService->submitReport($created, $user);
                }

                return $created;
            });
        } catch (\Throwable $e) {
            foreach ($writtenPhotoPaths as $path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        $report->load(['pestDetail.opt', 'irrigationDetail', 'fertilizerDetail', 'harvestDetail', 'weatherDetail', 'equipmentDetail', 'photos', 'district', 'village', 'sls']);

        return response()->json([
            'status' => 'ok',
            'message' => $wantsSubmit ? 'Laporan berhasil dikirim.' : 'Draf laporan berhasil disimpan.',
            'data' => $report,
        ], 201);
    }

    /**
     * Memperbarui laporan berstatus Draf atau Ditolak.
     * Petugas: hanya laporan miliknya; Admin: semua. Operator/Statistisi/Viewer: tidak boleh.
     */
    public function update(Request $request, Report $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasAnyRole(['superadmin', 'admin'])) {
            if (! ($user->hasRole('petugas') && $report->user_id === $user->id)) {
                return response()->json(['message' => 'Anda tidak memiliki hak mengedit laporan ini.'], 403);
            }
        }

        // Draf boleh parsial seperti saat dibuat (store); laporan Ditolak yang diperbaiki
        // tetap wajib lengkap bila detail domainnya dikirim.
        $detailReq = fn (string $key) => Rule::requiredIf(
            fn (): bool => $report->status !== Report::STATUS_DRAFT && $request->has($key)
        );

        $rules = [
            'report_type' => ['sometimes', 'string', Kamus::in('report_type')],
            'report_date' => ['sometimes', 'date'],
            'event_date' => $this->eventDateRules(true, $request),
            'district_id' => ['sometimes', 'exists:districts,id'],
            'village_id' => ['sometimes', 'nullable', 'exists:villages,id'],
            'sls_id' => ['sometimes', 'nullable', 'exists:sls,id'],
            'location_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address_detail' => ['sometimes', 'nullable', 'string', 'max:300'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],

            'commodity' => $this->commodityRules(true),
            'ksa_segment_code' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:'.(string) config('bps.ksa.segment_regex')],
            'ksa_phase' => $this->ksaPhaseRules($request, true),
            'statistical_impacts' => ['sometimes', 'nullable', 'array', 'max:5'],
            'statistical_impacts.*' => ['string', 'max:50', Kamus::in('statistical_impacts')],

            'pest_detail' => ['sometimes', 'array'],
            'pest_detail.opt_id' => [$detailReq('pest_detail'), 'nullable', 'exists:opts,id'],
            'pest_detail.crop_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'pest_detail.crop_age_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:36500'],
            'pest_detail.crop_phase' => $this->cropPhaseRules($request, $report),
            'pest_detail.intensity_level' => [$detailReq('pest_detail'), 'nullable', 'string', Kamus::in('pest_detail.intensity_level')],
            'pest_detail.affected_area_ha' => [$detailReq('pest_detail'), 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'pest_detail.threatened_area_ha' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'pest_detail.population_intensity' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'pest_detail.etl_unit' => ['sometimes', 'nullable', 'string', 'max:50'],
            'pest_detail.control_recommendation' => ['sometimes', 'nullable', 'string'],

            'irrigation_detail' => ['sometimes', 'array'],
            'irrigation_detail.irrigation_area_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'irrigation_detail.channel_type' => [$detailReq('irrigation_detail'), 'nullable', 'string', Kamus::in('irrigation_detail.channel_type')],
            'irrigation_detail.physical_condition' => [$detailReq('irrigation_detail'), 'nullable', 'string', Kamus::in('irrigation_detail.physical_condition')],
            'irrigation_detail.water_discharge_status' => [$detailReq('irrigation_detail'), 'nullable', 'string', Kamus::in('irrigation_detail.water_discharge_status')],
            'irrigation_detail.service_area_ha' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'irrigation_detail.repair_status' => ['sometimes', 'nullable', 'string', Kamus::in('irrigation_detail.repair_status')],
            'irrigation_detail.action_taken' => ['sometimes', 'nullable', 'string'],

            'fertilizer_detail' => ['sometimes', 'array'],
            'fertilizer_detail.fertilizer_type' => ['sometimes', 'nullable', 'string', 'max:100', Kamus::in('fertilizer_detail.fertilizer_type')],
            'fertilizer_detail.dosage_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'fertilizer_detail.dosage_unit' => ['sometimes', 'nullable', 'string', 'max:50', Kamus::in('fertilizer_detail.dosage_unit')],
            'fertilizer_detail.application_method' => ['sometimes', 'nullable', 'string', 'max:100', Kamus::in('fertilizer_detail.application_method')],
            'fertilizer_detail.availability_status' => ['nullable', 'string', 'max:50', Kamus::in('fertilizer_detail.availability_status')],
            'fertilizer_detail.related_opt_id' => ['nullable', 'exists:opts,id'],

            'harvest_detail' => ['sometimes', 'array'],
            'harvest_detail.commodity' => [
                'sometimes',
                ...array_slice($this->commodityRules(false), 1),
                $this->commodityConsistencyRule($request),
            ],
            'harvest_detail.variety' => ['nullable', 'string', 'max:100'],
            'harvest_detail.harvest_area_ha' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999.99'],
            'harvest_detail.harvest_volume' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'harvest_detail.volume_unit' => ['sometimes', 'nullable', 'string', 'max:20', Kamus::in('harvest_detail.volume_unit')],
            'harvest_detail.farmer_price_per_kg' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            // Aturan ubinan bersama (sometimes + fallback nilai tersimpan) via harvestUbinanRules().

            'weather_detail' => ['sometimes', 'array'],
            'weather_detail.weather_condition' => ['sometimes', 'nullable', 'string', 'max:100', Kamus::in('weather_detail.weather_condition')],
            'weather_detail.temperature_c' => ['nullable', 'numeric', 'between:10,45'],
            'weather_detail.humidity_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'weather_detail.rainfall_mm' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'weather_detail.wind_speed_kmh' => ['nullable', 'numeric', 'min:0', 'max:9999.9'],
            'weather_detail.wind_direction' => ['nullable', 'string', 'max:50'],
            'weather_detail.impacted_area_ha' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],

            'equipment_detail' => ['sometimes', 'array'],
            'equipment_detail.equipment_category' => ['sometimes', 'nullable', 'string', 'max:100', Kamus::in('equipment_detail.equipment_category')],
            'equipment_detail.equipment_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'equipment_detail.unit_count' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'equipment_detail.condition_status' => ['sometimes', 'nullable', 'string', 'max:50', Kamus::in('equipment_detail.condition_status')],
            'equipment_detail.ownership_group' => ['nullable', 'string', 'max:150'],
        ];
        $rules = array_merge($rules, $this->harvestUbinanRules($request, true, $report));
        $validated = $request->validate($rules);

        if (array_intersect(['district_id', 'village_id', 'sls_id'], array_keys($validated)) !== []) {
            $villageId = array_key_exists('village_id', $validated) ? $validated['village_id'] : $report->village_id;
            $slsId = array_key_exists('sls_id', $validated) ? $validated['sls_id'] : $report->sls_id;
            $this->assertRegionHierarchy(
                (int) ($validated['district_id'] ?? $report->district_id),
                $villageId !== null ? (int) $villageId : null,
                $slsId !== null ? (int) $slsId : null,
            );
        }

        $report = $this->reportService->updateReport($report, $validated, $user);

        return response()->json([
            'status' => 'ok',
            'message' => 'Laporan berhasil diperbarui.',
            'data' => $report,
        ]);
    }

    /**
     * Hapus laporan (soft delete). Admin: semua status; Petugas: hanya Draf miliknya.
     */
    public function destroy(Request $request, Report $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->reportService->deleteReport($report, $user);

        return response()->json([
            'status' => 'ok',
            'message' => 'Laporan berhasil dihapus (soft delete).',
        ]);
    }

    /**
     * Arsipkan laporan Diverifikasi → Diarsipkan (Admin / Operator).
     */
    public function archive(Request $request, Report $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $archived = $this->reportService->archiveReport($report, $user);

        return response()->json([
            'status' => 'ok',
            'message' => 'Laporan berhasil diarsipkan.',
            'data' => $archived,
        ]);
    }

    /**
     * Submit laporan dari draf / ditolak.
     */
    public function submit(Request $request, Report $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Hanya pemilik laporan atau Admin yang boleh mengajukan (permission reports.submit
        // ditegakkan di middleware rute).
        if (! $this->isOwnerOrAdmin($user, $report)) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses mengirim laporan ini.'], 403);
        }

        $submitted = $this->reportService->submitReport($report, $user);

        return response()->json([
            'status' => 'ok',
            'message' => 'Laporan berhasil diajukan untuk verifikasi.',
            'data' => $submitted,
        ]);
    }

    /**
     * Verifikasi laporan oleh verifikator (Admin / Operator / Statistisi).
     */
    public function verify(Request $request, Report $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $verified = $this->reportService->verifyReport($report, $user, $validated['notes'] ?? null);

        return response()->json([
            'status' => 'ok',
            'message' => 'Laporan berhasil diverifikasi.',
            'data' => $verified,
        ]);
    }

    /**
     * Tolak laporan dengan alasan penolakan wajib.
     */
    public function reject(Request $request, Report $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $rejected = $this->reportService->rejectReport($report, $user, $validated['reason']);

        return response()->json([
            'status' => 'ok',
            'message' => 'Laporan ditolak.',
            'data' => $rejected,
        ]);
    }

    /**
     * Daftar tindak lanjut pengendalian (Gerdal) sebuah laporan.
     */
    public function indexFollowups(Request $request, Report $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->requiresViewerPrivacy() && $report->user_id !== $user->id) {
            return response()->json(['message' => 'Anda tidak memiliki akses ke tindak lanjut laporan ini.'], 403);
        }

        if (! $this->canViewReport($user, $report)) {
            return response()->json(['message' => 'Anda tidak memiliki akses ke laporan ini.'], 403);
        }

        $followups = ReportPestFollowup::with('user:id,name,email')
            ->where('report_id', $report->id)
            ->orderBy('action_date')
            ->orderBy('created_at')
            ->get();

        return response()->json([
            'status' => 'ok',
            'data' => $followups,
        ]);
    }

    /**
     * Catat tindak lanjut pengendalian (Gerdal) pada laporan hama terverifikasi.
     * Diizinkan bagi Admin dan petugas pemilik (pemegang reports.update).
     */
    public function storeFollowup(Request $request, Report $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $canRecord = $user->hasAnyRole(['superadmin', 'admin'])
            || ($report->user_id === $user->id && $user->can('reports.update'));
        if (! $canRecord) {
            return response()->json(['message' => 'Anda tidak memiliki hak mencatat tindak lanjut laporan ini.'], 403);
        }

        $validated = $request->validate([
            'action_date' => ['required', 'date'],
            'control_method' => ['required', 'string', Kamus::in('followup.control_method')],
            'controlled_area_ha' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999.99'],
            'chemicals_or_agents_used' => ['sometimes', 'nullable', 'string', 'max:255'],
            'outcome_status' => ['required', 'string', Kamus::in('followup.outcome_status')],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $followup = $this->reportService->recordFollowup($report, $validated, $user);
        $followup->load('user:id,name,email');

        return response()->json([
            'status' => 'ok',
            'message' => 'Tindak lanjut Gerdal berhasil dicatat.',
            'data' => $followup,
        ], 201);
    }

    /**
     * Unggah foto lampiran laporan lapangan (maks 5 per laporan, re-encode WebP 1280px q80).
     */
    public function uploadPhoto(Request $request, Report $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Hanya pemilik laporan atau Admin, dan hanya selama laporan masih dapat diedit
        // (Draf/Ditolak) — bukti lapangan tidak boleh berubah setelah diajukan/diverifikasi.
        if (! $this->isOwnerOrAdmin($user, $report)) {
            return response()->json(['message' => 'Anda tidak memiliki hak mengunggah foto ke laporan ini.'], 403);
        }

        if (! in_array($report->status, [Report::STATUS_DRAFT, Report::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages([
                'photos' => ["Foto hanya dapat ditambahkan pada laporan berstatus 'Draf' atau 'Ditolak'."],
            ]);
        }

        $validated = $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
            'caption' => ['nullable', 'string', 'max:255'],
        ]);

        $created = $this->attachPhotos($report, [$request->file('photo')], $validated['caption'] ?? null);
        $photo = $created[0];

        return response()->json([
            'status' => 'ok',
            'message' => 'Foto berhasil diunggah.',
            'data' => $photo,
        ], 201);
    }

    /**
     * Hapus satu foto lampiran (mis. mengganti foto pada laporan yang ditolak).
     * Aturannya sama dengan unggah: pemilik/Admin, hanya selama Draf/Ditolak.
     */
    public function destroyPhoto(Request $request, Report $report, ReportPhoto $photo): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $this->isOwnerOrAdmin($user, $report)) {
            return response()->json(['message' => 'Anda tidak memiliki hak menghapus foto laporan ini.'], 403);
        }

        $this->reportService->deletePhoto($report, $photo, $user);

        return response()->json(['status' => 'ok', 'message' => 'Foto berhasil dihapus.']);
    }

    /** Aturan tanggal kejadian (J-2): <= tanggal laporan & tidak terlalu lama. */
    private function eventDateRules(bool $sometimes, Request $request): array
    {
        $rules = ['bail'];
        if ($sometimes) {
            $rules[] = 'sometimes';
        }
        $rules[] = 'nullable';
        $rules[] = 'date';
        if ($request->filled('report_date')) {
            $rules[] = 'before_or_equal:report_date';
        }
        $rules[] = function (string $attribute, mixed $value, Closure $fail) use ($request): void {
            if (! is_string($value) || $value === '') {
                return;
            }
            try {
                $eventCarbon = Carbon::parse($value);
                $reportDate = $request->filled('report_date')
                    ? (string) $request->input('report_date')
                    : now()->toDateString();
                $reportCarbon = Carbon::parse($reportDate);
            } catch (\Throwable) {
                $fail('Format tanggal kejadian tidak valid.');

                return;
            }
            if ($eventCarbon->gt($reportCarbon)) {
                $fail('Tanggal kejadian tidak boleh melewati tanggal laporan.');

                return;
            }
            $batas = $reportCarbon->copy()->subDays((int) config('bps.period.max_event_lag_days'));
            if ($eventCarbon->lt($batas)) {
                $fail('Tanggal kejadian tidak boleh lebih lama dari '
                    .config('bps.period.max_event_lag_days').' hari sebelum tanggal laporan.');
            }
        };

        return $rules;
    }

    /** Komoditas padi (dari laporan atau detail panen) — P1-1. */
    private function isPadiHarvest(Request $request): bool
    {
        return $this->commodityForKsa($request) === 'padi';
    }

    /** Komoditas yang dipakai untuk validasi konteks KSA (default padi). */
    private function commodityForKsa(Request $request): string
    {
        $commodity = $request->input('commodity');
        if (! is_string($commodity) || trim($commodity) === '') {
            $commodity = $request->input('harvest_detail.commodity');
        }

        return is_string($commodity) && trim($commodity) !== ''
            ? strtolower(trim($commodity))
            : 'padi';
    }

    /**
     * Aturan komoditas berbasis tabel referensi (P1-5), menggantikan `in:`.
     *
     * @return array<int, mixed>
     */
    private function commodityRules(bool $sometimes): array
    {
        // Saat update tetap nullable: form mengirim null untuk field kosong
        // (mis. laporan hama yang tidak menampilkan Konteks Statistik BPS).
        return [
            ...($sometimes ? ['sometimes'] : []),
            'nullable',
            'string',
            'max:100',
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || trim($value) === '') {
                    return;
                }
                $code = strtolower(trim($value));
                if (! Commodity::where('code', $code)->where('is_active', true)->exists()) {
                    $fail('Komoditas '.$value.' tidak dikenal dalam tabel referensi.');
                }
            },
        ];
    }

    /** Kesesuaian komoditas detail panen dengan komoditas laporan (P1-5). */
    private function commodityConsistencyRule(Request $request): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($request): void {
            $reportCommodity = $request->input('commodity');
            if (! is_string($reportCommodity) || trim($reportCommodity) === '') {
                return;
            }
            if (! is_string($value) || trim($value) === '') {
                return;
            }
            if (strtolower(trim($value)) !== strtolower(trim($reportCommodity))) {
                $fail('Komoditas detail panen harus sama dengan komoditas laporan.');
            }
        };
    }

    /**
     * Aturan fase KSA berbasis tabel referensi (P1-2). Label lama tetap diterima
     * agar laporan lama tidak gagal saat diedit (backward compatible).
     *
     * @return array<int, mixed>
     */
    private function ksaPhaseRules(Request $request, bool $sometimes): array
    {
        $rules = [...($sometimes ? ['sometimes'] : []), 'nullable', 'string', 'max:40'];
        $rules[] = function (string $attribute, mixed $value, Closure $fail) use ($request): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $legacy = ['Vegetatif 1', 'Vegetatif 2', 'Generatif', 'Panen', 'Persiapan Lahan', 'Bera', 'Puso', 'Bukan Sawah'];
            if (in_array($value, $legacy, true)) {
                return;
            }

            $commodity = $this->commodityForKsa($request);
            $exists = KsaPhase::where('commodity', $commodity)
                ->where(static function ($query) use ($value): void {
                    $query->where('label', $value);
                    if (is_numeric($value)) {
                        $query->orWhere('code', (int) $value);
                    }
                })
                ->where('is_active', true)
                ->exists();

            if (! $exists) {
                $fail('Fase KSA '.$value.' tidak dikenal untuk komoditas '.$commodity.'.');
            }
        };

        return $rules;
    }

    /**
     * Aturan fase tanaman pengamatan OPT berbasis tabel referensi crop_phases.
     * Nilai lama vegetatif, generatif, panen tetap diterima (backward compatible).
     *
     * @return array<int, mixed>
     */
    private function cropPhaseRules(Request $request, ?Report $report = null): array
    {
        return [
            'sometimes',
            'nullable',
            'string',
            'max:50',
            function (string $attribute, mixed $value, Closure $fail) use ($request, $report): void {
                if (! is_string($value) || trim($value) === '') {
                    return;
                }

                $legacy = ['vegetatif', 'generatif', 'panen'];
                if (in_array(strtolower(trim($value)), $legacy, true)) {
                    return;
                }

                $pestCropType = $request->input('pest_detail.crop_type');
                if (! is_string($pestCropType) || trim($pestCropType) === '') {
                    if ($report !== null) {
                        $report->loadMissing('pestDetail');
                        $pestCropType = $report->pestDetail?->crop_type;
                    }
                }

                $commodity = is_string($pestCropType) && trim($pestCropType) !== ''
                    ? strtolower(trim($pestCropType))
                    : 'padi';

                $hasPhases = CropPhase::where('commodity', $commodity)
                    ->where('is_active', true)
                    ->exists();

                $targetCommodity = $hasPhases ? $commodity : 'lainnya';

                $exists = CropPhase::where('commodity', $targetCommodity)
                    ->where('code', $value)
                    ->where('is_active', true)
                    ->exists();

                if (! $exists) {
                    $fail('Fase tanaman '.$value.' tidak dikenal untuk komoditas '.$commodity.'.');
                }
            },
        ];
    }

    /**
     * Aturan validasi field harvest ubinan yang dipakai bersama oleh store() dan update().
     *
     * - yield_type & measurement_method wajib bila laporan panen padi disubmit.
     * - plot_weight_kg wajib bila measurement_method (request atau nilai tersimpan) ubinan_2_5x2_5.
     *
     * @return array<string, array<int, mixed>>
     */
    private function harvestUbinanRules(Request $request, bool $sometimes = false, ?Report $report = null): array
    {
        $prefix = $sometimes ? ['sometimes'] : [];

        $harvestReq = $request->input('action') === 'submit' && $request->input('report_type') === 'harvest';
        $padiRequired = $harvestReq && $this->isPadiHarvest($request);

        $plotWeightRequiredIf = static function () use ($request, $report): bool {
            $method = $request->input('harvest_detail.measurement_method');
            if (! is_string($method) || trim($method) === '') {
                $method = $report?->harvestDetail?->measurement_method;
            }
            if (! is_string($method) || trim($method) !== 'ubinan_2_5x2_5') {
                return false;
            }

            $harvestInput = $request->input('harvest_detail');
            if (is_array($harvestInput) && array_key_exists('plot_weight_kg', $harvestInput)) {
                return ! is_numeric($harvestInput['plot_weight_kg']);
            }

            $storedValue = $report?->harvestDetail?->plot_weight_kg;

            return ! is_numeric($storedValue);
        };

        return [
            'harvest_detail.yield_type' => array_merge($prefix, [
                Rule::requiredIf(fn (): bool => $padiRequired),
                'nullable', 'string', 'max:30',
                Kamus::in('harvest_detail.yield_type'),
            ]),
            'harvest_detail.price_quality' => array_merge($prefix, ['nullable', 'string', 'max:30', Kamus::in('harvest_detail.price_quality')]),
            'harvest_detail.buyer_type' => array_merge($prefix, ['nullable', 'string', 'max:30', Kamus::in('harvest_detail.buyer_type')]),
            'harvest_detail.measurement_method' => array_merge($prefix, [
                Rule::requiredIf(fn (): bool => $padiRequired),
                'nullable', 'string', 'max:30',
                Kamus::in('harvest_detail.measurement_method'),
            ]),
            'harvest_detail.plot_weight_kg' => [
                Rule::requiredIf($plotWeightRequiredIf),
                'nullable', 'numeric', 'min:0', 'max:999999.99',
            ],
            'harvest_detail.plot_size_m2' => array_merge($prefix, ['nullable', 'numeric', 'min:0.01', 'max:100000']),
        ];
    }

    /**
     * Cakupan baca laporan per pengguna (default-deny):
     * - 'own'      : petugas murni & role lain yang tidak dikenal -> hanya laporan miliknya
     * - 'all'      : superadmin/admin/operator/statistisi, termasuk pengawas (petugas + operator)
     * - 'official' : viewer (pimpinan) -> hanya laporan yang sudah divalidasi (Diverifikasi/Diarsipkan)
     */
    private function reportScope(User $user): string
    {
        if ($user->isFieldOfficerOnly()) {
            return 'own';
        }
        if ($user->isOfficerAndViewer()) {
            return 'own_and_official';
        }
        if ($user->hasAnyRole(User::ROLES_VIEW_ALL_REPORTS)) {
            return 'all';
        }
        if ($user->requiresViewerPrivacy()) {
            return 'official';
        }

        return 'own';
    }

    /**
     * @param  Builder<Report>  $query
     */
    private function applyReportScope(Builder $query, User $user): void
    {
        match ($this->reportScope($user)) {
            'own' => $query->where('user_id', $user->id),
            'own_and_official' => $query->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhereIn('status', Report::AGGREGATABLE_STATUSES);
            }),
            'official' => $query->whereIn('status', Report::AGGREGATABLE_STATUSES),
            default => null,
        };
    }

    private function canViewReport(User $user, Report $report): bool
    {
        return match ($this->reportScope($user)) {
            'all' => true,
            'own_and_official' => $report->user_id === $user->id || in_array($report->status, Report::AGGREGATABLE_STATUSES, true),
            'official' => in_array($report->status, Report::AGGREGATABLE_STATUSES, true),
            default => $report->user_id === $user->id,
        };
    }

    /**
     * Validasi silang hierarki wilayah BPS: desa harus berada di kecamatan terpilih,
     * dan SLS harus berada di kecamatan (dan desa, bila diisi) terpilih.
     *
     * @throws ValidationException
     */
    private function assertRegionHierarchy(int $districtId, ?int $villageId, ?int $slsId): void
    {
        $errors = [];

        if ($villageId !== null
            && ! Village::whereKey($villageId)->where('district_id', $districtId)->exists()) {
            $errors['village_id'] = ['Desa/kelurahan tidak berada di kecamatan yang dipilih.'];
        }

        if ($slsId !== null) {
            $sls = Sls::query()->select(['id', 'district_id', 'village_id'])->find($slsId);
            if ($sls === null
                || (int) $sls->district_id !== $districtId
                || ($villageId !== null && (int) $sls->village_id !== $villageId)) {
                $errors['sls_id'] = ['SLS tidak berada di desa/kecamatan yang dipilih.'];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Pemilik laporan atau Admin/Superadmin — pihak yang boleh mengubah isi/bukti laporan
     * dan mengajukannya ke verifikasi.
     */
    private function isOwnerOrAdmin(User $user, Report $report): bool
    {
        return $user->hasAnyRole(['superadmin', 'admin']) || $report->user_id === $user->id;
    }

    /**
     * Proses & simpan berkas foto ke disk public (WebP ≤1280px, q80, nama UUID).
     * Menegakkan maksimal 5 foto per laporan.
     *
     * @param  array<int, UploadedFile>  $photoFiles
     * @return array<int, ReportPhoto>
     */
    private function attachPhotos(Report $report, array $photoFiles, ?string $caption = null): array
    {
        $existing = ReportPhoto::where('report_id', $report->id)->count();

        if ($existing + count($photoFiles) > self::MAX_PHOTOS_PER_REPORT) {
            throw ValidationException::withMessages([
                'photos' => ['Maksimal '.self::MAX_PHOTOS_PER_REPORT.' foto per laporan.'],
            ]);
        }

        $created = [];
        $writtenPaths = [];
        try {
            foreach ($photoFiles as $file) {
                $result = $this->imageProcessor->storeAsWebp($file, "reports/{$report->id}");
                $writtenPaths[] = $result['path'];

                $created[] = ReportPhoto::create([
                    'report_id' => $report->id,
                    'file_path' => $result['path'],
                    'caption' => $caption,
                    'file_size_bytes' => $result['bytes'],
                    'mime_type' => $result['mime_type'],
                    'width' => $result['width'],
                    'height' => $result['height'],
                ]);
            }

            return $created;
        } catch (\Throwable $e) {
            foreach ($writtenPaths as $path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }
    }
}
