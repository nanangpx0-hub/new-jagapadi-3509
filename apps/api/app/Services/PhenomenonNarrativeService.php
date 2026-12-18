<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Generator narasi komparatif deterministik (rule-based, tanpa LLM) — P2-2.
 * Menyebut arah & besaran perubahan terhadap periode sebelumnya dan tahun lalu,
 * mengaitkan anomali KSA (P1-3) dan luas terdeduplikasi (P1-4).
 */
final class PhenomenonNarrativeService
{
    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $previous
     * @param  array<string, mixed>|null  $yearAgo
     * @param  list<array<string, mixed>>  $anomalies
     */
    public function generate(
        array $row,
        string $periodLabel,
        ?array $previous,
        ?array $yearAgo,
        array $anomalies,
        bool $regency = false,
        string $previousLabel = '',
        string $yearAgoLabel = '',
    ): string {
        $subject = $regency
            ? 'Kabupaten Jember (3509)'
            : 'Kecamatan '.$row['district_name'].' ('.$row['district_code'].')';
        $text = $subject.': Tercatat '.$row['total_reports'].' fenomena pada '.$periodLabel.'. ';

        if ($previous !== null && $previousLabel !== '') {
            $text .= $this->compare('Jumlah laporan', (float) $row['total_reports'], (float) $previous['total_reports'], $previousLabel);
            $text .= $this->compareField('Luas panen', $row, $previous, 'harvest_area_ha', $previousLabel);
            $text .= $this->compareImpact('Luas terdampak', $row, $previous, $previousLabel);
        }
        if ($yearAgo !== null && $yearAgoLabel !== '') {
            $text .= $this->compare('Jumlah laporan', (float) $row['total_reports'], (float) $yearAgo['total_reports'], $yearAgoLabel.' (y-on-y)', true);
            $text .= $this->compareField('Luas panen', $row, $yearAgo, 'harvest_area_ha', $yearAgoLabel.' (y-on-y)', true);
            $text .= $this->compareImpact('Luas terdampak', $row, $yearAgo, $yearAgoLabel.' (y-on-y)', true);
        }

        if ($row['pest_count'] > 0) {
            $text .= 'Serangan OPT '.$row['pest_count'].' laporan, luas terdampak '
                .$this->angka((float) $row['affected_pest_ha'], 2).' Ha, '
                .$row['above_etl_count'].' titik di atas Ambang Ekonomi. ';
        } else {
            $text .= 'Tidak tercatat serangan OPT. ';
        }

        if ($row['weather_count'] > 0) {
            $text .= 'Cuaca/iklim '.$row['weather_count'].' laporan, terdampak '
                .$this->angka((float) $row['impacted_weather_ha'], 2).' Ha. ';
        } else {
            $text .= 'Tidak tercatat fenomena cuaca/iklim. ';
        }

        if (isset($row['raw_sum_ha'], $row['dedup_ha'])) {
            $text .= 'Luas setelah deduplikasi '.$this->angka((float) $row['dedup_ha'], 2)
                .' Ha dari total mentah '.$this->angka((float) $row['raw_sum_ha'], 2).' Ha. ';
        }

        if ($row['harvest_count'] > 0) {
            $produktivitas = $row['avg_productivity_ku_ha_gkg'] ?? null;
            if ($produktivitas !== null) {
                $produktivitasTeks = $this->angka((float) $produktivitas, 2).' ku/ha GKG';
            } elseif (($row['avg_productivity_ton_ha'] ?? null) !== null) {
                $produktivitasTeks = $this->angka((float) $row['avg_productivity_ton_ha'], 2).' ton/ha';
            } else {
                $produktivitasTeks = '—';
            }
            $text .= 'Panen '.$this->angka((float) $row['harvest_area_ha'], 2).' Ha dengan produktivitas '
                .$produktivitasTeks.' dan harga petani Rp'
                .($row['avg_farmer_price_rp'] !== null ? $this->angka((float) $row['avg_farmer_price_rp'], 0) : '—').'/kg. ';
        } else {
            $text .= 'Tidak tercatat laporan panen pada periode ini. ';
        }

        if ($anomalies !== []) {
            $tipe = array_values(array_unique(array_map(
                static fn (array $a): string => (string) ($a['type'] ?? ''),
                $anomalies
            )));
            $text .= 'Terdeteksi '.count($anomalies).' anomali KSA ('.implode(', ', $tipe)
                .') yang perlu ditindaklanjuti sebelum rekonsiliasi angka. ';
        }

        return rtrim($text);
    }

    /** @param array<string, mixed> $current @param array<string, mixed> $previous */
    private function compareField(string $indikator, array $current, array $previous, string $field, string $label, bool $yoy = false): string
    {
        $now = (float) ($current[$field] ?? 0);
        $before = (float) ($previous[$field] ?? 0);
        if ($now <= 0 && $before <= 0) {
            return '';
        }

        return $this->compare($indikator, $now, $before, $label, $yoy);
    }

    /** @param array<string, mixed> $current @param array<string, mixed> $previous */
    private function compareImpact(string $indikator, array $current, array $previous, string $label, bool $yoy = false): string
    {
        $now = (float) ($current['affected_pest_ha'] ?? 0) + (float) ($current['impacted_weather_ha'] ?? 0);
        $before = (float) ($previous['affected_pest_ha'] ?? 0) + (float) ($previous['impacted_weather_ha'] ?? 0);
        if ($now <= 0 && $before <= 0) {
            return '';
        }

        return $this->compare($indikator, $now, $before, $label, $yoy);
    }

    /** Kalimat perubahan arah & besaran. */
    private function compare(string $indikator, float $current, float $previous, string $label, bool $yearOnYear = false): string
    {
        if ($previous <= 0 && $current <= 0) {
            return '';
        }
        $selisih = $current - $previous;
        if (abs($selisih) < 0.005) {
            return $indikator.' tidak berubah dibanding '.$label.'. ';
        }
        $arah = $selisih > 0 ? 'naik' : 'turun';
        $persen = $previous > 0 ? abs($selisih) / $previous * 100 : null;
        $teks = $indikator.' '.$arah.' '.$this->angka(abs($selisih), 0);
        if ($persen !== null) {
            $teks .= ' ('.$this->angka($persen, 1).'%)';
        }
        $suffix = $yearOnYear
            ? (str_contains($label, 'y-on-y') ? '' : ' (y-on-y)')
            : (str_contains($label, 'q-to-q') ? '' : ' (q-to-q)');
        $teks .= ' dibanding '.$label.$suffix.'. ';

        return $teks;
    }

    private function angka(float $value, int $digits): string
    {
        return number_format($value, $digits, ',', '.');
    }
}
