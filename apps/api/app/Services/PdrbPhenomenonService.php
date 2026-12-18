<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\KsaMonthly;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\ReportPestDetail;
use App\Models\ReportWeatherDetail;
use App\Support\AreaDeduplicator;

/**
 * Template fenomena pendukung PDRB Lapangan Usaha A (P2-1).
 * Rule-based/deterministik — tanpa LLM.
 */
final class PdrbPhenomenonService
{
    public function __construct(
        private readonly AreaDeduplicator $areaDeduplicator,
        private readonly ProducerPriceService $producerPriceService,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function build(int $year, int $quarter, ?int $ownerId = null): array
    {
        $result = [];
        /** @var array<string, array{nama: string, komoditas: list<string>}> $definitions */
        $definitions = config('bps.pdrb.subkategori', []);
        foreach ($definitions as $code => $definition) {
            $current = $this->metric($year, $quarter, $definition['komoditas'], $ownerId);
            $previous = $this->metric(...$this->previousPeriod($year, $quarter), commodities: $definition['komoditas'], ownerId: $ownerId);
            $yearAgo = $this->metric($year - 1, $quarter, $definition['komoditas'], $ownerId);

            $result[] = [
                'kode' => $code,
                'nama' => $definition['nama'],
                'komoditas' => $definition['komoditas'],
                'indikator_utama' => [
                    'nama' => 'Luas panen (Ha)',
                    'nilai' => $current['luas_panen_ha'],
                    'satuan' => 'Ha',
                    'sumber_nilai' => $current['sumber_nilai'],
                ],
                'perubahan' => [
                    'luas_panen_q_to_q' => $this->change($current['luas_panen_ha'], $previous['luas_panen_ha']),
                    'luas_panen_y_on_y' => $this->change($current['luas_panen_ha'], $yearAgo['luas_panen_ha']),
                    'jumlah_laporan_q_to_q' => $this->change($current['jumlah_laporan'], $previous['jumlah_laporan']),
                    'jumlah_laporan_y_on_y' => $this->change($current['jumlah_laporan'], $yearAgo['jumlah_laporan']),
                    'produksi_q_to_q' => $this->change($current['produksi_estimasi_ton'], $previous['produksi_estimasi_ton']),
                    'produksi_y_on_y' => $this->change($current['produksi_estimasi_ton'], $yearAgo['produksi_estimasi_ton']),
                    'harga_q_to_q' => $this->change((float) ($current['harga_produsen_rata2'] ?? 0), (float) ($previous['harga_produsen_rata2'] ?? 0)),
                    'harga_y_on_y' => $this->change((float) ($current['harga_produsen_rata2'] ?? 0), (float) ($yearAgo['harga_produsen_rata2'] ?? 0)),
                ],
                'produksi_estimasi_ton' => $current['produksi_estimasi_ton'],
                'harga_produsen_rata2' => $current['harga_produsen_rata2'],
                'kekuatan_bukti' => $current['kekuatan_bukti'],
                'narasi' => $this->narasi($definition['nama'], $current, $previous, $yearAgo),
                'penyebab' => $current['penyebab'],
                'penyebab_rinci' => $current['penyebab_rinci'],
                'sumber' => $current['sumber'],
                'luas_terdampak_ha' => $current['luas_terdampak_ha'],
                'ksa_simulasi' => $current['ksa_simulasi'],
                'cakupan' => $definition['komoditas'] === [] ? 'tidak_tercakup' : 'tercakup',
                'catatan' => $definition['komoditas'] === []
                    ? (string) config('bps.pdrb.tidak_tercakup_catatan')
                    : null,
            ];
        }

        return $result;
    }

    /** @param array<string, mixed> $current @param array<string, mixed> $previous @param array<string, mixed> $yearAgo */
    private function narasi(string $nama, array $current, array $previous, array $yearAgo): string
    {
        $bukti = $current['kekuatan_bukti'] ?? [];
        $label = $bukti['label'] ?? 'lemah';
        $laporan = (int) ($bukti['jumlah_laporan'] ?? 0);
        $kecamatan = (int) ($bukti['jumlah_kecamatan'] ?? 0);
        $teks = $nama.': luas panen '.$current['luas_panen_ha'].' Ha, produksi estimasi '
            .$current['produksi_estimasi_ton'].' ton';
        if (($current['harga_produsen_rata2'] ?? null) !== null) {
            $teks .= ', harga produsen Rp'.$current['harga_produsen_rata2'].'/kg';
        }
        $curProd = (float) ($current['produksi_estimasi_ton'] ?? 0);
        $deltaQtq = round($curProd - (float) ($previous['produksi_estimasi_ton'] ?? 0), 2);
        $deltaYoy = round($curProd - (float) ($yearAgo['produksi_estimasi_ton'] ?? 0), 2);
        $fmtDelta = static fn (float $d): string => ($d > 0 ? '+' : '').$d;
        $teks .= '. Perubahan q-to-q produksi '.$fmtDelta($deltaQtq)
           .' ton, y-on-y '.$fmtDelta($deltaYoy).' ton. '
            .'(bukti lapangan: '.$label.', '.$laporan.' laporan dari '.$kecamatan.' kecamatan).';
        if ($current['ksa_simulasi'] ?? false) {
            $teks .= ' PERINGATAN: angka KSA berstatus simulasi, bukan angka resmi BPS.';
        }

        return $teks;
    }

    /** @return array{0: int, 1: int} */
    private function previousPeriod(int $year, int $quarter): array
    {
        if ($quarter > 1) {
            return [$year, $quarter - 1];
        }

        return [$year - 1, 4];
    }

    /**
     * Hitung metrik satu subkategori pada satu triwulan.
     *
     * @param  list<string>  $commodities
     * @return array{luas_panen_ha: float, jumlah_laporan: int, luas_terdampak_ha: float, penyebab: list<string>, penyebab_rinci: list<array<string, mixed>>, produktivitas_ton_ha: float, produksi_estimasi_ton: float, harga_produsen_rata2: float|null, kekuatan_bukti: array<string, mixed>, sumber: list<string>, sumber_nilai: string, ksa_simulasi: bool}
     */
    private function metric(int $year, int $quarter, array $commodities, ?int $ownerId = null): array
    {
        $startMonth = ($quarter - 1) * 3 + 1;
        $endMonth = $quarter * 3;

        $query = Report::with(['harvestDetail', 'pestDetail', 'weatherDetail'])
            ->whereIn('status', Report::AGGREGATABLE_STATUSES)
            ->whereIn('commodity', $commodities);
        Report::applyReferencePeriod($query, $year, range($startMonth, $endMonth));
        $reports = $query
            ->when($ownerId !== null, static fn ($q) => $q->where('user_id', $ownerId))
            ->orderBy('report_date')
            ->get();

        // FIX-8: luas panen/terdampak dihitung dari data yang sudah deduplikasi.
        $areas = $this->areaDeduplicator->areas($reports);
        $harvestArea = $areas['harvest'];
        $affectedArea = round($areas['pest'] + $areas['weather'], 2);
        /** @var array<string, array{penyebab: string, jumlah_laporan: int, luas_ha: float}> $rinci */
        $rinci = [];
        $tambahPenyebab = static function (string $label, float $luas) use (&$rinci): void {
            if (! isset($rinci[$label])) {
                $rinci[$label] = ['penyebab' => $label, 'jumlah_laporan' => 0, 'luas_ha' => 0.0];
            }
            $rinci[$label]['jumlah_laporan']++;
            $rinci[$label]['luas_ha'] += $luas;
        };
        /** @var list<string> $sumber */
        $sumber = [];
        foreach ($reports as $report) {
            if ($report->report_number !== null) {
                $sumber[] = (string) $report->report_number;
            }
            $pest = $report->getRelationValue('pestDetail');
            if ($pest instanceof ReportPestDetail) {
                $tambahPenyebab('Serangan OPT ('.$pest->intensity_level.')', (float) $pest->affected_area_ha);
            }
            $weather = $report->getRelationValue('weatherDetail');
            if ($weather instanceof ReportWeatherDetail) {
                $tambahPenyebab('Cuaca: '.$weather->weather_condition, (float) $weather->impacted_area_ha);
            }
            if (is_array($report->statistical_impacts)) {
                foreach ($report->statistical_impacts as $impact) {
                    $tambahPenyebab('Dampak statistik: '.(string) $impact, 0.0);
                }
            }
        }
        $penyebabRinci = array_values($rinci);
        usort($penyebabRinci, static fn (array $a, array $b): int => $b['luas_ha'] <=> $a['luas_ha']);
        $penyebab = array_column($penyebabRinci, 'penyebab');

        $ksaQuery = KsaMonthly::where('year', $year)
            ->whereBetween('month', [$startMonth, $endMonth])
            ->whereIn('commodity', $commodities);
        $ksaHarvest = round((float) (clone $ksaQuery)->sum('harvest_area_ha'), 2);
        $ksaSimulasi = (clone $ksaQuery)
            ->where(static function ($query): void {
                $query->where('source', 'seeder_simulasi')->orWhere('release_status', 'simulasi');
            })
            ->exists();

        // KSA dipakai bila tersedia (padi/jagung); mode petugas memakai luas panen
        // laporan miliknya sendiri agar tidak menimpa dengan angka KSA kabupaten.
        $modePetugas = $ownerId !== null;
        $sumberNilai = ! $modePetugas && $ksaHarvest > 0 ? 'KSA' : 'laporan';
        $luasPanen = ! $modePetugas && $ksaHarvest > 0 ? $ksaHarvest : round($harvestArea, 2);

        // J-8: produktivitas tertimbang luas dari data mikro (padi sudah dalam GKG).
        $bobotProduktivitas = 0.0;
        $totalBobot = 0.0;
        foreach ($reports->where('report_type', 'harvest') as $report) {
            $detail = $report->getRelationValue('harvestDetail');
            if (! $detail instanceof ReportHarvestDetail) {
                continue;
            }
            $area = (float) $detail->harvest_area_ha;
            if ($area <= 0) {
                continue;
            }
            $tonHa = $detail->productivity_ku_ha_gkg !== null
                ? (float) $detail->productivity_ku_ha_gkg / 10.0
                : (float) ($detail->productivity_ton_ha ?? 0);
            $bobotProduktivitas += $tonHa * $area;
            $totalBobot += $area;
        }
        $produktivitas = $totalBobot > 0 ? round($bobotProduktivitas / $totalBobot, 2) : 0.0;
        $produksiEstimasi = round($luasPanen * $produktivitas, 2);
        $hargaRata = $this->producerPriceService->overallPrice($this->producerPriceService->calculate($reports));
        $jumlahKecamatan = $reports->pluck('district_id')->unique()->count();
        $pangsaKsa = $ksaHarvest > 0 && $harvestArea > 0
            ? min(100.0, round($harvestArea / $ksaHarvest * 100, 2))
            : 0.0;
        $kekuatanBukti = [
            'jumlah_laporan' => $reports->count(),
            'jumlah_kecamatan' => $jumlahKecamatan,
            'pangsa_luas_ksa_pct' => $pangsaKsa,
            'label' => 'lemah',
        ];
        foreach (['kuat', 'sedang'] as $level) {
            /** @var array{jumlah_laporan: int, jumlah_kecamatan: int, pangsa_luas_ksa_pct: float}|array{} $ambang */
            $ambang = config('bps.pdrb.evidence_thresholds.'.$level, []);
            if ($ambang !== [] && $kekuatanBukti['jumlah_laporan'] >= $ambang['jumlah_laporan']
                && $jumlahKecamatan >= $ambang['jumlah_kecamatan']
                && $pangsaKsa >= $ambang['pangsa_luas_ksa_pct']) {
                $kekuatanBukti['label'] = $level;
                break;
            }
        }

        return [
            'luas_panen_ha' => $luasPanen,
            'jumlah_laporan' => $reports->count(),
            'luas_terdampak_ha' => round($affectedArea, 2),
            'penyebab' => array_values(array_unique($penyebab)),
            'penyebab_rinci' => $penyebabRinci,
            'produktivitas_ton_ha' => $produktivitas,
            'produksi_estimasi_ton' => $produksiEstimasi,
            'harga_produsen_rata2' => $hargaRata,
            'kekuatan_bukti' => $kekuatanBukti,
            'sumber' => array_values(array_unique($sumber)),
            'sumber_nilai' => $sumberNilai,
            'ksa_simulasi' => $ksaSimulasi,
        ];
    }

    /** @return array{absolut: float, persen: float|null} */
    private function change(float $current, float $previous): array
    {
        return [
            'absolut' => round($current - $previous, 2),
            'persen' => $previous > 0 ? round(($current - $previous) / $previous * 100, 2) : null,
        ];
    }
}
