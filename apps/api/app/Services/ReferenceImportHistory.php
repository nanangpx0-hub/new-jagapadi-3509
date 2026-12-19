<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ReferenceImport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** J-5: jejak & deduplikasi impor data referensi. */
final class ReferenceImportHistory
{
    /** Hash SHA-256 berkas; menolak duplikat kecuali force. */
    public function start(UploadedFile $file, bool $force): string
    {
        $hash = (string) hash_file('sha256', $file->getRealPath() ?: '');
        if (! $force && ReferenceImport::where('file_sha256', $hash)->exists()) {
            throw new HttpException(409, 'Berkas dengan hash identik sudah pernah diimpor. Gunakan ?force=1.');
        }

        return $hash;
    }

    /**
     * @param  list<array<string, mixed>>  $rejected
     */
    public function finish(
        string $type,
        string $fileName,
        string $hash,
        int $rowsTotal,
        int $inserted,
        int $updated,
        array $rejected,
        ?User $user,
        ?int $rejectedTotal = null,
    ): ReferenceImport {
        $resolvedRejected = $rejectedTotal !== null
            ? max($rejectedTotal, count($rejected))
            : count($rejected);

        return ReferenceImport::create([
            'type' => $type,
            'file_name' => $fileName,
            'file_sha256' => $hash,
            'rows_total' => $rowsTotal,
            'inserted' => $inserted,
            'updated' => $updated,
            'rejected' => $resolvedRejected,
            'rejected_rows' => $rejected,
            'imported_by' => $user?->id,
        ]);
    }
}
