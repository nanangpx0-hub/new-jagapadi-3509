<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Foto asli OPT berlisensi terbuka (Wikimedia Commons) + atribusi wajib.
 * Ilustrasi SVG lama dipindah ke illustration_url sebagai cadangan.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> */
    private const PHOTOS = [
        'OPT-PADI-WBC' => [
            'photo_url' => '/opt/foto/opt-padi-wbc.webp',
            'photo_credit' => 'portioid',
            'photo_license' => 'CC BY 4.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/4.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Nilaparvata_lugens_439634058.jpg',
        ],
        'OPT-PADI-HDB' => [
            'photo_url' => '/opt/foto/opt-padi-hdb.webp',
            'photo_credit' => 'Donald Groth, Louisiana State University AgCenter, Bugwood.org',
            'photo_license' => 'CC BY 3.0 us',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/3.0/us/deed.en',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Bacterial_blight_of_rice.jpeg',
        ],
        'OPT-PADI-KM' => [
            'photo_url' => '/opt/foto/opt-padi-km.webp',
            'photo_credit' => 'H. Zell',
            'photo_license' => 'CC BY-SA 3.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by-sa/3.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Pomacea_canaliculata_01.JPG',
        ],
        'OPT-PADI-PBP' => [
            'photo_url' => '/opt/foto/opt-padi-pbp.webp',
            'photo_credit' => 'Donald Hobern',
            'photo_license' => 'CC BY 2.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/2.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Scirpophaga_incertulas.jpg',
        ],
        'OPT-PADI-BLAS' => [
            'photo_url' => '/opt/foto/opt-padi-blas.webp',
            'photo_credit' => 'Miquel Pujol Palol',
            'photo_license' => 'CC BY-SA 3.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by-sa/3.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:LPCC-747-Arr%C3%B2s_amb_piriculariosi.jpg',
        ],
        'OPT-PADI-TIK' => [
            'photo_url' => '/opt/foto/opt-padi-tik.webp',
            'photo_credit' => 'IRRI Photos',
            'photo_license' => 'CC BY 2.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/2.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Field_rats_infesting_rice_plants_(11058917815).jpg',
        ],
        'OPT-PADI-WS' => [
            'photo_url' => '/opt/foto/opt-padi-ws.webp',
            'photo_credit' => 'Jeevan Jose, Kerala, India',
            'photo_license' => 'CC BY-SA 4.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by-sa/4.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Leptocorisa_oratorius-Kadavoor-2016-02-07-001.jpg',
        ],
        'OPT-JAG-PTJ' => [
            'photo_url' => '/opt/foto/opt-jag-ptj.webp',
            'photo_credit' => 'LiCheng Shih',
            'photo_license' => 'CC BY 2.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/2.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Helicoverpa_armigera_(33200309833).jpg',
        ],
        'OPT-JAG-BLB' => [
            'photo_url' => '/opt/foto/opt-jag-blb.webp',
            'photo_credit' => 'Kembangraps',
            'photo_license' => 'CC BY-SA 4.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by-sa/4.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Typical_symptom_of_maize_downy_mildew_(Peronosclerospora_maydis)_Pj_DSC_0774.jpg',
        ],
        'OPT-JAG-FAW' => [
            'photo_url' => '/opt/foto/opt-jag-faw.webp',
            'photo_credit' => 'Wee Hong',
            'photo_license' => 'CC BY-SA 4.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by-sa/4.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Spodoptera_frugiperda_in_stalk_of_Zea_mays.jpg',
        ],
        'OPT-KED-PPK' => [
            'photo_url' => '/opt/foto/opt-ked-ppk.webp',
            'photo_credit' => 'Ben Sale from UK',
            'photo_license' => 'CC BY 2.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/2.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:(1451a)_Etiella_zinckenella_(29001964763).jpg',
        ],
        'OPT-KED-LGK' => [
            'photo_url' => '/opt/foto/opt-ked-lgk.webp',
            'photo_credit' => 'M. de Lisle',
            'photo_license' => 'CC BY-SA 4.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by-sa/4.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Spodoptera_litura_larva.jpg',
        ],
        'OPT-UBI-TMK' => [
            'photo_url' => '/opt/foto/opt-ubi-tmk.webp',
            'photo_credit' => 'Gilles San Martin',
            'photo_license' => 'CC BY-SA 2.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by-sa/2.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Tetranychus_urticae_with_silk_threads.jpg',
        ],
        'OPT-UBI-BLNG' => [
            'photo_url' => '/opt/foto/opt-ubi-blng.webp',
            'photo_credit' => 'Graham Wise from Brisbane, Australia',
            'photo_license' => 'CC BY 2.0',
            'photo_license_url' => 'https://creativecommons.org/licenses/by/2.0',
            'photo_source_url' => 'https://commons.wikimedia.org/wiki/File:Cylas_formicarius_(14576849194).jpg',
        ],
    ];

    public function up(): void
    {
        Schema::table('opts', function (Blueprint $table): void {
            $table->string('illustration_url', 300)->nullable()->after('photo_url');
            $table->string('photo_credit', 200)->nullable()->after('illustration_url');
            $table->string('photo_license', 60)->nullable()->after('photo_credit');
            $table->string('photo_license_url', 300)->nullable()->after('photo_license');
            $table->string('photo_source_url', 300)->nullable()->after('photo_license_url');
        });

        // Ilustrasi SVG yang sudah ada menjadi cadangan.
        DB::table('opts')->where('photo_url', 'like', '%.svg')->update(['illustration_url' => DB::raw('photo_url')]);

        foreach (self::PHOTOS as $code => $photo) {
            DB::table('opts')->where('code', $code)->update($photo);
        }
    }

    public function down(): void
    {
        DB::table('opts')->whereNotNull('illustration_url')->update(['photo_url' => DB::raw('illustration_url')]);

        Schema::table('opts', function (Blueprint $table): void {
            $table->dropColumn(['illustration_url', 'photo_credit', 'photo_license', 'photo_license_url', 'photo_source_url']);
        });
    }
};
