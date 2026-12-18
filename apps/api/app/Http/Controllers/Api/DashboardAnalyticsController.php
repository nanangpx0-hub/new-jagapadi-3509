<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

final class DashboardAnalyticsController extends Controller
{
    /** Jenis laporan yang punya kartu sendiri; jenis lain masuk Bibit atau Lainnya. */
    private const NATIVE_TYPES = ['pest', 'equipment', 'fertilizer', 'irrigation'];

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function validateQuery(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'granularity' => ['sometimes', 'string', 'in:daily,weekly,monthly,yearly'],
            'district_id' => ['sometimes', 'nullable', 'integer', 'exists:districts,id'],
            'village_id' => ['sometimes', 'nullable', 'integer', 'exists:villages,id'],
            'report_type' => ['sometimes', 'nullable', 'string', 'in:pest,equipment,fertilizer,irrigation,harvest,weather,bibit,lainnya'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'year' => ['sometimes', 'nullable', 'integer', 'between:2000,2100'],
            'verified_only' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return ['invalid', ['status' => 'error', 'errors' => $validator->errors()]];
        }

        /** @var array<string, mixed> $validated */
        $validated = $validator->validated();

        return ['ok', $validated];
    }

    public function summary(Request $request): JsonResponse
    {
        [$status, $payload] = $this->validateQuery($request);
        if ($status !== 'ok') {
            return response()->json($payload, 422);
        }

        /** @var array<string, mixed> $filters */
        $filters = $payload;

        $granularity = isset($filters['granularity']) && is_string($filters['granularity'])
            ? $filters['granularity']
            : 'monthly';
        $districtId = $this->toNullableInt($filters['district_id'] ?? null);
        $villageId = $this->toNullableInt($filters['village_id'] ?? null);
        $reportType = isset($filters['report_type']) && is_string($filters['report_type']) && $filters['report_type'] !== ''
            ? $filters['report_type']
            : null;
        $dateFrom = isset($filters['date_from']) && is_string($filters['date_from']) && $filters['date_from'] !== ''
            ? $filters['date_from']
            : null;
        $dateTo = isset($filters['date_to']) && is_string($filters['date_to']) && $filters['date_to'] !== ''
            ? $filters['date_to']
            : null;
        $year = $this->toNullableInt($filters['year'] ?? null);
        $verifiedOnly = filter_var($filters['verified_only'] ?? false, FILTER_VALIDATE_BOOL);

        /** @var User $user */
        $user = $request->user();

        $scope = $this->resolveScope($user);

        $query = Report::query()->with([
            'district:id,code,name',
            'village:id,district_id,name',
            'user:id,name,mitra_code,assigned_district_id',
            'user.assignedDistrict:id,name',
            'pestDetail',
            'equipmentDetail',
            'fertilizerDetail',
            'irrigationDetail',
            'harvestDetail',
            'weatherDetail',
        ]);

        $this->applyScope($query, $scope, $user, $verifiedOnly);
        $this->applyDateFilter($query, $dateFrom, $dateTo, $year);
        $this->applyLocationFilter($query, $districtId, $villageId);
        $this->applyReportTypeFilter($query, $reportType);

        /** @var EloquentCollection<int, Report> $reports */
        $reports = $query->get();

        $summary = $this->buildSummary($reports);
        $categories = $this->buildCategories($reports);
        $reporters = $this->buildReporters($reports);
        $mapPoints = $this->buildMapPoints($reports);
        $trends = $this->buildTrends($reports, $granularity, $dateFrom, $dateTo, $year, $districtId);

        return response()->json([
            'status' => 'ok',
            'data' => [
                'scope' => $scope,
                'summary' => $summary,
                'categories' => $categories,
                'reporters' => $reporters,
                'map_points' => $mapPoints,
                'trends' => $trends,
            ],
        ]);
    }

    private function toNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }

    private function resolveScope(User $user): string
    {
        if ($user->hasAnyRole(User::ROLES_VIEW_ALL_REPORTS)) {
            return 'all';
        }

        if ($user->hasRole('viewer')) {
            return 'official';
        }

        return 'own';
    }

    /**
     * @param  Builder<Report>  $query
     */
    private function applyScope(Builder $query, string $scope, User $user, bool $verifiedOnly): void
    {
        if ($scope === 'official') {
            $query->whereIn('status', Report::AGGREGATABLE_STATUSES);

            return;
        }

        if ($scope === 'own') {
            $query->where('user_id', $user->id);
            if ($verifiedOnly) {
                $query->whereIn('status', Report::AGGREGATABLE_STATUSES);
            }

            return;
        }

        if ($verifiedOnly) {
            $query->whereIn('status', Report::AGGREGATABLE_STATUSES);
        }
    }

    /**
     * @param  Builder<Report>  $query
     */
    private function applyDateFilter(Builder $query, ?string $dateFrom, ?string $dateTo, ?int $year): void
    {
        $ref = Report::referenceDateSql();

        if ($dateFrom !== null || $dateTo !== null) {
            if ($dateFrom !== null && $dateTo !== null) {
                $query->whereBetween($ref, [$dateFrom, $dateTo]);
            } elseif ($dateFrom !== null) {
                $query->whereDate($ref, '>=', $dateFrom);
            } else {
                $query->whereDate($ref, '<=', $dateTo);
            }

            return;
        }

        if ($year !== null) {
            Report::applyReferencePeriod($query, $year, range(1, 12));
        }
    }

    /**
     * @param  Builder<Report>  $query
     */
    private function applyLocationFilter(Builder $query, ?int $districtId, ?int $villageId): void
    {
        if ($districtId !== null) {
            $query->where('district_id', $districtId);
        }

        if ($villageId !== null) {
            $query->where('village_id', $villageId);
        }
    }

    /**
     * @param  Builder<Report>  $query
     */
    private function applyReportTypeFilter(Builder $query, ?string $reportType): void
    {
        if ($reportType === null) {
            return;
        }

        if (in_array($reportType, ['pest', 'equipment', 'fertilizer', 'irrigation', 'harvest', 'weather'], true)) {
            $query->where('report_type', $reportType);

            return;
        }

        if ($reportType === 'bibit') {
            $query->where(fn (Builder $q) => $this->whereBibit($q));

            return;
        }

        if ($reportType === 'lainnya') {
            $query->whereNotIn('report_type', self::NATIVE_TYPES)
                ->whereNot(fn (Builder $q) => $this->whereBibit($q));
        }
    }

    /**
     * Kriteria SQL yang sama dengan isBibitReport(): jenis bibit/seed, atau laporan di luar
     * empat kategori utama yang catatannya menyebut bibit/benih.
     *
     * @param  Builder<Report>  $q
     */
    private function whereBibit(Builder $q): void
    {
        $q->whereIn('report_type', ['bibit', 'seed'])
            ->orWhere(function (Builder $w): void {
                $w->whereNotIn('report_type', self::NATIVE_TYPES)
                    ->where(function (Builder $n): void {
                        $n->whereRaw("LOWER(COALESCE(notes, '')) LIKE ?", ['%bibit%'])
                            ->orWhereRaw("LOWER(COALESCE(notes, '')) LIKE ?", ['%benih%']);
                    });
            });
    }

    private function isBibitReport(Report $report): bool
    {
        if (in_array((string) $report->report_type, ['bibit', 'seed'], true)) {
            return true;
        }

        // Laporan hama/alsintan/pupuk/irigasi tetap di kategorinya sendiri walau menyebut benih.
        if (in_array((string) $report->report_type, self::NATIVE_TYPES, true)) {
            return false;
        }

        // Varietas pada laporan panen bukan penanda laporan bibit, jadi hanya catatan yang dipakai.
        $notes = mb_strtolower((string) ($report->notes ?? ''));

        return str_contains($notes, 'bibit') || str_contains($notes, 'benih');
    }

    private function isVerifiedStatus(string $status): bool
    {
        return in_array($status, Report::AGGREGATABLE_STATUSES, true);
    }

    private function statusBucket(string $status): string
    {
        if ($this->isVerifiedStatus($status)) {
            return 'verified';
        }
        if ($status === Report::STATUS_SUBMITTED) {
            return 'submitted';
        }
        if ($status === Report::STATUS_DRAFT) {
            return 'draft';
        }
        if ($status === Report::STATUS_REJECTED) {
            return 'rejected';
        }

        return 'other';
    }

    private function refDate(Report $report): Carbon
    {
        $date = $report->event_date ?? $report->report_date;

        return Carbon::parse((string) $date);
    }

    /**
     * @param  EloquentCollection<int, Report>  $reports
     * @return array<string, int>
     */
    private function buildSummary(EloquentCollection $reports): array
    {
        $verified = 0;
        $submitted = 0;
        $draft = 0;
        $rejected = 0;
        $withCoordinates = 0;
        $districtIds = [];
        $villageIds = [];

        foreach ($reports as $report) {
            $bucket = $this->statusBucket((string) $report->status);
            if ($bucket === 'verified') {
                $verified++;
            } elseif ($bucket === 'submitted') {
                $submitted++;
            } elseif ($bucket === 'draft') {
                $draft++;
            } elseif ($bucket === 'rejected') {
                $rejected++;
            }

            if ($report->latitude !== null && $report->longitude !== null) {
                $withCoordinates++;
            }

            $districtIds[(int) $report->district_id] = true;
            if ($report->village_id !== null) {
                $villageIds[(int) $report->village_id] = true;
            }
        }

        return [
            'total' => $reports->count(),
            'verified' => $verified,
            'submitted' => $submitted,
            'draft' => $draft,
            'rejected' => $rejected,
            'with_coordinates' => $withCoordinates,
            'districts_covered' => count($districtIds),
            'villages_covered' => count($villageIds),
        ];
    }

    /**
     * @param  EloquentCollection<int, Report>  $reports
     * @return array<string, mixed>
     */
    private function buildCategories(EloquentCollection $reports): array
    {
        $hama = $this->emptyCategory();
        $hama['affected_area_ha'] = 0.0;
        $hama['threatened_area_ha'] = 0.0;
        $hama['by_intensity'] = [];

        $alsintan = $this->emptyCategory();
        $alsintan['total_units'] = 0;
        $alsintan['by_condition'] = [];

        $pupuk = $this->emptyCategory();
        $pupuk['by_availability'] = [];

        $bibit = $this->emptyCategory();
        $bibit['top_varieties'] = [];
        $bibit['note'] = 'Laporan terkait bibit/benih dan varietas tanaman';
        /** @var array<string, int> $bibitVarietyCounts */
        $bibitVarietyCounts = [];

        $irigasi = $this->emptyCategory();
        $irigasi['service_area_ha'] = 0.0;
        $irigasi['by_condition'] = [];

        $lainnya = $this->emptyCategory();
        $lainnya['breakdown'] = ['harvest' => 0, 'weather' => 0, 'other' => 0];

        foreach ($reports as $report) {
            $type = (string) $report->report_type;
            $status = (string) $report->status;

            if ($type === 'pest') {
                $this->incrementStatus($hama, $status);
                $detail = $report->pestDetail;
                if ($detail !== null) {
                    $hama['affected_area_ha'] = round((float) $hama['affected_area_ha'] + (float) ($detail->affected_area_ha ?? 0), 2);
                    $hama['threatened_area_ha'] = round((float) $hama['threatened_area_ha'] + (float) ($detail->threatened_area_ha ?? 0), 2);
                    $intensity = trim((string) ($detail->intensity_level ?? ''));
                    if ($intensity !== '') {
                        /** @var array<string, int> $byIntensity */
                        $byIntensity = $hama['by_intensity'];
                        $byIntensity[$intensity] = ($byIntensity[$intensity] ?? 0) + 1;
                        $hama['by_intensity'] = $byIntensity;
                    }
                }
            } elseif ($type === 'equipment') {
                $this->incrementStatus($alsintan, $status);
                $detail = $report->equipmentDetail;
                if ($detail !== null) {
                    $alsintan['total_units'] = (int) $alsintan['total_units'] + (int) ($detail->unit_count ?? 0);
                    $condition = trim((string) ($detail->condition_status ?? ''));
                    if ($condition !== '') {
                        /** @var array<string, int> $byCondition */
                        $byCondition = $alsintan['by_condition'];
                        $byCondition[$condition] = ($byCondition[$condition] ?? 0) + 1;
                        $alsintan['by_condition'] = $byCondition;
                    }
                }
            } elseif ($type === 'fertilizer') {
                $this->incrementStatus($pupuk, $status);
                $detail = $report->fertilizerDetail;
                if ($detail !== null) {
                    $availability = trim((string) ($detail->availability_status ?? ''));
                    if ($availability !== '') {
                        /** @var array<string, int> $byAvailability */
                        $byAvailability = $pupuk['by_availability'];
                        $byAvailability[$availability] = ($byAvailability[$availability] ?? 0) + 1;
                        $pupuk['by_availability'] = $byAvailability;
                    }
                }
            } elseif ($type === 'irrigation') {
                $this->incrementStatus($irigasi, $status);
                $detail = $report->irrigationDetail;
                if ($detail !== null) {
                    $irigasi['service_area_ha'] = round((float) $irigasi['service_area_ha'] + (float) ($detail->service_area_ha ?? 0), 2);
                    $condition = trim((string) ($detail->physical_condition ?? ''));
                    if ($condition !== '') {
                        /** @var array<string, int> $byCondition */
                        $byCondition = $irigasi['by_condition'];
                        $byCondition[$condition] = ($byCondition[$condition] ?? 0) + 1;
                        $irigasi['by_condition'] = $byCondition;
                    }
                }
            } elseif ($this->isBibitReport($report)) {
                $this->incrementStatus($bibit, $status);
                $harvestDetail = $report->harvestDetail;
                $variety = $harvestDetail !== null ? trim((string) ($harvestDetail->variety ?? '')) : '';
                if ($variety !== '') {
                    $bibitVarietyCounts[$variety] = ($bibitVarietyCounts[$variety] ?? 0) + 1;
                }
            } else {
                $this->incrementStatus($lainnya, $status);
                /** @var array{harvest: int, weather: int, other: int} $breakdown */
                $breakdown = $lainnya['breakdown'];
                if ($type === 'harvest') {
                    $breakdown['harvest']++;
                } elseif ($type === 'weather') {
                    $breakdown['weather']++;
                } else {
                    $breakdown['other']++;
                }
                $lainnya['breakdown'] = $breakdown;
            }
        }

        arsort($bibitVarietyCounts);
        $topVarieties = [];
        foreach (array_slice($bibitVarietyCounts, 0, 5, true) as $name => $count) {
            $topVarieties[] = ['name' => (string) $name, 'count' => (int) $count];
        }
        $bibit['top_varieties'] = $topVarieties;

        $hama['affected_area_ha'] = round((float) $hama['affected_area_ha'], 2);
        $hama['threatened_area_ha'] = round((float) $hama['threatened_area_ha'], 2);
        $irigasi['service_area_ha'] = round((float) $irigasi['service_area_ha'], 2);

        return [
            'hama' => $hama,
            'alsintan' => $alsintan,
            'pupuk' => $pupuk,
            'bibit' => $bibit,
            'irigasi' => $irigasi,
            'lainnya' => $lainnya,
        ];
    }

    /**
     * @return array{total: int, verified: int, submitted: int, draft: int, rejected: int}
     */
    private function emptyCategory(): array
    {
        return [
            'total' => 0,
            'verified' => 0,
            'submitted' => 0,
            'draft' => 0,
            'rejected' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $category
     */
    private function incrementStatus(array &$category, string $status): void
    {
        $category['total'] = ((int) $category['total']) + 1;
        $bucket = $this->statusBucket($status);
        if ($bucket === 'verified') {
            $category['verified'] = ((int) $category['verified']) + 1;
        } elseif ($bucket === 'submitted') {
            $category['submitted'] = ((int) $category['submitted']) + 1;
        } elseif ($bucket === 'draft') {
            $category['draft'] = ((int) $category['draft']) + 1;
        } elseif ($bucket === 'rejected') {
            $category['rejected'] = ((int) $category['rejected']) + 1;
        }
    }

    /**
     * @param  EloquentCollection<int, Report>  $reports
     * @return array<string, mixed>
     */
    private function buildReporters(EloquentCollection $reports): array
    {
        /** @var array<int, array<string, mixed>> $byUser */
        $byUser = [];
        foreach ($reports as $report) {
            $userId = (int) $report->user_id;
            if (! isset($byUser[$userId])) {
                $reporter = $report->user instanceof User ? $report->user : null;
                $byUser[$userId] = [
                    'user_id' => $userId,
                    'name' => $reporter !== null ? (string) $reporter->name : '-',
                    'mitra_code' => $reporter?->mitra_code,
                    'district_name' => $reporter?->assignedDistrict?->name,
                    'total_laporan' => 0,
                    'diverifikasi' => 0,
                    'dikirim' => 0,
                    'ditolak' => 0,
                    'last_report_date' => null,
                ];
            }

            $byUser[$userId]['total_laporan']++;
            $bucket = $this->statusBucket((string) $report->status);
            if ($bucket === 'verified') {
                $byUser[$userId]['diverifikasi']++;
            } elseif ($bucket === 'submitted') {
                $byUser[$userId]['dikirim']++;
            } elseif ($bucket === 'rejected') {
                $byUser[$userId]['ditolak']++;
            }

            $date = $this->refDate($report)->toDateString();
            $current = $byUser[$userId]['last_report_date'];
            if ($current === null || $date > $current) {
                $byUser[$userId]['last_report_date'] = $date;
            }
        }

        $rows = array_values($byUser);
        usort($rows, static function (array $a, array $b): int {
            $cmp = ((int) $b['total_laporan']) <=> ((int) $a['total_laporan']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp((string) $a['name'], (string) $b['name']);
        });

        $rows = array_slice($rows, 0, 15);
        $totalPetugasAktif = (int) User::role('petugas')->where('is_active', true)->count();
        $petugasMelapor = count($byUser);
        $totalLaporan = $reports->count();
        $rataRata = $petugasMelapor > 0 ? round($totalLaporan / $petugasMelapor, 2) : 0.0;

        return [
            'summary' => [
                'total_petugas_aktif' => $totalPetugasAktif,
                'petugas_melapor' => $petugasMelapor,
                'total_laporan' => $totalLaporan,
                'rata_rata_laporan' => $rataRata,
            ],
            'top_reporters' => $rows,
        ];
    }

    /**
     * @param  EloquentCollection<int, Report>  $reports
     * @return list<array<string, mixed>>
     */
    private function buildMapPoints(EloquentCollection $reports): array
    {
        /** @var list<array<string, mixed>> $points */
        $points = [];
        foreach ($reports as $report) {
            if ($report->latitude === null || $report->longitude === null) {
                continue;
            }

            $reporter = $report->user instanceof User ? $report->user : null;
            $points[] = [
                'id' => (int) $report->id,
                'report_number' => $report->report_number !== null ? (string) $report->report_number : null,
                'report_type' => (string) $report->report_type,
                'status' => (string) $report->status,
                'report_date' => $this->refDate($report)->toDateString(),
                'latitude' => (float) $report->latitude,
                'longitude' => (float) $report->longitude,
                'district_id' => (int) $report->district_id,
                'district_name' => $report->district?->name,
                'village_id' => $report->village_id !== null ? (int) $report->village_id : null,
                'village_name' => $report->village?->name,
                'location_name' => $report->location_name !== null ? (string) $report->location_name : null,
                'notes' => $report->notes !== null ? (string) $report->notes : null,
                'user_name' => $reporter !== null ? (string) $reporter->name : null,
                '_sort' => $this->refDate($report)->getTimestamp(),
            ];
        }

        usort($points, static function (array $a, array $b): int {
            return ((int) $b['_sort']) <=> ((int) $a['_sort']);
        });
        $points = array_slice($points, 0, 500);

        return array_map(static function (array $point): array {
            unset($point['_sort']);

            return $point;
        }, $points);
    }

    /**
     * @param  EloquentCollection<int, Report>  $reports
     * @return array<string, mixed>
     */
    private function buildTrends(EloquentCollection $reports, string $granularity, ?string $dateFrom, ?string $dateTo, ?int $year, ?int $selectedDistrictId): array
    {
        $seriesBuckets = $this->buildSeriesBuckets($reports, $granularity, $dateFrom, $dateTo, $year);
        $byDistrict = $this->buildDistrictTrends($reports);
        $byVillage = $this->buildVillageTrends($reports, $selectedDistrictId);

        return [
            'granularity' => $granularity,
            'series' => $seriesBuckets,
            'by_district' => $byDistrict,
            'by_village' => $byVillage,
        ];
    }

    /**
     * @param  EloquentCollection<int, Report>  $reports
     * @return list<array<string, mixed>>
     */
    private function buildSeriesBuckets(EloquentCollection $reports, string $granularity, ?string $dateFrom, ?string $dateTo, ?int $year): array
    {
        [$start, $end] = $this->resolveSeriesRange($reports, $granularity, $dateFrom, $dateTo, $year);
        /** @var array<string, array<string, mixed>> $buckets */
        $buckets = [];

        $cursor = $start->copy();
        while ($cursor->lessThanOrEqualTo($end)) {
            [$key, $label, $next] = $this->bucketKeyLabelNext($cursor, $granularity);
            $buckets[$key] = [
                'key' => $key,
                'label' => $label,
                'total' => 0,
                'hama' => 0,
                'alsintan' => 0,
                'pupuk' => 0,
                'bibit' => 0,
                'irigasi' => 0,
                'lainnya' => 0,
            ];
            $cursor = $next;
        }

        foreach ($reports as $report) {
            $ref = $this->refDate($report);
            $key = $this->bucketKeyForDate($ref, $granularity);
            if (! isset($buckets[$key])) {
                // include out-of-default-range but in-filter data (e.g. custom range) by creating bucket
                [$label] = $this->bucketKeyLabelForDate($ref, $granularity);
                $buckets[$key] = [
                    'key' => $key,
                    'label' => $label,
                    'total' => 0,
                    'hama' => 0,
                    'alsintan' => 0,
                    'pupuk' => 0,
                    'bibit' => 0,
                    'irigasi' => 0,
                    'lainnya' => 0,
                ];
            }

            $buckets[$key]['total']++;
            $category = $this->categoryKeyForReport($report);
            $buckets[$key][$category] = ((int) $buckets[$key][$category]) + 1;
        }

        ksort($buckets);

        /** @var list<array<string, mixed>> $series */
        $series = array_values($buckets);

        return $series;
    }

    /**
     * @param  EloquentCollection<int, Report>  $reports
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveSeriesRange(EloquentCollection $reports, string $granularity, ?string $dateFrom, ?string $dateTo, ?int $year): array
    {
        if ($dateFrom !== null && $dateTo !== null) {
            $start = Carbon::parse($dateFrom)->startOfDay();
            $end = Carbon::parse($dateTo)->endOfDay();

            return [$this->normalizeStart($start, $granularity), $this->normalizeEnd($end, $granularity)];
        }

        if ($dateFrom !== null) {
            $start = Carbon::parse($dateFrom)->startOfDay();
            $end = Carbon::now()->endOfDay();

            return [$this->normalizeStart($start, $granularity), $this->normalizeEnd($end, $granularity)];
        }

        if ($dateTo !== null) {
            $end = Carbon::parse($dateTo)->endOfDay();
            $start = $this->defaultStartForEnd($end, $granularity, $year);

            return [$this->normalizeStart($start, $granularity), $this->normalizeEnd($end, $granularity)];
        }

        if ($year !== null) {
            $start = Carbon::create($year, 1, 1)->startOfDay();
            $end = Carbon::create($year, 12, 31)->endOfDay();

            // Per hari setahun penuh = 365 batang yang tak terbaca; tampilkan 30 hari terakhir tahun itu.
            if ($granularity === 'daily') {
                $end = $end->greaterThan(Carbon::now()) ? Carbon::now()->endOfDay() : $end;
                $start = $end->copy()->subDays(29)->startOfDay()->max($start);
            }

            return [$this->normalizeStart($start, $granularity), $this->normalizeEnd($end, $granularity)];
        }

        if ($granularity === 'yearly') {
            $currentYear = (int) Carbon::now()->format('Y');
            $minYear = $currentYear;
            $maxYear = $currentYear;
            foreach ($reports as $report) {
                $y = (int) $this->refDate($report)->format('Y');
                if ($y < $minYear) {
                    $minYear = $y;
                }
                if ($y > $maxYear) {
                    $maxYear = $y;
                }
            }
            $start = Carbon::create($minYear, 1, 1)->startOfYear();
            $end = Carbon::create($maxYear, 12, 31)->endOfYear();

            return [$start, $end];
        }

        $now = Carbon::now();
        $start = $this->defaultStartForEnd($now, $granularity, null);

        return [$this->normalizeStart($start, $granularity), $this->normalizeEnd($now, $granularity)];
    }

    private function defaultStartForEnd(Carbon $end, string $granularity, ?int $year): Carbon
    {
        return match ($granularity) {
            'daily' => $end->copy()->subDays(29)->startOfDay(),
            'weekly' => $end->copy()->subWeeks(11)->startOfWeek(Carbon::MONDAY),
            'monthly' => $year !== null
                ? Carbon::create($year, 1, 1)->startOfMonth()
                : $end->copy()->subMonths(11)->startOfMonth(),
            'yearly' => $this->defaultYearlyStart($end),
            default => $end->copy()->subMonths(11)->startOfMonth(),
        };
    }

    private function defaultYearlyStart(Carbon $end): Carbon
    {
        // Default window; yearly range may be expanded from actual data in buildSeriesBuckets.
        return $end->copy()->subYears(4)->startOfYear();
    }

    private function normalizeStart(Carbon $date, string $granularity): Carbon
    {
        return match ($granularity) {
            'daily' => $date->copy()->startOfDay(),
            'weekly' => $date->copy()->startOfWeek(Carbon::MONDAY),
            'monthly' => $date->copy()->startOfMonth(),
            'yearly' => $date->copy()->startOfYear(),
            default => $date->copy()->startOfMonth(),
        };
    }

    private function normalizeEnd(Carbon $date, string $granularity): Carbon
    {
        return match ($granularity) {
            'daily' => $date->copy()->endOfDay(),
            'weekly' => $date->copy()->endOfWeek(Carbon::SUNDAY),
            'monthly' => $date->copy()->endOfMonth(),
            'yearly' => $date->copy()->endOfYear(),
            default => $date->copy()->endOfMonth(),
        };
    }

    /**
     * @return array{0: string, 1: string, 2: Carbon}
     */
    private function bucketKeyLabelNext(Carbon $cursor, string $granularity): array
    {
        if ($granularity === 'daily') {
            $key = $cursor->format('Y-m-d');
            $label = $cursor->locale('id')->isoFormat('D MMM');

            return [$key, $label, $cursor->copy()->addDay()];
        }

        if ($granularity === 'weekly') {
            $key = $cursor->format('o-\\WW');
            $label = 'Mg W'.$cursor->isoWeek().' \''.$cursor->format('y');

            return [$key, $label, $cursor->copy()->addWeek()];
        }

        if ($granularity === 'yearly') {
            $key = $cursor->format('Y');
            $label = $cursor->format('Y');

            return [$key, $label, $cursor->copy()->addYear()];
        }

        // monthly
        $key = $cursor->format('Y-m');
        $label = $cursor->locale('id')->isoFormat('MMM Y');

        return [$key, $label, $cursor->copy()->addMonth()];
    }

    private function bucketKeyForDate(Carbon $date, string $granularity): string
    {
        return match ($granularity) {
            'daily' => $date->format('Y-m-d'),
            'weekly' => $date->copy()->startOfWeek(Carbon::MONDAY)->format('o-\\WW'),
            'yearly' => $date->format('Y'),
            default => $date->format('Y-m'),
        };
    }

    /**
     * @return array{0: string}
     */
    private function bucketKeyLabelForDate(Carbon $date, string $granularity): array
    {
        $d = $date->copy();
        if ($granularity === 'daily') {
            return [$d->locale('id')->isoFormat('D MMM')];
        }
        if ($granularity === 'weekly') {
            $d = $d->startOfWeek(Carbon::MONDAY);

            return ['Mg W'.$d->isoWeek().' \''.$d->format('y')];
        }
        if ($granularity === 'yearly') {
            return [$d->format('Y')];
        }

        return [$d->locale('id')->isoFormat('MMM Y')];
    }

    private function categoryKeyForReport(Report $report): string
    {
        $type = (string) $report->report_type;
        if ($type === 'pest') {
            return 'hama';
        }
        if ($type === 'equipment') {
            return 'alsintan';
        }
        if ($type === 'fertilizer') {
            return 'pupuk';
        }
        if ($type === 'irrigation') {
            return 'irigasi';
        }

        // Setiap laporan masuk tepat satu kategori, sehingga jumlah keenam kategori = total.
        return $this->isBibitReport($report) ? 'bibit' : 'lainnya';
    }

    /**
     * @param  EloquentCollection<int, Report>  $reports
     * @return list<array<string, mixed>>
     */
    private function buildDistrictTrends(EloquentCollection $reports): array
    {
        /** @var array<int, array<string, mixed>> $rows */
        $rows = [];
        foreach ($reports as $report) {
            $districtId = (int) $report->district_id;
            if (! isset($rows[$districtId])) {
                $rows[$districtId] = [
                    'district_id' => $districtId,
                    'district_code' => $report->district?->code !== null ? (string) $report->district->code : '',
                    'district_name' => $report->district?->name !== null ? (string) $report->district->name : '-',
                    'total' => 0,
                    'hama' => 0,
                    'alsintan' => 0,
                    'pupuk' => 0,
                    'bibit' => 0,
                    'irigasi' => 0,
                    'lainnya' => 0,
                    'verified' => 0,
                    'submitted' => 0,
                ];
            }

            $rows[$districtId]['total']++;
            $cat = $this->categoryKeyForReport($report);
            $rows[$districtId][$cat] = ((int) $rows[$districtId][$cat]) + 1;

            $bucket = $this->statusBucket((string) $report->status);
            if ($bucket === 'verified') {
                $rows[$districtId]['verified']++;
            } elseif ($bucket === 'submitted') {
                $rows[$districtId]['submitted']++;
            }
        }

        /** @var list<array<string, mixed>> $districtList */
        $districtList = array_values(array_filter($rows, static fn (array $row): bool => ((int) $row['total']) > 0));
        usort($districtList, static function (array $a, array $b): int {
            $cmp = ((int) $b['total']) <=> ((int) $a['total']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp((string) $a['district_name'], (string) $b['district_name']);
        });

        return $districtList;
    }

    /**
     * @param  EloquentCollection<int, Report>  $reports
     * @return list<array<string, mixed>>
     */
    private function buildVillageTrends(EloquentCollection $reports, ?int $selectedDistrictId): array
    {
        /** @var array<int, array<string, mixed>> $rows */
        $rows = [];
        foreach ($reports as $report) {
            if ($report->village_id === null) {
                continue;
            }
            $villageId = (int) $report->village_id;
            if (! isset($rows[$villageId])) {
                $rows[$villageId] = [
                    'village_id' => $villageId,
                    'village_name' => $report->village?->name !== null ? (string) $report->village->name : '-',
                    'district_id' => (int) $report->district_id,
                    'district_name' => $report->district?->name !== null ? (string) $report->district->name : '-',
                    'total' => 0,
                    'hama' => 0,
                    'alsintan' => 0,
                    'pupuk' => 0,
                    'bibit' => 0,
                    'irigasi' => 0,
                    'lainnya' => 0,
                    'verified' => 0,
                ];
            }

            $rows[$villageId]['total']++;
            $cat = $this->categoryKeyForReport($report);
            $rows[$villageId][$cat] = ((int) $rows[$villageId][$cat]) + 1;
            if ($this->isVerifiedStatus((string) $report->status)) {
                $rows[$villageId]['verified']++;
            }
        }

        $rows = array_values(array_filter($rows, static fn (array $row): bool => ((int) $row['total']) > 0));
        usort($rows, static function (array $a, array $b): int {
            $cmp = ((int) $b['total']) <=> ((int) $a['total']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp((string) $a['village_name'], (string) $b['village_name']);
        });

        if ($selectedDistrictId === null) {
            $rows = array_slice($rows, 0, 25);
        }

        return $rows;
    }
}
