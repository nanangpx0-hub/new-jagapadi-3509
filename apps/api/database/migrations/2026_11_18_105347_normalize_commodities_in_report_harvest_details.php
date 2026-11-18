<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const VALID_CODES = [
        'padi', 'jagung', 'kedelai', 'tembakau', 'tebu',
        'edamame', 'cabai', 'hortikultura', 'lainnya', 'non_komoditas',
    ];

    /**
     * Salin/normalisasi komoditas lama dari reports.commodity ke
     * report_harvest_details.commodity bila kosong atau tidak dikenal (P1-5).
     * Baris yang tidak bisa dipetakan dicatat ke log, tidak dihapus.
     */
    public function up(): void
    {
        /** @var list<array<string, mixed>> $unmapped */
        $unmapped = [];
        $normalized = 0;

        DB::table('report_harvest_details as h')
            ->join('reports as r', 'r.id', '=', 'h.report_id')
            ->select([
                'h.report_id as report_id',
                'h.commodity as harvest_commodity',
                'r.commodity as report_commodity',
            ])
            ->orderBy('h.report_id')
            ->chunkById(500, static function ($rows) use (&$unmapped, &$normalized): void {
                foreach ($rows as $row) {
                    $harvest = strtolower(trim((string) ($row->harvest_commodity ?? '')));
                    if (in_array($harvest, self::VALID_CODES, true)) {
                        continue;
                    }

                    $report = strtolower(trim((string) ($row->report_commodity ?? '')));
                    if (in_array($report, self::VALID_CODES, true)) {
                        DB::table('report_harvest_details')
                            ->where('report_id', $row->report_id)
                            ->update(['commodity' => $report]);
                        $normalized++;

                        continue;
                    }

                    $unmapped[] = [
                        'report_id' => $row->report_id,
                        'harvest_commodity' => $row->harvest_commodity,
                        'report_commodity' => $row->report_commodity,
                    ];
                }
            }, 'h.report_id', 'report_id');

        $message = 'Normalisasi komoditas panen: '.$normalized.' baris diperbaiki, '.count($unmapped).' baris tidak dapat dipetakan.';
        Log::warning('BPS P1-5: '.$message);
        if ($unmapped !== []) {
            file_put_contents(
                storage_path('logs/bps-commodity-normalisasi.log'),
                date('Y-m-d H:i:s').' '.$message.PHP_EOL
                .collect($unmapped)->map(static fn (array $row): string => json_encode($row, JSON_UNESCAPED_UNICODE))->implode(PHP_EOL).PHP_EOL,
                FILE_APPEND
            );
        }
    }

    /** Data lama tidak dapat dikembalikan secara otomatis (formal rollback saja). */
    public function down(): void
    {
        // Sengaja no-op: nilai asal tidak disimpan. Lihat log normalisasi.
    }
};
