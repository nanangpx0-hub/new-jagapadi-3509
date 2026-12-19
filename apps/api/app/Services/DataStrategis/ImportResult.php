<?php

declare(strict_types=1);

namespace App\Services\DataStrategis;

/**
 * Ringkasan hasil impor satu berkas data strategis BPS.
 */
final class ImportResult
{
    private int $rejectedCount = 0;

    /**
     * @param  list<array{baris: int|string, alasan: string}>  $rejected
     */
    public function __construct(
        public readonly string $type,
        public readonly string $fileName,
        public readonly string $sha256,
        public int $rowsTotal = 0,
        public int $inserted = 0,
        public int $updated = 0,
        public int $skipped = 0,
        public array $rejected = [],
        public bool $duplicateSkipped = false,
        public ?string $note = null,
    ) {
        $this->rejectedCount = count($rejected);
    }

    public function addRejected(int|string $row, string $reason): void
    {
        // Batasi detail rejected_rows agar JSONB tidak membengkak untuk file puluhan ribu baris.
        if (count($this->rejected) < 500) {
            $this->rejected[] = ['baris' => $row, 'alasan' => $reason];
        }
        $this->rejectedCount++;
    }

    public function rejectedTotal(): int
    {
        return max($this->rejectedCount, count($this->rejected));
    }

    /**
     * 3 alasan penolakan teratas untuk laporan ringkas.
     *
     * @return list<array{alasan: string, jumlah: int}>
     */
    public function topRejectionReasons(int $limit = 3): array
    {
        $counts = [];
        foreach ($this->rejected as $item) {
            $reason = $item['alasan'];
            $counts[$reason] = ($counts[$reason] ?? 0) + 1;
        }
        arsort($counts);
        $top = [];
        foreach (array_slice($counts, 0, $limit, true) as $reason => $cnt) {
            $top[] = ['alasan' => $reason, 'jumlah' => $cnt];
        }

        return $top;
    }
}
