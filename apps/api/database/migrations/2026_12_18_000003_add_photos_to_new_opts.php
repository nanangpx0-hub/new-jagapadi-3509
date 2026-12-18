<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Foto berlisensi terbuka (Wikimedia Commons) untuk OPT yang ditambahkan
 * 2026-12-18. Hanya mengisi OPT yang fotonya masih kosong, agar foto yang
 * sudah diunggah admin di produksi tidak tertimpa.
 *
 * Kerdil Rumput/Hampa dan Penggerek Batang Padi Putih sengaja belum diberi
 * foto: belum ada foto berlisensi terbuka yang identifikasinya tepat.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string|null>> */
    private const PHOTOS = [
        'OPT-PADI-TGR' => [
            'photo_url' => '/opt/foto/opt-padi-tgr.webp',
            'photo_credit' => 'Nozaki Michio (JIRCAS Photo Archive)',
            'photo_license' => 'CC BY 2.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/2.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Rice_plants_affected_by_tungro_disease1.jpg',
        ],
        'OPT-PADI-WH' => [
            'photo_url' => '/opt/foto/opt-padi-wh.webp',
            'photo_credit' => 'Natasha Wright, Braman Termite & Pest Elimination, Bugwood.org',
            'photo_license' => 'CC BY 3.0 us',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/3.0/us/deed.en',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Green_leafhopper_(Nephotettix_virescens)_UGA5190052.jpg',
        ],
        'OPT-PADI-HPL' => [
            'photo_url' => '/opt/foto/opt-padi-hpl.webp',
            'photo_credit' => 'Peggy Greb, USDA Agricultural Research Service',
            'photo_license' => 'Domain publik',
            'photo_license_url' => null,
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:RiceSheathArk.jpg',
        ],
        'OPT-JAG-PBJ' => [
            'photo_url' => '/opt/foto/opt-jag-pbj.webp',
            'photo_credit' => 'Kembangraps',
            'photo_license' => 'CC BY-SA 3.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by-sa/3.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:O_furnacalis_2.JPG',
        ],
        'OPT-KED-KPL' => [
            'photo_url' => '/opt/foto/opt-ked-kpl.webp',
            'photo_credit' => 'Vengolis',
            'photo_license' => 'CC BY-SA 4.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by-sa/4.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Riptortus_linearis_01756.jpg',
        ],
        'OPT-KED-KRT' => [
            'photo_url' => '/opt/foto/opt-ked-krt.webp',
            'photo_credit' => 'Florida Division of Plant Industry Archive, Florida Department of Agriculture and Consumer Services, Bugwood.org',
            'photo_license' => 'CC BY 3.0 us',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/3.0/us/deed.en',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Soybean_rust_sporulation.jpg',
        ],
        'OPT-GUL-JJG' => [
            'photo_url' => '/opt/foto/opt-gul-jjg.webp',
            'photo_credit' => 'AnRo0002',
            'photo_license' => 'CC0 1.0',
            'photo_license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:20150629Echinochloa_crus-galli1.jpg',
        ],
        'OPT-GUL-ECP' => [
            'photo_url' => '/opt/foto/opt-gul-ecp.webp',
            'photo_credit' => 'Vinayaraj',
            'photo_license' => 'CC BY-SA 3.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by-sa/3.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Monochoria_vaginalis_01.JPG',
        ],
        'OPT-GUL-TKI' => [
            'photo_url' => '/opt/foto/opt-gul-tki.webp',
            'photo_credit' => 'Macleay Grass Man',
            'photo_license' => 'CC BY 2.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/2.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Cyperus_rotundus_flowerhead_DC1.jpg',
        ],
    ];

    public function up(): void
    {
        foreach (self::PHOTOS as $code => $photo) {
            DB::table('opts')
                ->where('code', $code)
                ->where(fn ($q) => $q->whereNull('photo_url')->orWhere('photo_url', ''))
                ->update($photo + ['updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (self::PHOTOS as $code => $photo) {
            DB::table('opts')
                ->where('code', $code)
                ->where('photo_url', $photo['photo_url'])
                ->update(array_fill_keys(array_keys($photo), null));
        }
    }
};
