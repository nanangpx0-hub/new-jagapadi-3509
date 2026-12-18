<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BmkgForecast;
use App\Models\ClimateDaily;
use App\Models\Report;
use App\Models\ReportWeatherDetail;
use Illuminate\Support\Carbon;

/**
 * Pembanding laporan cuaca petugas dengan data cuaca eksternal pada kecamatan/desa
 * dan tanggal kejadian yang sama:
 *  - prakiraan BMKG (desa, bila tersedia untuk tanggal itu),
 *  - estimasi CHIRPS (satelit + pos hujan) dan ERA5 (reanalisis) per kecamatan.
 *
 * Hasilnya hanya PERINGATAN untuk verifikator, tidak memblokir. Flag dibuat hanya
 * bila SEMUA sumber yang tersedia sepakat bertentangan dengan laporan (konservatif).
 */
final class WeatherComparisonService
{
    private const TZ = 'Asia/Jakarta';

    /**
     * @return array{
     *     tanggal: string|null,
     *     kondisi_laporan: string|null,
     *     sumber: list<array{sumber: string, label: string, hujan_hari_mm: float|null, hujan_kemarin_mm: float|null, hujan_30_hari_mm: float|null, kondisi: string|null, catatan: string}>,
     *     kesimpulan: string,
     *     pesan: string
     * }
     */
    public function compare(Report $report): array
    {
        $detail = $report->getRelationValue('weatherDetail');
        $rawDate = $report->event_date ?? $report->report_date;
        $dateString = (string) $rawDate !== ''
            ? Carbon::parse((string) $rawDate)->toDateString()
            : null;
        $base = [
            'tanggal' => $dateString,
            'kondisi_laporan' => $detail instanceof ReportWeatherDetail ? $detail->weather_condition : null,
            'sumber' => [],
            'kesimpulan' => 'tidak_ada_data',
            'pesan' => 'Belum ada data cuaca eksternal untuk tanggal dan wilayah laporan ini.',
        ];
        if (! $detail instanceof ReportWeatherDetail || $dateString === null || ! $report->district_id) {
            return $base;
        }

        $day = Carbon::parse($dateString, self::TZ);
        $sources = array_values(array_filter([
            $this->bmkg($report, $day),
            $this->climate((int) $report->district_id, $day, 'chirps', 'CHIRPS (satelit)'),
            $this->climate((int) $report->district_id, $day, 'era5', 'ERA5 (reanalisis)'),
        ]));
        $base['sumber'] = $sources;
        if ($sources === []) {
            return $base;
        }

        [$kesimpulan, $pesan] = $this->judge((string) $detail->weather_condition, $sources);
        $base['kesimpulan'] = $kesimpulan;
        $base['pesan'] = $pesan;

        return $base;
    }

    /**
     * Flag kewajaran untuk PlausibilityCheckService.
     *
     * @return list<array{kode: string, pesan: string, nilai: float, batas: string}>
     */
    public function flags(Report $report): array
    {
        $result = $this->compare($report);
        if ($result['kesimpulan'] !== 'berbeda') {
            return [];
        }
        $rain = array_values(array_filter(array_map(fn ($s) => $s['hujan_hari_mm'], $result['sumber']), fn ($v) => $v !== null));

        return [[
            'kode' => 'cuaca_berbeda_estimasi',
            'pesan' => $result['pesan'],
            'nilai' => $rain === [] ? 0.0 : round(max($rain), 1),
            'batas' => implode(', ', array_map(fn ($s) => $s['sumber'], $result['sumber'])),
        ]];
    }

    /**
     * @param  list<array{sumber: string, hujan_hari_mm: float|null, hujan_kemarin_mm: float|null, hujan_30_hari_mm: float|null}>  $sources
     * @return array{0: string, 1: string}
     */
    private function judge(string $kondisi, array $sources): array
    {
        $cfg = (array) config('climate.comparison');
        $wet = (array) ($cfg['wet_conditions'] ?? ['Hujan Lebat', 'Banjir']);
        $dryDay = (array) ($cfg['dry_day_conditions'] ?? ['Cerah']);
        $drought = (array) ($cfg['drought_conditions'] ?? ['Kekeringan']);
        $names = implode(', ', array_map(fn ($s) => $s['sumber'], $sources));

        if (in_array($kondisi, $wet, true)) {
            $limit = (float) ($cfg['wet_min_rain_mm'] ?? 1.0);
            // Hujan hari itu atau sehari sebelumnya (banjir dapat menyusul hujan kemarin).
            $values = array_map(fn ($s) => max((float) ($s['hujan_hari_mm'] ?? 0), (float) ($s['hujan_kemarin_mm'] ?? 0)), $this->withDaily($sources));
            if ($values !== [] && max($values) < $limit) {
                return ['berbeda', "Laporan \"{$kondisi}\", tetapi semua sumber ({$names}) mencatat hujan < ".self::fmt($limit).' mm pada hari itu dan sehari sebelumnya.'];
            }
        } elseif (in_array($kondisi, $dryDay, true)) {
            $limit = (float) ($cfg['dry_max_rain_mm'] ?? 20.0);
            $values = array_map(fn ($s) => (float) $s['hujan_hari_mm'], $this->withDaily($sources));
            if ($values !== [] && min($values) >= $limit) {
                return ['berbeda', "Laporan \"{$kondisi}\", tetapi semua sumber ({$names}) mencatat hujan ≥ ".self::fmt($limit).' mm pada hari itu.'];
            }
        } elseif (in_array($kondisi, $drought, true)) {
            $limit = (float) ($cfg['drought_max_rain_30d_mm'] ?? 150.0);
            $values = array_values(array_filter(array_map(fn ($s) => $s['hujan_30_hari_mm'], $sources), fn ($v) => $v !== null));
            if ($values !== [] && min($values) >= $limit) {
                return ['berbeda', "Laporan \"{$kondisi}\", tetapi semua sumber ({$names}) mencatat hujan ≥ ".self::fmt($limit).' mm dalam 30 hari terakhir.'];
            }
        }

        return ['sesuai', 'Tidak ada pertentangan jelas antara laporan dan data cuaca eksternal.'];
    }

    /** @param list<array<string, mixed>> $sources */
    private function withDaily(array $sources): array
    {
        return array_values(array_filter($sources, fn ($s) => $s['hujan_hari_mm'] !== null));
    }

    /** @return array<string, mixed>|null */
    private function bmkg(Report $report, Carbon $day): ?array
    {
        $start = $day->copy()->startOfDay()->utc();
        $end = $day->copy()->endOfDay()->utc();
        $query = BmkgForecast::query()->whereBetween('valid_at', [$start, $end]);
        $query = $report->village_id
            ? $query->where('village_id', (int) $report->village_id)
            : $query->where('district_id', (int) $report->district_id);
        $slots = $query->get(['village_id', 'tp_mm', 'weather_desc']);
        if ($slots->isEmpty()) {
            return null;
        }

        // Rata-rata total harian antar-desa (bila memakai tingkat kecamatan).
        $perVillage = $slots->groupBy('village_id')->map(fn ($g) => $g->sum(fn ($s) => (float) ($s->tp_mm ?? 0)));
        $descs = $slots->pluck('weather_desc')->filter()->countBy()->sortDesc();

        return [
            'sumber' => 'bmkg',
            'label' => 'Prakiraan BMKG'.($report->village_id ? ' (desa)' : ' (kecamatan)'),
            'hujan_hari_mm' => round((float) $perVillage->avg(), 1),
            'hujan_kemarin_mm' => null,
            'hujan_30_hari_mm' => null,
            'kondisi' => $descs->keys()->first(),
            'catatan' => 'Prakiraan, bukan pengamatan.',
        ];
    }

    /** @return array<string, mixed>|null */
    private function climate(int $districtId, Carbon $day, string $source, string $label): ?array
    {
        $date = $day->toDateString();
        $rows = ClimateDaily::where('district_id', $districtId)->where('source', $source)
            ->whereBetween('date', [$day->copy()->subDays(29)->toDateString(), $date])
            ->pluck('rain_mm', 'date')
            ->mapWithKeys(fn ($v, $k) => [substr((string) $k, 0, 10) => $v]);
        if (! $rows->has($date)) {
            return null;
        }
        $yesterday = $day->copy()->subDay()->toDateString();

        return [
            'sumber' => $source,
            'label' => $label,
            'hujan_hari_mm' => $rows[$date] !== null ? round((float) $rows[$date], 1) : null,
            'hujan_kemarin_mm' => $rows->has($yesterday) && $rows[$yesterday] !== null ? round((float) $rows[$yesterday], 1) : null,
            'hujan_30_hari_mm' => $rows->count() >= 25 ? round((float) $rows->sum(), 1) : null,
            'kondisi' => null,
            'catatan' => 'Estimasi tingkat kecamatan, bukan pengamatan.',
        ];
    }

    private static function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',');
    }
}
