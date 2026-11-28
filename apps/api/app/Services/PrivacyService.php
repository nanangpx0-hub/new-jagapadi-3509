<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Kerahasiaan data individu (UU 16/1997 & UU 27/2022 PDP) — P3-2.
 *
 * Untuk peran `viewer` dan kanal publik: koordinat dibulatkan, identitas
 * petugas/pemilik disembunyikan, dan sel agregat dengan n di bawah ambang
 * disajikan sebagai "<N" (seragam) atau null.
 */
final class PrivacyService
{
    /** Teks seragam untuk sel & narasi yang disupresi. */
    public const SUPPRESSED_NARRATIVE = 'Data disupresi (jumlah laporan di bawah ambang minimum kerahasiaan).';

    /** Kolom yang mengandung data pribadi / lokasi presisi. */
    private const PII_COLUMNS = [
        'user', 'verifiedByUser', 'verified_by_user', 'user_id', 'verified_by',
        'location_name', 'address_detail', 'notes', 'verification_notes',
        'submitted_ip', 'client_uuid', 'photos', 'followups', 'statusHistories', 'status_histories',
    ];

    /** @param array<string, mixed> $report */
    public function sanitizeReport(array $report): array
    {
        foreach (self::PII_COLUMNS as $column) {
            unset($report[$column]);
        }
        $decimals = (int) config('bps.privacy.coord_decimals');
        foreach (['latitude', 'longitude'] as $coordinate) {
            if (isset($report[$coordinate]) && is_numeric($report[$coordinate])) {
                $report[$coordinate] = round((float) $report[$coordinate], $decimals);
            }
        }

        return $report;
    }

    /**
     * Terapkan ambang agregasi minimum pada baris matriks.
     *
     * @param  list<array<string, mixed>>  $matrix
     * @return list<array<string, mixed>>
     */
    public function applyAggregationThreshold(array $matrix): array
    {
        $minimum = (int) config('bps.privacy.min_cell_count');
        /** @var list<array<string, mixed>> $result */
        $result = [];

        foreach ($matrix as $row) {
            $count = (int) ($row['total_reports'] ?? 0);
            // FIX-4: 0 laporan bukan data rahasia; yang disupresi hanya 0 < n < ambang.
            if ($count === 0 || $count >= $minimum) {
                $result[] = $row;

                continue;
            }

            $label = '<'.$minimum;
            foreach (['total_reports', 'verified_reports', 'pest_count', 'irrigation_count',
                'fertilizer_count', 'harvest_count', 'weather_count', 'equipment_count',
                'above_etl_count'] as $field) {
                $row[$field] = $label;
            }
            foreach (['affected_pest_ha', 'impacted_weather_ha', 'harvest_area_ha',
                'avg_productivity_ton_ha', 'avg_productivity_ku_ha_gkg', 'avg_farmer_price_rp'] as $field) {
                $row[$field] = null;
            }
            $row['narrative'] = self::SUPPRESSED_NARRATIVE;
            $row['suppressed'] = true;
            $result[] = $row;
        }

        return $result;
    }

    /**
     * Terapkan ambang agregasi minimum pada metrik komparasi (P3-2).
     *
     * @param  array{previous_label: string|null, year_ago_label: string, previous: array<string, mixed>|null, year_ago: array<string, mixed>}  $comparison
     * @return array<string, mixed>
     */
    public function applyComparisonPrivacy(array $comparison): array
    {
        $minimum = (int) config('bps.privacy.min_cell_count');

        foreach (['previous', 'year_ago'] as $key) {
            $count = (int) ($comparison[$key]['total_reports'] ?? 0);
            if ($count === 0 || $count >= $minimum) {
                continue;
            }

            $label = '<'.$minimum;
            $comparison[$key]['total_reports'] = $label;
            $comparison[$key]['verified_reports'] = $label;
            $comparison[$key]['reporting_districts'] = $label;
            $comparison[$key]['affected_pest_ha'] = null;
            $comparison[$key]['impacted_weather_ha'] = null;
            $comparison[$key]['dedup_ha'] = null;
            $comparison[$key]['suppressed'] = true;
        }

        return $comparison;
    }

    /**
     * Terapkan ambang agregasi minimum pada tren bulanan (P3-2).
     *
     * @param  list<array<string, mixed>>  $months
     * @return list<array<string, mixed>>
     */
    public function applyTrendPrivacy(array $months): array
    {
        $minimum = (int) config('bps.privacy.min_cell_count');
        $result = [];

        foreach ($months as $row) {
            $count = (int) ($row['total'] ?? 0);
            if ($count === 0 || $count >= $minimum) {
                $result[] = $row;

                continue;
            }

            $label = '<'.$minimum;
            $row['total'] = $label;
            foreach (['pest', 'irrigation', 'fertilizer', 'harvest', 'weather', 'equipment'] as $field) {
                $row[$field] = $label;
            }
            $row['affected_ha'] = null;
            $row['suppressed'] = true;
            $result[] = $row;
        }

        return $result;
    }

    /** Inventarisasi kolom data pribadi untuk dokumentasi. @return list<string> */
    public function piiColumns(): array
    {
        return self::PII_COLUMNS;
    }
}
