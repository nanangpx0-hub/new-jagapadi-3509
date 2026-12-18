<?php

declare(strict_types=1);

namespace App\Services\Siskaperbapo;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Pengurai potongan HTML tabel harga konsumen SISKAPERBAPO (`harga/tabel.nodesign`).
 *
 * Struktur: judul "… Tanggal YYYY-MM-DD …", div.pasar "Pasar : A, B, C", lalu tabel
 * dengan baris kelompok (kolom NO berisi angka) dan baris item ber-`data-commodity-id`.
 * Harga "0"/"-" berarti tidak ada data dan dilewati.
 */
final class SiskaperbapoParser
{
    /**
     * @return array{tanggal: string|null, pasar: list<string>, items: list<array{id: int, nama: string, kelompok: string|null, satuan: string|null, harga: float, harga_kemarin: float|null}>}
     */
    public function parseConsumer(string $html): array
    {
        $result = ['tanggal' => null, 'pasar' => [], 'items' => []];
        if (trim($html) === '') {
            return $result;
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);

        $heading = $xpath->query('//h3')->item(0);
        if ($heading !== null && preg_match('/Tanggal\s+(\d{4}-\d{2}-\d{2})/', $heading->textContent, $m)) {
            $result['tanggal'] = $m[1];
        }

        $pasarNode = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' pasar ')]")->item(0);
        if ($pasarNode !== null) {
            $text = preg_replace('/^\s*Pasar\s*:\s*/u', '', self::clean($pasarNode->textContent));
            $result['pasar'] = array_values(array_filter(array_map(
                fn ($p) => self::clean($p),
                explode(',', (string) $text)
            ), fn ($p) => $p !== ''));
        }

        $group = null;
        foreach ($xpath->query('//table//tr') as $tr) {
            if (! $tr instanceof DOMElement) {
                continue;
            }
            $cells = [];
            foreach ($tr->childNodes as $child) {
                if ($child instanceof DOMElement && strtolower($child->nodeName) === 'td') {
                    $cells[] = $child;
                }
            }
            if (count($cells) < 5) {
                continue;
            }

            $span = $xpath->query('.//*[@data-commodity-id]', $cells[1])->item(0);
            if (! $span instanceof DOMElement) {
                // Baris kelompok, mis. "01 | BERAS".
                $label = self::clean($cells[1]->textContent);
                if ($label !== '' && self::clean($cells[0]->textContent) !== '') {
                    $group = $label;
                }

                continue;
            }

            $harga = self::price($cells[4]->textContent);
            if ($harga === null) {
                continue;
            }

            $result['items'][] = [
                'id' => (int) $span->getAttribute('data-commodity-id'),
                'nama' => self::clean($span->textContent),
                'kelompok' => $group,
                'satuan' => self::clean($cells[2]->textContent) ?: null,
                'harga' => $harga,
                'harga_kemarin' => self::price($cells[3]->textContent),
            ];
        }

        return $result;
    }

    /** "14.880" -> 14880.0; "0", "-", "" -> null. Desimal berformat koma ("12,5"). */
    public static function price(string $text): ?float
    {
        $t = trim(str_replace("\u{a0}", ' ', $text));
        if ($t === '' || $t === '-') {
            return null;
        }
        $t = str_replace(['Rp', ' ', '.'], '', $t);
        $t = str_replace(',', '.', $t);
        if (! is_numeric($t)) {
            return null;
        }
        $v = (float) $t;

        return $v > 0 ? $v : null;
    }

    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $text)));
    }
}
