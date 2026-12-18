<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

/**
 * Sandi akun impor hanya dari environment atau prompt tersembunyi,
 * sehingga tidak tertulis di kode maupun riwayat perintah.
 */
trait AsksAccountPassword
{
    /** Sandi minimal 8 karakter, atau null (pesan galat sudah ditampilkan). */
    private function accountPassword(string $env, string $question): ?string
    {
        $password = (string) (getenv($env) ?: '');
        if ($password === '' && $this->input->isInteractive()) {
            $password = (string) $this->secret($question);
        }
        if (mb_strlen($password) < 8) {
            $this->error("{$question} minimal 8 karakter. Isi environment {$env} atau jalankan interaktif.");

            return null;
        }

        return $password;
    }
}
