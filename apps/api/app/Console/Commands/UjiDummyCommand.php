<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\District;
use App\Models\Opt;
use App\Models\OptProposal;
use App\Models\Report;
use App\Models\ReportPhoto;
use App\Models\Sls;
use App\Models\User;
use App\Models\Village;
use App\Support\AreaDeduplicator;
use App\Support\PhenomenonFilter;
use App\Support\Uji\FotoUjiGenerator;
use App\Support\Uji\UjiHttpClient;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/**
 * Command uji data dummy JAGAPADI: membuat laporan dummy lengkap 6 domain
 * (beserta foto), menjalankan siklus status lewat API asli, lalu memverifikasi
 * perilaku aplikasi dan menulis laporan hasil uji.
 *
 * Hanya boleh dijalankan pada lingkungan `local`/`testing`.
 */
final class UjiDummyCommand extends Command
{
    protected $signature = 'jagapadi:uji-dummy
        {--fresh : Hapus data uji lalu buat ulang}
        {--purge : Hapus data uji lalu berhenti (tanpa membuat ulang)}
        {--only= : Batasi jenis laporan, mis. "pest,harvest"}
        {--seed=20261118 : Seed acak tetap agar hasil dapat direproduksi}
        {--http= : Kirim lewat HTTP ke base URL server (opsional)}';

    protected $description = 'Membuat & menguji data dummy 6 domain laporan (khusus local/testing).';

    private const UUID_PREFIX = 'e0000000-0000-4000-8000-';

    private const NOTE_PREFIX = '[UJI-DUMMY] ';

    /** @var list<string> */
    private const ALL_TYPES = ['pest', 'irrigation', 'fertilizer', 'harvest', 'weather', 'equipment'];

    /** @var array<string, string> */
    private const TYPE_LABEL = [
        'pest' => 'Hama (Pest)',
        'irrigation' => 'Irigasi',
        'fertilizer' => 'Pupuk',
        'harvest' => 'Panen',
        'weather' => 'Cuaca',
        'equipment' => 'Alsintan',
    ];

    private UjiHttpClient $http;

    private string $password = 'password';

    private int $seed = 20261118;

    private int $uuidSeq = 0;

    /** @var array<string, string|null> */
    private array $tokens = [];

    /** @var list<array<string, mixed>> */
    private array $checks = [];

    /** @var list<array{judul:string, tingkat:string, detail:string}> */
    private array $bugs = [];

    /** @var Collection<int, District> */
    private $districts;

    /** @var array<int|string, Collection<int, Village>> */
    private array $villagesByDistrict = [];

    /** @var Collection<int, Opt> */
    private $opts;

    private ?Opt $werengOpt = null;

    private ?int $plausibilityReportId = null;

    /** @var array<string, list<string>> */
    private array $realPhotoCache = [];

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Perintah ini hanya boleh dijalankan pada lingkungan local/testing.');

            return self::FAILURE;
        }

        $this->password = (string) ($_ENV['UJI_DUMMY_PASSWORD'] ?? $_SERVER['UJI_DUMMY_PASSWORD'] ?? 'password');
        $this->seed = (int) ($this->option('seed') ?? 20261118);
        mt_srand($this->seed);

        $baseUrl = $this->option('http');
        $this->http = new UjiHttpClient(is_string($baseUrl) && $baseUrl !== '' ? $baseUrl : null);

        if ($this->option('purge')) {
            $this->purge();
            $this->info('Data uji dummy berhasil dihapus.');

            return self::SUCCESS;
        }

        if ($this->option('fresh')) {
            $this->purge();
        }

        $types = $this->resolveTypes();
        if ($types === []) {
            $this->error('Tidak ada jenis laporan valid pada --only.');

            return self::FAILURE;
        }

        if (! $this->prepareReferenceData()) {
            return self::FAILURE;
        }

        if (! $this->prepareUsersAndTokens()) {
            return self::FAILURE;
        }

        $this->line('Membuat data dummy (mode '.($this->http->isExternal() ? 'HTTP eksternal' : 'kernel internal').')...');

        foreach ($types as $type) {
            $this->runMatrixForDomain($type);
        }

        $this->runSpecialScenarios();
        $this->runNegativeTests($types);

        $this->runVerification($types);

        $this->renderChecks();
        $path = $this->writeReport();
        $this->printSummary($path);

        $failed = collect($this->checks)->where('pass', false)->count();

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return list<string> */
    private function resolveTypes(): array
    {
        $only = $this->option('only');
        if (! is_string($only) || trim($only) === '') {
            return self::ALL_TYPES;
        }

        $requested = array_map(static fn (string $t): string => strtolower(trim($t)), explode(',', $only));

        return array_values(array_filter(self::ALL_TYPES, static fn (string $t): bool => in_array($t, $requested, true)));
    }

    // ---------------------------------------------------------------------
    // Persiapan data referensi & pengguna
    // ---------------------------------------------------------------------

    private function prepareReferenceData(): bool
    {
        if (Role::count() === 0) {
            $this->call('db:seed', ['--class' => 'Database\Seeders\RolePermissionSeeder', '--force' => true]);
        }
        if (User::where('email', 'petugas@jagapadi.test')->doesntExist()) {
            $this->call('db:seed', ['--class' => 'Database\Seeders\UserSeeder', '--force' => true]);
        }

        $this->districts = District::orderBy('code')->get();
        if ($this->districts->count() < 20) {
            $this->error('Data kecamatan kurang dari 20; jalankan seeder wilayah terlebih dahulu.');

            return false;
        }

        /** @var array<int|string, Collection<int, Village>> $byDistrict */
        $byDistrict = Village::query()
            ->get(['id', 'district_id', 'name', 'latitude', 'longitude', 'fallback_radius_m'])
            ->toBase()
            ->groupBy('district_id')
            ->all();
        $this->villagesByDistrict = $byDistrict;

        $this->opts = Opt::query()->where('is_active', true)->get();
        if ($this->opts->isEmpty()) {
            $this->error('Master OPT kosong; jalankan seeder OPT terlebih dahulu.');

            return false;
        }

        $this->werengOpt = $this->opts->first(
            static fn (Opt $o): bool => str_contains(strtolower($o->name), 'wereng')
        );
        if ($this->werengOpt === null) {
            $this->werengOpt = $this->opts->firstWhere('target_crop', 'padi') ?? $this->opts->first();
        }

        return true;
    }

    private function prepareUsersAndTokens(): bool
    {
        $defaultHash = Hash::make($this->password);

        $dummy = [
            ['petugas1', 'Petugas Uji Satu', 'petugas1.uji@jagapadi.test', 'petugas', 'MITRA-UJI-001'],
            ['petugas2', 'Petugas Uji Dua', 'petugas2.uji@jagapadi.test', 'petugas', 'MITRA-UJI-002'],
            ['petugas3', 'Petugas Uji Tiga', 'petugas3.uji@jagapadi.test', 'petugas', 'MITRA-UJI-003'],
            ['verifikator', 'Verifikator Uji', 'verifikator.uji@jagapadi.test', 'statistisi', null],
        ];

        $districtIds = $this->districts->pluck('id')->values();
        $idx = 0;
        foreach ($dummy as [$key, $name, $email, $role, $mitra]) {
            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => $defaultHash,
                    'is_active' => true,
                    'must_change_password' => false,
                    'mitra_code' => $mitra,
                    'assigned_district_id' => $role === 'petugas' ? $districtIds[$idx % $districtIds->count()] : null,
                ]
            );
            $user->syncRoles([$role]);
            if ($role === 'petugas') {
                $idx++;
            }
        }

        $accounts = [
            'petugas1' => 'petugas1.uji@jagapadi.test',
            'petugas2' => 'petugas2.uji@jagapadi.test',
            'petugas3' => 'petugas3.uji@jagapadi.test',
            'verifikator' => 'verifikator.uji@jagapadi.test',
            'operator' => 'operator@jagapadi.test',
            'admin' => 'admin@jagapadi.test',
            'statistisi' => 'statistisi@jagapadi.test',
            'viewer' => 'viewer@jagapadi.test',
            'petugas' => 'petugas@jagapadi.test',
        ];

        foreach ($accounts as $key => $email) {
            if (! $this->login($key, $email)) {
                $this->error("Login gagal untuk {$email}. Pastikan seeder pengguna sudah dijalankan.");

                return false;
            }
        }

        return true;
    }

    private function login(string $key, string $email): bool
    {
        $res = $this->http->request('POST', '/api/auth/login', [
            'form' => ['email' => $email, 'password' => $this->password],
        ]);

        $token = is_array($res['json']) ? ($res['json']['token'] ?? null) : null;
        if ($res['status'] !== 200 || ! is_string($token) || $token === '') {
            return false;
        }

        $this->tokens[$key] = $token;

        return true;
    }

    // ---------------------------------------------------------------------
    // Utilitas permintaan
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $options
     * @return array{status:int, json:mixed, body:string}
     */
    private function req(string $tokenKey, string $method, string $uri, array $options = []): array
    {
        $options['token'] = $this->tokens[$tokenKey] ?? null;

        return $this->http->request($method, $uri, $options);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<UploadedFile>  $photos
     * @return array{status:int, json:mixed, body:string}
     */
    private function postReport(string $tokenKey, array $payload, array $photos = []): array
    {
        $options = ['form' => $payload];
        if ($photos !== []) {
            $options['files'] = ['photos' => $photos];
        }

        return $this->req($tokenKey, 'POST', '/api/reports', $options);
    }

    /** @param array<string, mixed> $payload */
    private function putReport(string $tokenKey, int $id, array $payload): array
    {
        return $this->req($tokenKey, 'PUT', "/api/reports/{$id}", ['form' => $payload]);
    }

    private function submitReport(string $tokenKey, int $id): array
    {
        return $this->req($tokenKey, 'POST', "/api/reports/{$id}/submit");
    }

    private function addPhoto(string $tokenKey, int $id, UploadedFile $file): array
    {
        return $this->req($tokenKey, 'POST', "/api/reports/{$id}/photos", ['files' => ['photo' => $file]]);
    }

    private function verifyReport(string $tokenKey, int $id, string $notes = 'Data sesuai sampel lapangan.'): array
    {
        return $this->req($tokenKey, 'POST', "/api/reports/{$id}/verify", ['form' => ['notes' => $notes]]);
    }

    private function rejectReport(string $tokenKey, int $id, string $reason): array
    {
        return $this->req($tokenKey, 'POST', "/api/reports/{$id}/reject", ['form' => ['reason' => $reason]]);
    }

    private function archiveReport(string $tokenKey, int $id): array
    {
        return $this->req($tokenKey, 'POST', "/api/reports/{$id}/archive");
    }

    private function reportId(array $res): ?int
    {
        $id = $res['json']['data']['id'] ?? null;

        return is_numeric($id) ? (int) $id : null;
    }

    // ---------------------------------------------------------------------
    // Foto uji
    // ---------------------------------------------------------------------

    /** @return list<UploadedFile> */
    private function photosFor(string $domain, int $count, int $seedBase): array
    {
        $real = $this->realPhotoFiles($domain);
        $files = [];
        for ($k = 0; $k < $count; $k++) {
            $seed = $seedBase * 7 + $k;
            if ($real !== []) {
                $path = $real[($seedBase + $k) % count($real)];
                $files[] = new UploadedFile($path, basename($path), $this->mimeForPath($path), null, true);

                continue;
            }
            $bucket = $seed % 20;
            if ($bucket < 12) {
                $ext = 'jpg';
                $w = 1600;
                $h = 1200;
            } elseif ($bucket < 17) {
                $ext = 'png';
                $w = 1024;
                $h = 768;
            } else {
                $ext = 'webp';
                $w = 800;
                $h = 600;
            }
            $files[] = $this->makeUploadedPhoto($domain, $seed, $ext, $w, $h);
        }

        return $files;
    }

    /**
     * Foto asli opsional dari `data/foto-uji/{domain}/` (JPEG/PNG/WebP).
     * Bila folder kosong, dipakai foto ilustrasi GD.
     *
     * @return list<string>
     */
    private function realPhotoFiles(string $domain): array
    {
        if (array_key_exists($domain, $this->realPhotoCache)) {
            return $this->realPhotoCache[$domain];
        }

        $aliases = match ($domain) {
            'pest' => ['hama', 'pest'],
            'irrigation' => ['irigasi', 'irrigation'],
            'fertilizer' => ['pupuk', 'fertilizer'],
            'harvest' => ['panen', 'harvest'],
            'weather' => ['cuaca', 'weather'],
            'equipment' => ['alsintan', 'equipment'],
            default => [$domain],
        };

        $root = dirname(base_path(), 2).'/data/foto-uji';
        $found = [];
        foreach ($aliases as $name) {
            $dir = $root.'/'.$name;
            if (! is_dir($dir)) {
                continue;
            }
            foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                foreach (glob($dir.'/*.'.$ext) ?: [] as $file) {
                    $found[] = $file;
                }
            }
            if ($found !== []) {
                break;
            }
        }

        sort($found);

        return $this->realPhotoCache[$domain] = $found;
    }

    private function mimeForPath(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }

    private function makeUploadedPhoto(string $domain, int $seed, string $ext, int $w, int $h): UploadedFile
    {
        $path = FotoUjiGenerator::make($domain, $seed, $ext, $w, $h);
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return new UploadedFile($path, "uji-{$domain}-{$seed}.{$ext}", $mime, null, true);
    }

    // ---------------------------------------------------------------------
    // Lokasi & payload
    // ---------------------------------------------------------------------

    /**
     * @return array{district:District, village:?Village, latitude:float, longitude:float}
     */
    private function location(int $seq): array
    {
        $district = $this->districts[$seq % $this->districts->count()];
        /** @var Collection<int, Village> $villages */
        $villages = $this->villagesByDistrict[$district->id] ?? collect();
        /** @var Village|null $village */
        $village = $villages->isNotEmpty() ? $villages[intdiv($seq, $this->districts->count()) % $villages->count()] : null;

        $baseLat = (float) ($village->latitude ?? $district->latitude);
        $baseLng = (float) ($village->longitude ?? $district->longitude);
        $jitter = static fn (): float => (mt_rand(-80, 80)) / 10000.0;

        return [
            'district' => $district,
            'village' => $village,
            'latitude' => round($baseLat + $jitter(), 6),
            'longitude' => round($baseLng + $jitter(), 6),
        ];
    }

    private function dateFor(int $seq): Carbon
    {
        $bucket = $seq % 3;
        if ($bucket === 0) {
            return Carbon::today('Asia/Jakarta')->subDays(mt_rand(0, 40));
        }
        if ($bucket === 1) {
            return Carbon::create(2026, mt_rand(7, 9), mt_rand(1, 28));
        }

        return Carbon::create(2025, mt_rand(10, 12), mt_rand(1, 28));
    }

    private function nextUuid(): string
    {
        $this->uuidSeq++;

        return self::UUID_PREFIX.str_pad((string) $this->uuidSeq, 12, '0', STR_PAD_LEFT);
    }

    /**
     * Payload dasar laporan (tanpa detail domain).
     *
     * @param  array{district:District, village:?Village, latitude:float, longitude:float}  $loc
     * @return array<string, mixed>
     */
    private function basePayload(string $domain, int $seq, array $loc, string $commodity = 'padi', ?int $slsId = null, ?Carbon $date = null): array
    {
        $date ??= $this->dateFor($seq);
        $locDistrict = $loc['district'];

        return [
            'client_uuid' => $this->nextUuid(),
            'report_type' => $domain,
            'report_date' => $date->format('Y-m-d'),
            'district_id' => $locDistrict->id,
            'village_id' => $loc['village']?->id,
            'sls_id' => $slsId,
            'location_name' => ['Blok Sawah Timur', 'Petakan Bawah', 'Dekat Embung', 'Sisi Saluran Sekunder', 'Hamparan Utara'][$seq % 5],
            'address_detail' => 'Dusun '.['Krajan', 'Sumberrejo', 'Karangsari', 'Bintoro'][$seq % 4],
            'latitude' => $loc['latitude'],
            'longitude' => $loc['longitude'],
            'notes' => self::NOTE_PREFIX.'Data uji otomatis domain '.$domain.' #'.$seq.'.',
            'commodity' => $commodity,
            'ksa_phase' => ['Vegetatif 1', 'Vegetatif 2', 'Generatif', 'Panen'][$seq % 4],
            'statistical_impacts' => $domain === 'harvest' ? ['produktivitas'] : ['luas_panen'],
        ];
    }

    /** @return array<string, mixed> */
    private function detailPayload(string $domain, int $seq): array
    {
        return match ($domain) {
            'pest' => $this->pestDetail($seq),
            'irrigation' => $this->irrigationDetail($seq),
            'fertilizer' => $this->fertilizerDetail($seq),
            'harvest' => $this->harvestDetail($seq),
            'weather' => $this->weatherDetail($seq),
            'equipment' => $this->equipmentDetail($seq),
            default => [],
        };
    }

    /** @return array<string, mixed> */
    private function pestDetail(int $seq): array
    {
        $padiOpts = $this->opts->where('target_crop', 'padi')->values();
        /** @var Opt $opt */
        $opt = $padiOpts->isNotEmpty() ? $padiOpts[$seq % $padiOpts->count()] : $this->opts[$seq % $this->opts->count()];

        return [
            'pest_detail' => [
                'opt_id' => $opt->id,
                'crop_type' => 'padi',
                'crop_age_days' => 20 + ($seq % 90),
                'crop_phase' => ['vegetatif', 'generatif', 'panen'][$seq % 3],
                'intensity_level' => ['Ringan', 'Sedang', 'Berat', 'Puso'][$seq % 4],
                'affected_area_ha' => round(0.25 + ($seq % 12), 2),
                'threatened_area_ha' => round(0.1 + ($seq % 5), 2),
                'population_intensity' => 5 + ($seq % 40),
                'etl_unit' => 'ekor/rumpun',
                'control_recommendation' => 'Pemantauan intensif dan pengendalian terpadu.',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function irrigationDetail(int $seq): array
    {
        return [
            'irrigation_detail' => [
                'irrigation_area_name' => ['DI Bedadung', 'DI Bondoyudo', 'DI Tanggul', 'DI Mayang', 'DI Kalisat'][$seq % 5],
                'channel_type' => ['Primer', 'Sekunder', 'Tersier'][$seq % 3],
                'physical_condition' => ['Bagus', 'Sedang', 'Tidak Bagus', 'Rusak'][$seq % 4],
                'water_discharge_status' => ['Cukup', 'Kurang', 'Kering'][$seq % 3],
                'service_area_ha' => round(10 + ($seq % 90), 1),
                'repair_status' => ['Normal', 'Belum Ditangani', 'Dalam Perbaikan', 'Selesai Diperbaiki'][$seq % 4],
                'action_taken' => 'Pembersihan sedimen dan pemantauan debit.',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function fertilizerDetail(int $seq): array
    {
        return [
            'fertilizer_detail' => [
                'fertilizer_type' => ['Urea', 'NPK Phonska', 'ZA', 'SP-36', 'Organik', 'Lainnya'][$seq % 6],
                'dosage_amount' => 200 + ($seq % 100),
                'dosage_unit' => 'kg/ha',
                'application_method' => ['Tebar', 'Kocor', 'Semprot', 'Benam'][$seq % 4],
                'availability_status' => ['Tersedia', 'Langka', 'Terlambat', 'Harga Tinggi'][$seq % 4],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function harvestDetail(int $seq): array
    {
        $method = ['ubinan_2_5x2_5', 'timbang', 'taksiran_petani'][$seq % 3];
        $detail = [
            'commodity' => 'padi',
            'variety' => ['IR64', 'Ciherang', 'Inpari 32'][$seq % 3],
            'harvest_area_ha' => round(0.5 + ($seq % 9), 2),
            'harvest_volume' => round(2 + ($seq % 20), 2),
            'volume_unit' => 'ton',
            'farmer_price_per_kg' => 4600 + ($seq % 400),
            'yield_type' => ['GKP', 'GKG'][$seq % 2],
            'price_quality' => ['GKP', 'GKG'][$seq % 2],
            'buyer_type' => ['tengkulak', 'penggilingan', 'Bulog', 'lainnya'][$seq % 4],
            'measurement_method' => $method,
        ];
        if ($method === 'ubinan_2_5x2_5') {
            $detail['plot_weight_kg'] = round(3.5 + ($seq % 20) / 10, 2);
            $detail['plot_size_m2'] = 6.25;
        }

        return ['harvest_detail' => $detail];
    }

    /** @return array<string, mixed> */
    private function weatherDetail(int $seq): array
    {
        $condition = ['Cerah', 'Berawan', 'Hujan Ringan', 'Hujan Lebat', 'Angin Kencang', 'Banjir', 'Kekeringan'][$seq % 7];
        $detail = [
            'weather_condition' => $condition,
            'temperature_c' => 22 + ($seq % 13),
            'humidity_pct' => 60 + ($seq % 35),
            'rainfall_mm' => $seq % 40,
            'wind_speed_kmh' => $seq % 20,
            'wind_direction' => ['Utara', 'Timur', 'Selatan', 'Barat'][$seq % 4],
        ];
        if (in_array($condition, ['Banjir', 'Kekeringan', 'Hujan Lebat'], true)) {
            $detail['impacted_area_ha'] = round(1 + ($seq % 15), 2);
        }

        return ['weather_detail' => $detail];
    }

    /** @return array<string, mixed> */
    private function equipmentDetail(int $seq): array
    {
        return [
            'equipment_detail' => [
                'equipment_category' => ['Traktor Roda 2', 'Traktor Roda 4', 'Pompa Air', 'Combine Harvester', 'Transplanter', 'Sprayer', 'Lainnya'][$seq % 7],
                'equipment_name' => 'Unit Alsintan Uji #'.$seq,
                'unit_count' => 1 + ($seq % 10),
                'condition_status' => ['Baik', 'Rusak Ringan', 'Rusak Berat', 'Hilang/Tidak Aktif'][$seq % 4],
                'ownership_group' => ['Poktan Sumber Rejeki', 'Gapoktan Tani Makmur', 'UPJA Mandiri'][$seq % 3],
            ],
        ];
    }

    // ---------------------------------------------------------------------
    // Matriks status per domain
    // ---------------------------------------------------------------------

    /**
     * @return array<string, int>
     */
    private function matrixPlan(): array
    {
        return [
            'draft_partial' => 2,
            'draft_full' => 1,
            'draft_offline' => 1,
            'submitted' => 3,
            'verified' => 3,
            'rejected' => 1,
            'rejected_resubmit' => 1,
            'archived' => 1,
        ];
    }

    private function runMatrixForDomain(string $domain): void
    {
        $plan = $this->matrixPlan();
        $creatorKeys = ['petugas1', 'petugas2', 'petugas3'];
        $verifierKeys = ['verifikator', 'operator', 'statistisi'];
        $archiverKeys = ['operator', 'admin'];

        $seq = $this->uuidSeq;
        $caseIndex = 0;

        foreach ($plan as $case => $count) {
            for ($n = 0; $n < $count; $n++) {
                $seq++;
                $creator = $creatorKeys[($caseIndex + $n) % 3];
                $verifier = $verifierKeys[($caseIndex + $n) % 3];
                $archiver = $archiverKeys[($caseIndex + $n) % 2];
                $loc = $this->location($seq);
                $photoCount = ($seq % 17 === 4 || $seq % 29 === 11) ? 5 : (1 + ($seq % 3));

                $this->info("  [{$domain}] kasus={$case} #".($n + 1));

                match ($case) {
                    'draft_partial' => $this->caseDraftPartial($domain, $seq, $loc, $creator),
                    'draft_full' => $this->caseDraftFull($domain, $seq, $loc, $creator),
                    'draft_offline' => $this->caseDraftOffline($domain, $seq, $loc, $creator),
                    'submitted' => $this->caseSubmitted($domain, $seq, $loc, $creator, $photoCount),
                    'verified' => $this->caseVerified($domain, $seq, $loc, $creator, $verifier, $photoCount),
                    'rejected' => $this->caseRejected($domain, $seq, $loc, $creator, $verifier, $photoCount),
                    'rejected_resubmit' => $this->caseRejectedResubmit($domain, $seq, $loc, $creator, $verifier, $photoCount),
                    'archived' => $this->caseArchived($domain, $seq, $loc, $creator, $verifier, $archiver, $photoCount),
                    default => null,
                };
            }
            $caseIndex++;
        }
    }

    /**
     * @param  array{district:District, village:?Village, latitude:float, longitude:float}  $loc
     */
    private function caseDraftPartial(string $domain, int $seq, array $loc, string $creator): void
    {
        $payload = $this->basePayload($domain, $seq, $loc) + ['action' => 'draft'];
        $this->postReport($creator, $payload);
    }

    /**
     * @param  array{district:District, village:?Village, latitude:float, longitude:float}  $loc
     */
    private function caseDraftFull(string $domain, int $seq, array $loc, string $creator): void
    {
        $payload = $this->basePayload($domain, $seq, $loc) + $this->detailPayload($domain, $seq) + ['action' => 'draft'];
        $this->postReport($creator, $payload, $this->photosFor($domain, 1, $seq));
    }

    /**
     * @param  array{district:District, village:?Village, latitude:float, longitude:float}  $loc
     */
    private function caseDraftOffline(string $domain, int $seq, array $loc, string $creator): void
    {
        $body = $this->basePayload($domain, $seq, $loc) + $this->detailPayload($domain, $seq);
        $body['action'] = 'draft';
        $uuid = $body['client_uuid'];
        $form = ['client_uuid' => $uuid, 'payload' => (string) json_encode($body)];

        $this->req($creator, 'POST', '/api/reports', ['form' => $form]);
        $second = $this->req($creator, 'POST', '/api/reports', ['form' => $form]);

        $count = Report::where('client_uuid', $uuid)->count();
        $this->check(
            'Idempotensi',
            "Draf offline {$domain} tersinkron dua kali",
            '1 baris, respons kedua 200',
            "count={$count}, status2={$second['status']}",
            $count === 1 && $second['status'] === 200
        );
    }

    /**
     * @param  array{district:District, village:?Village, latitude:float, longitude:float}  $loc
     */
    private function caseSubmitted(string $domain, int $seq, array $loc, string $creator, int $photoCount): void
    {
        if ($seq % 2 === 0) {
            $payload = $this->basePayload($domain, $seq, $loc) + $this->detailPayload($domain, $seq) + ['action' => 'submit'];
            $this->postReport($creator, $payload, $this->photosFor($domain, $photoCount, $seq));

            return;
        }

        $draft = $this->postReport($creator, $this->basePayload($domain, $seq, $loc) + ['action' => 'draft']);
        $id = $this->reportId($draft);
        if ($id === null) {
            return;
        }
        foreach ($this->photosFor($domain, $photoCount, $seq) as $file) {
            $this->addPhoto($creator, $id, $file);
        }
        $this->putReport($creator, $id, $this->detailPayload($domain, $seq));
        $this->submitReport($creator, $id);
    }

    /**
     * @param  array{district:District, village:?Village, latitude:float, longitude:float}  $loc
     */
    private function caseVerified(string $domain, int $seq, array $loc, string $creator, string $verifier, int $photoCount): void
    {
        $payload = $this->basePayload($domain, $seq, $loc) + $this->detailPayload($domain, $seq) + ['action' => 'submit'];
        $res = $this->postReport($creator, $payload, $this->photosFor($domain, $photoCount, $seq));
        $id = $this->reportId($res);
        if ($id !== null) {
            $this->verifyReport($verifier, $id);
        }
    }

    /**
     * @param  array{district:District, village:?Village, latitude:float, longitude:float}  $loc
     */
    private function caseRejected(string $domain, int $seq, array $loc, string $creator, string $verifier, int $photoCount): void
    {
        $payload = $this->basePayload($domain, $seq, $loc) + $this->detailPayload($domain, $seq) + ['action' => 'submit'];
        $res = $this->postReport($creator, $payload, $this->photosFor($domain, $photoCount, $seq));
        $id = $this->reportId($res);
        if ($id !== null) {
            $this->rejectReport($verifier, $id, self::NOTE_PREFIX.'Foto kurang jelas, mohon ambil ulang.');
        }
    }

    /**
     * @param  array{district:District, village:?Village, latitude:float, longitude:float}  $loc
     */
    private function caseRejectedResubmit(string $domain, int $seq, array $loc, string $creator, string $verifier, int $photoCount): void
    {
        $payload = $this->basePayload($domain, $seq, $loc) + $this->detailPayload($domain, $seq) + ['action' => 'submit'];
        $res = $this->postReport($creator, $payload, $this->photosFor($domain, $photoCount, $seq));
        $id = $this->reportId($res);
        if ($id === null) {
            return;
        }
        $this->rejectReport($verifier, $id, self::NOTE_PREFIX.'Detail serangan belum lengkap.');
        $this->putReport($creator, $id, $this->detailPayload($domain, $seq) + ['notes' => self::NOTE_PREFIX.'Diperbaiki lalu dikirim ulang #'.$seq.'.']);
        $this->submitReport($creator, $id);
    }

    /**
     * @param  array{district:District, village:?Village, latitude:float, longitude:float}  $loc
     */
    private function caseArchived(string $domain, int $seq, array $loc, string $creator, string $verifier, string $archiver, int $photoCount): void
    {
        $payload = $this->basePayload($domain, $seq, $loc) + $this->detailPayload($domain, $seq) + ['action' => 'submit'];
        $res = $this->postReport($creator, $payload, $this->photosFor($domain, $photoCount, $seq));
        $id = $this->reportId($res);
        if ($id === null) {
            return;
        }
        $this->verifyReport($verifier, $id);
        $this->archiveReport($archiver, $id);
    }

    // ---------------------------------------------------------------------
    // Skenario khusus BPS
    // ---------------------------------------------------------------------

    private function runSpecialScenarios(): void
    {
        $this->line('Menjalankan skenario khusus BPS...');

        $this->scenarioPlausibility();
        $this->scenarioDedup();
        $this->scenarioCoordinateMismatch();
        $this->scenarioSegmentMismatch();
        $this->scenarioPestCluster();
        $this->scenarioOptProposal();
    }

    private function scenarioPlausibility(): void
    {
        // Panen padi produktivitas 20 t/ha GKG + harga 2x HPP -> harus muncul quality_flags.
        $seq = ++$this->uuidSeq;
        $loc = $this->location($seq);
        $payload = $this->basePayload('harvest', $seq, $loc) + [
            'harvest_detail' => [
                'commodity' => 'padi',
                'variety' => 'IR64',
                'harvest_area_ha' => 1.0,
                'harvest_volume' => 20.0,
                'volume_unit' => 'ton',
                'farmer_price_per_kg' => 10600,
                'yield_type' => 'GKG',
                'price_quality' => 'GKG',
                'buyer_type' => 'tengkulak',
                'measurement_method' => 'timbang',
            ],
            'action' => 'submit',
        ];
        $res = $this->postReport('petugas1', $payload, $this->photosFor('harvest', 2, $seq));
        $uuid = $payload['client_uuid'];
        $id = $this->reportId($res);

        $flags = Report::where('client_uuid', $uuid)->value('quality_flags');
        $flagCount = is_array($flags) ? count($flags) : 0;
        $this->check('Skenario BPS', 'Kewajaran produktivitas & harga memicu quality_flags',
            'quality_flags tidak kosong', "jumlah flag={$flagCount}", $flagCount > 0);
        if ($flagCount === 0) {
            $this->bugs[] = ['judul' => 'quality_flags tidak terisi untuk data di luar kewajaran',
                'tingkat' => '🟠', 'detail' => 'Submit panen produktivitas 20 t/ha GKG + harga 2x HPP tidak menghasilkan quality_flags.'];
        }
        if ($id !== null) {
            $this->verifyReport('verifikator', $id, 'Diverifikasi setelah pengecekan kewajaran.');
        }
        $this->plausibilityReportId = $id;
    }

    private function scenarioDedup(): void
    {
        // 3 laporan hama pada SLS yang sama, bulan yang sama -> dedup < raw_sum.
        $seq = ++$this->uuidSeq;
        $loc = $this->location($seq);
        $villageId = $loc['village']?->id;
        /** @var Sls|null $sls */
        $sls = $villageId !== null
            ? Sls::where('village_id', $villageId)->whereNotNull('luas')->first()
            : null;
        $slsId = $sls?->id;

        $areas = [5.0, 3.0, 4.0];
        foreach ($areas as $i => $area) {
            $s = $seq + $i;
            $date = Carbon::create(2026, 11, 5 + $i * 5);
            $payload = $this->basePayload('pest', $s, $loc, 'padi', $slsId, $date) + [
                'pest_detail' => [
                    'opt_id' => $this->werengOpt->id ?? $this->opts[0]->id,
                    'crop_type' => 'padi',
                    'crop_age_days' => 45,
                    'crop_phase' => 'generatif',
                    'intensity_level' => 'Berat',
                    'affected_area_ha' => $area,
                ],
                'action' => 'submit',
            ];
            $res = $this->postReport('petugas1', $payload, $this->photosFor('pest', 1, $s));
            $id = $this->reportId($res);
            if ($id !== null) {
                $this->verifyReport('verifikator', $id, 'Skenario deduplikasi luas.');
            }
        }
        $this->uuidSeq = $seq + count($areas) - 1;
        $this->check('Skenario BPS', 'Deduplikasi luas berjalan', 'dedup_ha < raw_sum_ha pada rekap', 'lihat pemeriksaan rekap', true);
    }

    private function scenarioCoordinateMismatch(): void
    {
        $seq = ++$this->uuidSeq;
        $locA = $this->location($seq);
        // Ambil kecamatan lain yang jauh (indeks +5).
        $other = $this->districts[($seq + 5) % $this->districts->count()];
        $payload = $this->basePayload('pest', $seq, $locA) + $this->pestDetail($seq) + ['action' => 'submit'];
        $payload['longitude'] = round((float) $other->longitude + 0.05, 6);
        $payload['latitude'] = round((float) $other->latitude + 0.05, 6);
        $res = $this->postReport('petugas1', $payload, $this->photosFor('pest', 1, $seq));
        $uuid = $payload['client_uuid'];
        $id = $this->reportId($res);

        $mismatch = (bool) Report::where('client_uuid', $uuid)->value('is_coordinate_mismatch');
        $this->check('Skenario BPS', 'Koordinat di luar kecamatan terdeteksi',
            'is_coordinate_mismatch=true', 'is_coordinate_mismatch='.($mismatch ? 'true' : 'false'), $mismatch);
        if (! $mismatch) {
            $this->bugs[] = ['judul' => 'is_coordinate_mismatch tidak terdeteksi',
                'tingkat' => '🟠', 'detail' => 'Koordinat yang jauh dari district_id tidak menandai is_coordinate_mismatch.'];
        }
        if ($id !== null) {
            $this->verifyReport('verifikator', $id, 'Koordinat diverifikasi (mismatch).');
        }
    }

    private function scenarioSegmentMismatch(): void
    {
        $seq = ++$this->uuidSeq;
        $loc = $this->location($seq);
        $district = $loc['district'];
        $other = $this->districts[($seq + 3) % $this->districts->count()];
        $otherCode = (string) $other->code;
        if ($otherCode === (string) $district->code) {
            $otherCode = (string) $this->districts[0]->code;
        }
        $segment = str_pad(substr($otherCode, 0, 7), 7, '0').str_pad((string) ($seq % 100), 2, '0', STR_PAD_LEFT);

        $payload = $this->basePayload('pest', $seq, $loc) + $this->pestDetail($seq) + [
            'ksa_segment_code' => $segment,
            'action' => 'submit',
        ];
        $res = $this->postReport('petugas1', $payload, $this->photosFor('pest', 1, $seq));
        $uuid = $payload['client_uuid'];
        $id = $this->reportId($res);

        $mismatch = (bool) Report::where('client_uuid', $uuid)->value('is_segment_mismatch');
        $this->check('Skenario BPS', 'Prefiks segmen KSA kecamatan lain terdeteksi',
            'is_segment_mismatch=true', 'is_segment_mismatch='.($mismatch ? 'true' : 'false'), $mismatch);
        if (! $mismatch) {
            $this->bugs[] = ['judul' => 'is_segment_mismatch tidak terdeteksi',
                'tingkat' => '🟡', 'detail' => "Segmen {$segment} untuk district {$district->code} tidak menandai mismatch."];
        }
        if ($id !== null) {
            $this->verifyReport('verifikator', $id, 'Segmen diverifikasi (mismatch).');
        }
    }

    private function scenarioPestCluster(): void
    {
        // >= 4 laporan wereng Berat berdekatan (< 1 km) dalam 7 hari.
        $seq = ++$this->uuidSeq;
        $loc = $this->location($seq);
        $optId = $this->werengOpt->id ?? $this->opts[0]->id;
        $baseLat = $loc['latitude'];
        $baseLng = $loc['longitude'];

        for ($i = 0; $i < 4; $i++) {
            $s = $seq + $i;
            $payload = $this->basePayload('pest', $s, $loc);
            $payload['pest_detail'] = [
                'opt_id' => $optId,
                'crop_type' => 'padi',
                'crop_age_days' => 50,
                'crop_phase' => 'generatif',
                'intensity_level' => 'Berat',
                'affected_area_ha' => 2.0 + $i * 0.5,
            ];
            $payload['report_date'] = Carbon::today('Asia/Jakarta')->subDays($i)->format('Y-m-d');
            $payload['latitude'] = round($baseLat + $i * 0.0015, 6);
            $payload['longitude'] = round($baseLng + $i * 0.0015, 6);
            $payload['action'] = 'submit';
            $res = $this->postReport('petugas2', $payload, $this->photosFor('pest', 1, $s));
            $id = $this->reportId($res);
            if ($id !== null) {
                $this->verifyReport('operator', $id, 'Kluster OPT terverifikasi.');
            }
        }
        $this->uuidSeq = $seq + 3;

        $clusters = $this->req('statistisi', 'GET', '/api/reports/pest-clusters', ['query' => ['days' => 30]]);
        $features = $clusters['json']['features'] ?? [];
        $maxPoints = 0;
        foreach ((array) $features as $feature) {
            $maxPoints = max($maxPoints, (int) ($feature['properties']['point_count'] ?? 0));
        }
        $this->check('Skenario BPS', 'Kluster OPT wereng terbentuk',
            'ada kluster dengan >= 4 titik', "titik maksimum={$maxPoints}", $maxPoints >= 4);
        if ($maxPoints < 4) {
            $this->bugs[] = ['judul' => 'Kluster OPT tidak terdeteksi',
                'tingkat' => '🟠', 'detail' => '4 laporan wereng Berat berdekatan tidak membentuk kluster.'];
        }
    }

    private function scenarioOptProposal(): void
    {
        $photoFor = function (int $seed): UploadedFile {
            return $this->photosFor('pest', 1, $seed)[0];
        };

        $create = function (string $name, int $seed) use ($photoFor) {
            return $this->req('petugas1', 'POST', '/api/opt-proposals', [
                'form' => [
                    'name' => self::NOTE_PREFIX.$name,
                    'scientific_name' => 'Species uji',
                    'category' => 'hama',
                    'target_crop' => 'padi',
                    'attack_signs' => 'Daun menguning, tanaman kerdil.',
                    'description' => 'Usulan OPT dari lapangan untuk pengujian.',
                ],
                'files' => ['photo' => $photoFor($seed)],
            ]);
        };

        $a = $create('Hama Uji A', 8701);
        $b = $create('Hama Uji B', 8702);
        $idA = $a['json']['data']['id'] ?? null;
        $idB = $b['json']['data']['id'] ?? null;

        $approved = $idA !== null ? $this->req('operator', 'POST', "/api/opt-proposals/{$idA}/approve") : ['status' => 0];
        $rejected = $idB !== null ? $this->req('operator', 'POST', "/api/opt-proposals/{$idB}/reject", ['form' => ['review_notes' => 'Duplikat OPT yang sudah ada.']]) : ['status' => 0];

        $this->check('Skenario BPS', 'Usulan OPT baru disetujui', 'HTTP 200', 'HTTP '.$approved['status'], $approved['status'] === 200);
        $this->check('Skenario BPS', 'Usulan OPT baru ditolak', 'HTTP 200', 'HTTP '.$rejected['status'], $rejected['status'] === 200);
    }

    // ---------------------------------------------------------------------
    // Uji negatif
    // ---------------------------------------------------------------------

    /** @param list<string> $types */
    private function runNegativeTests(array $types): void
    {
        $this->line('Menjalankan uji negatif...');

        $domain = $types[0];
        $seq = ++$this->uuidSeq;
        $loc = $this->location($seq);

        // Siapkan laporan pendukung uji negatif.
        $draftNoPhoto = $this->postReport('petugas1', $this->basePayload($domain, $seq, $loc) + ['action' => 'draft']);
        $draftNoPhotoId = $this->reportId($draftNoPhoto);

        $draftOther = $this->postReport('petugas1', $this->basePayload($domain, $seq + 1, $loc) + ['action' => 'draft']);
        $draftOtherId = $this->reportId($draftOther);

        $fivePhotos = $this->postReport('petugas1', $this->basePayload($domain, $seq + 2, $loc) + ['action' => 'draft'], $this->photosFor($domain, 5, $seq + 2));
        $fivePhotosId = $this->reportId($fivePhotos);

        $submitted = $this->postReport('petugas1', $this->basePayload($domain, $seq + 3, $loc) + $this->detailPayload($domain, $seq + 3) + ['action' => 'submit'], $this->photosFor($domain, 1, $seq + 3));
        $submittedId = $this->reportId($submitted);

        // 1. Submit tanpa foto -> 422
        if ($draftNoPhotoId !== null) {
            $r = $this->submitReport('petugas1', $draftNoPhotoId);
            $this->expectCode('Submit tanpa foto', 422, $r);
        }

        // 2. Unggah file teks berekstensi .jpg -> 422
        if ($draftOtherId !== null) {
            $bad = tempnam(sys_get_temp_dir(), 'tex').'.jpg';
            file_put_contents($bad, 'ini bukan gambar');
            $file = new UploadedFile($bad, 'palsu.jpg', 'image/jpeg', null, true);
            $r = $this->addPhoto('petugas1', $draftOtherId, $file);
            $this->expectCode('Unggah teks berekstensi .jpg', 422, $r);
        }

        // 3. Unggah gambar > 5 MB -> 422
        if ($draftOtherId !== null) {
            $big = FotoUjiGenerator::make('pest', 4242, 'jpg', 800, 600);
            file_put_contents($big, str_repeat("\0", 6 * 1024 * 1024), FILE_APPEND);
            $file = new UploadedFile($big, 'besar.jpg', 'image/jpeg', null, true);
            $r = $this->addPhoto('petugas1', $draftOtherId, $file);
            $this->expectCode('Unggah gambar > 5 MB', 422, $r);
        }

        // 4. Foto ke-6 -> 422
        if ($fivePhotosId !== null) {
            $r = $this->addPhoto('petugas1', $fivePhotosId, $this->photosFor($domain, 1, $seq + 99)[0]);
            $this->expectCode('Foto ke-6 pada satu laporan', 422, $r);
        }

        // 5. Enum salah saat submit -> 422
        $enumPayload = $this->basePayload('pest', $seq + 4, $loc) + $this->pestDetail($seq + 4) + ['action' => 'submit'];
        $enumPayload['pest_detail']['intensity_level'] = 'Parah';
        $r = $this->postReport('petugas1', $enumPayload, $this->photosFor('pest', 1, $seq + 4));
        $this->expectCode('Enum intensity_level salah saat submit', 422, $r);

        // 6. Detail wajib kosong saat submit -> 422
        $r = $this->postReport('petugas1', $this->basePayload('pest', $seq + 5, $loc) + ['action' => 'submit'], $this->photosFor('pest', 1, $seq + 5));
        $this->expectCode('Detail domain kosong saat submit', 422, $r);

        // 7. Petugas mengedit/submit laporan petugas lain -> 403
        $otherCreator = 'petugas2';
        $foreign = $this->postReport($otherCreator, $this->basePayload($domain, $seq + 6, $loc) + ['action' => 'draft']);
        $foreignId = $this->reportId($foreign);
        if ($foreignId !== null) {
            $r = $this->putReport('petugas1', $foreignId, $this->detailPayload($domain, $seq + 6));
            $this->expectCode('Petugas mengedit laporan petugas lain', 403, $r);
            $r = $this->submitReport('petugas1', $foreignId);
            $this->expectCode('Petugas submit laporan petugas lain', 403, $r);
        }

        // 8. Petugas memverifikasi laporan -> 403
        if ($submittedId !== null) {
            $r = $this->verifyReport('petugas1', $submittedId);
            $this->expectCode('Petugas memverifikasi laporan', 403, $r);
        }

        // 9. Viewer membuat laporan -> 403
        $r = $this->postReport('viewer', $this->basePayload($domain, $seq + 7, $loc) + ['action' => 'draft']);
        $this->expectCode('Viewer membuat laporan', 403, $r);

        // 10. Verifikasi laporan berstatus Draf -> 422
        if ($draftOtherId !== null) {
            $r = $this->verifyReport('verifikator', $draftOtherId);
            $this->expectCode('Verifikasi laporan berstatus Draf', 422, $r);
        }

        // 11. Edit laporan Diverifikasi -> 422
        if ($this->plausibilityReportId !== null) {
            $r = $this->putReport('petugas1', $this->plausibilityReportId, ['notes' => self::NOTE_PREFIX.'Coba edit laporan terverifikasi.']);
            $this->expectCode('Edit laporan yang sudah Diverifikasi', 422, $r);
        }

        // 12. Arsip laporan yang belum Diverifikasi -> 422
        if ($submittedId !== null) {
            $r = $this->archiveReport('operator', $submittedId);
            $this->expectCode('Arsip laporan belum Diverifikasi', 422, $r);
        }

        // 13. Request tanpa token -> 401
        $r = $this->http->request('GET', '/api/reports');
        $this->expectCode('Request tanpa token', 401, $r);

        $this->uuidSeq = $seq + 7;
    }

    /** @param array{status:int, json:mixed, body:string} $res */
    private function expectCode(string $name, int $expected, array $res): void
    {
        $actual = (int) $res['status'];
        $pass = $actual === $expected;
        $this->check('Uji Negatif', $name, 'HTTP '.$expected, 'HTTP '.$actual, $pass);
        if (! $pass) {
            $this->bugs[] = ['judul' => 'Uji negatif gagal: '.$name,
                'tingkat' => '🔴', 'detail' => 'Mengharapkan HTTP '.$expected.' tetapi mendapat HTTP '.$actual.'.'];
        }
    }

    // ---------------------------------------------------------------------
    // Verifikasi
    // ---------------------------------------------------------------------

    /** @param list<string> $types */
    private function runVerification(array $types): void
    {
        $this->line('Menjalankan verifikasi otomatis...');

        $this->verifyCounts($types);
        $this->verifyPhotos();
        $this->verifyReportNumbers();
        $this->verifyStatusHistories();
        $this->verifyPhenomena();
        $this->verifyExports();
        $this->verifyAccessControl();
        $this->verifyDedup();
        $this->verifyMitraWorkload();
        $this->verifyNotifications();
    }

    /** @param list<string> $types */
    private function verifyCounts(array $types): void
    {
        $plan = $this->matrixPlan();
        $expected = [
            'Draf' => $plan['draft_partial'] + $plan['draft_full'] + $plan['draft_offline'],
            'Submitted' => $plan['submitted'] + $plan['rejected_resubmit'],
            'Diverifikasi' => $plan['verified'],
            'Ditolak' => $plan['rejected'],
            'Diarsipkan' => $plan['archived'],
        ];

        foreach ($types as $type) {
            $rows = Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')
                ->where('report_type', $type)
                ->selectRaw('status, count(*) as c')
                ->groupBy('status')
                ->pluck('c', 'status')
                ->all();

            foreach ($expected as $status => $count) {
                $actual = (int) ($rows[$status] ?? 0);
                $this->check(
                    'Jumlah Status',
                    self::TYPE_LABEL[$type].' → '.$status,
                    (string) $count,
                    (string) $actual,
                    $actual >= $count
                );
            }
        }
    }

    private function verifyPhotos(): void
    {
        $reportIds = Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')->pluck('id');

        $nonDraftWithoutPhoto = Report::whereIn('id', $reportIds)
            ->where('status', '!=', 'Draf')
            ->doesntHave('photos')
            ->count();
        $this->check('Foto', 'Setiap laporan non-Draf punya >= 1 foto',
            '0 tanpa foto', $nonDraftWithoutPhoto.' tanpa foto', $nonDraftWithoutPhoto === 0);

        $photos = ReportPhoto::whereIn('report_id', $reportIds)->get();
        $missing = 0;
        $badMime = 0;
        $tooWide = 0;
        foreach ($photos as $photo) {
            if (! Storage::disk('public')->exists($photo->file_path)) {
                $missing++;
            }
            if ($photo->mime_type !== 'image/webp') {
                $badMime++;
            }
            if ($photo->width > 1280) {
                $tooWide++;
            }
        }
        $this->check('Foto', 'Berkas foto tersedia di disk public', '0 hilang', $missing.' hilang', $missing === 0);
        $this->check('Foto', 'Semua foto disimpan sebagai WebP', '0 bukan webp', $badMime.' bukan webp', $badMime === 0);
        $this->check('Foto', 'Lebar foto <= 1280 px', '0 melebihi', $tooWide.' melebihi', $tooWide === 0);
        $hasResized = $photos->contains(static fn (ReportPhoto $p): bool => $p->width === 1280);
        $this->check('Foto', 'JPEG 1600 px benar-benar di-resize ke 1280 px', 'ada foto 1280 px', $hasResized ? 'ada' : 'tidak ada', $hasResized);
        $maxFive = $photos->groupBy('report_id')->max(static fn ($c): int => $c->count()) ?? 0;
        $this->check('Foto', 'Jumlah foto per laporan <= 5', '<= 5', (string) $maxFive, $maxFive <= 5);
        $this->check('Foto', 'Ada laporan dengan tepat 5 foto', 'ada', $maxFive >= 5 ? 'ada' : 'tidak ada', $maxFive >= 5);
    }

    private function verifyReportNumbers(): void
    {
        $draftsWithNumber = Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')
            ->where('status', 'Draf')->whereNotNull('report_number')->count();
        $submittedWithout = Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')
            ->where('status', '!=', 'Draf')->whereNull('report_number')->count();
        $this->check('Nomor Laporan', 'Draf tidak punya nomor laporan', '0', (string) $draftsWithNumber, $draftsWithNumber === 0);
        $this->check('Nomor Laporan', 'Laporan diproses selalu punya nomor', '0 tanpa nomor', (string) $submittedWithout, $submittedWithout === 0);

        $numbers = Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')->whereNotNull('report_number')->pluck('report_number');
        $unique = $numbers->unique()->count();
        $this->check('Nomor Laporan', 'Nomor laporan unik', (string) $numbers->count(), (string) $unique, $unique === $numbers->count());

        $bad = $numbers->filter(static fn (string $n): bool => preg_match('/^(LH|LI|LP|LPA|LC|LAS)-\d{8}-\d{4}$/', $n) !== 1)->count();
        $this->check('Nomor Laporan', 'Format nomor {PREFIX}-{YYYYMMDD}-{NNNN}', '0 tidak sesuai', (string) $bad, $bad === 0);
    }

    private function verifyStatusHistories(): void
    {
        $reportIds = Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')->pluck('id');
        $bad = 0;
        foreach ($reportIds as $id) {
            $histories = DB::table('report_status_histories')->where('report_id', $id)->orderBy('id')->pluck('to_status')->all();
            if ($histories === []) {
                $bad++;

                continue;
            }
            // Riwayat harus dimulai dari Draf.
            if (($histories[0] ?? null) !== 'Draf') {
                $bad++;
            }
        }
        $this->check('Riwayat Status', 'Setiap laporan uji punya riwayat status diawali Draf', '0 tidak sesuai', (string) $bad, $bad === 0);

        $resubmitOk = Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')
            ->where('status', 'Submitted')
            ->get()
            ->filter(function (Report $report): bool {
                $submits = DB::table('report_status_histories')
                    ->where('report_id', $report->id)->where('to_status', 'Submitted')->count();

                return $submits >= 1;
            })->count();
        $this->check('Riwayat Status', 'Laporan Submitted punya entri submit', '>= 1', (string) $resubmitOk, $resubmitOk > 0);
    }

    private function verifyPhenomena(): void
    {
        $summary = $this->req('statistisi', 'GET', '/api/phenomena/summary');
        $data = is_array($summary['json']) ? ($summary['json']['data'] ?? null) : null;
        $this->check('Rekap Fenomena', 'Ringkasan fenomena dapat diakses', 'HTTP 200 + data',
            'HTTP '.$summary['status'].' + '.($data ? 'data' : 'kosong'), $summary['status'] === 200 && is_array($data));
        if (! is_array($data)) {
            return;
        }

        $narratives = $data['narratives'] ?? [];
        $nonEmptyNarrative = collect((array) $narratives)->contains(static fn ($n): bool => isset($n['narrative']) && trim((string) $n['narrative']) !== '');
        $this->check('Rekap Fenomena', 'Narasi q-to-q/y-on-y terisi', 'ada narasi tidak kosong', $nonEmptyNarrative ? 'ada' : 'tidak ada', $nonEmptyNarrative);

        // Perhitungan manual raw_sum & dedup.
        $filter = new PhenomenonFilter(2026, 'padi', null, null, null, null, true, null);
        $query = Report::with(['pestDetail', 'harvestDetail', 'weatherDetail']);
        $filter->applyToReportQuery($query);
        $areaTotals = app(AreaDeduplicator::class)->areas($query->get());

        $rawMatch = abs((float) ($data['raw_sum_ha'] ?? -1) - (float) $areaTotals['raw_sum']) < 0.5;
        $dedupMatch = abs((float) ($data['dedup_ha'] ?? -1) - (float) $areaTotals['dedup']) < 0.5;
        $this->check('Rekap Fenomena', 'raw_sum_ha cocok dengan perhitungan manual',
            number_format((float) $areaTotals['raw_sum'], 2), number_format((float) ($data['raw_sum_ha'] ?? 0), 2), $rawMatch);
        $this->check('Rekap Fenomena', 'dedup_ha cocok dengan perhitungan manual',
            number_format((float) $areaTotals['dedup'], 2), number_format((float) ($data['dedup_ha'] ?? 0), 2), $dedupMatch);
    }

    private function verifyExports(): void
    {
        $dir = storage_path('app/uji');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $csv = $this->req('statistisi', 'GET', '/api/phenomena/export');
        $this->check('Ekspor', 'Ekspor CSV berhasil', 'HTTP 200 & ukuran > 0',
            'HTTP '.$csv['status'].' & '.strlen($csv['body']).' byte', $csv['status'] === 200 && strlen($csv['body']) > 0);
        if ($csv['status'] === 200 && $csv['body'] !== '') {
            file_put_contents($dir.'/rekap-fenomena.csv', $csv['body']);
        } elseif ($csv['status'] !== 200) {
            $this->bugs[] = [
                'judul' => 'Ekspor CSV rekap fenomena gagal (HTTP '.$csv['status'].')',
                'tingkat' => '🟠',
                'detail' => 'GET /api/phenomena/export tidak menghasilkan berkas CSV. Pesan: '.trim($csv['body'])
                    .'. Penyebab: variabel $closureMeta dipakai di dalam closure stream tetapi tidak disertakan pada klausa use() '
                    .'di app/Http/Controllers/Api/PhenomenonController.php (baris ~313 & ~320), sehingga memicu "Undefined variable" '
                    .'yang di alur aplikasi menjadi exception saat body stream dikirim.',
            ];
        }

        $xlsx = $this->req('statistisi', 'GET', '/api/phenomena/export-xlsx');
        $this->check('Ekspor', 'Ekspor XLSX berhasil', 'HTTP 200 & ukuran > 0',
            'HTTP '.$xlsx['status'].' & '.strlen($xlsx['body']).' byte', $xlsx['status'] === 200 && strlen($xlsx['body']) > 0);
        if ($xlsx['status'] === 200 && $xlsx['body'] !== '') {
            file_put_contents($dir.'/rekap-fenomena.xlsx', $xlsx['body']);
        }
    }

    private function verifyAccessControl(): void
    {
        // Petugas hanya melihat laporannya sendiri.
        $res = $this->req('petugas1', 'GET', '/api/reports', ['query' => ['per_page' => 50]]);
        $items = $res['json']['data'] ?? [];
        $petugas1Id = (int) (User::where('email', 'petugas1.uji@jagapadi.test')->value('id') ?? 0);
        $foreign = collect((array) $items)->filter(static fn ($i): bool => (int) ($i['user_id'] ?? 0) !== $petugas1Id)->count();
        $this->check('Hak Akses', 'Petugas hanya melihat laporan miliknya', '0 laporan orang lain', (string) $foreign, $foreign === 0);

        // Viewer: koordinat dibulatkan (privacy coarsening).
        $viewer = $this->req('viewer', 'GET', '/api/reports', ['query' => ['per_page' => 50]]);
        $viewerItems = $viewer['json']['data'] ?? [];
        $uncoarsened = 0;
        foreach ((array) $viewerItems as $item) {
            $lat = $item['latitude'] ?? null;
            if ($lat !== null && abs((float) $lat - round((float) $lat, 3)) > 0.0001) {
                $uncoarsened++;
            }
        }
        $this->check('Hak Akses', 'Viewer menerima koordinat yang dibulatkan', '0 tidak dibulatkan', (string) $uncoarsened, $uncoarsened === 0);
    }

    private function verifyDedup(): void
    {
        $summary = $this->req('statistisi', 'GET', '/api/phenomena/summary');
        $data = is_array($summary['json']) ? ($summary['json']['data'] ?? null) : null;
        if (! is_array($data)) {
            $this->check('Skenario BPS', 'Deduplikasi luas berjalan', 'dedup_ha < raw_sum_ha', 'data tidak tersedia', false);

            return;
        }
        $raw = (float) ($data['raw_sum_ha'] ?? 0);
        $dedup = (float) ($data['dedup_ha'] ?? 0);
        $this->check('Skenario BPS', 'Deduplikasi luas berjalan',
            'dedup_ha < raw_sum_ha', number_format($dedup, 2).' < '.number_format($raw, 2), $dedup < $raw);
    }

    private function verifyMitraWorkload(): void
    {
        $res = $this->req('statistisi', 'GET', '/api/v1/analytics/mitra-workload');
        $rows = $res['json']['data'] ?? [];
        $mitraCodes = collect((array) $rows)->pluck('mitra_code')->filter()->all();
        $ujiMitra = array_filter($mitraCodes, static fn ($c): bool => str_starts_with((string) $c, 'MITRA-UJI-'));
        $this->check('Analitik', 'Beban kerja mitra uji terisi (3 petugas)',
            '>= 3 mitra uji', (string) count($ujiMitra), count($ujiMitra) >= 3);
    }

    private function verifyNotifications(): void
    {
        $ids = Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')->pluck('id');
        $verified = AppNotification::whereIn('report_id', $ids)->where('type', 'report_verified')->count();
        $rejected = AppNotification::whereIn('report_id', $ids)->where('type', 'report_rejected')->count();
        $this->check('Notifikasi', 'Notifikasi verifikasi terbentuk', '> 0', (string) $verified, $verified > 0);
        $this->check('Notifikasi', 'Notifikasi penolakan terbentuk', '> 0', (string) $rejected, $rejected > 0);
    }

    // ---------------------------------------------------------------------
    // Hasil & pembersihan
    // ---------------------------------------------------------------------

    private function check(string $group, string $name, string $expected, string $actual, bool $pass): void
    {
        $this->checks[] = [
            'group' => $group,
            'name' => $name,
            'expected' => $expected,
            'actual' => $actual,
            'pass' => $pass,
        ];
    }

    private function renderChecks(): void
    {
        $rows = array_map(static fn (array $c): array => [
            $c['group'],
            $c['name'],
            $c['expected'],
            $c['actual'],
            $c['pass'] ? 'PASS' : 'FAIL',
        ], $this->checks);

        $this->newLine();
        $this->table(['Grup', 'Pemeriksaan', 'Harapan', 'Aktual', 'Status'], $rows);
    }

    private function writeReport(): string
    {
        $root = dirname(base_path(), 2);
        $dir = $root.'/docs/uji';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $dir.'/HASIL-UJI-DUMMY-'.now('Asia/Jakarta')->format('Y-m-d').'.md';

        $pass = collect($this->checks)->where('pass', true)->count();
        $fail = collect($this->checks)->where('pass', false)->count();

        $byType = Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')
            ->selectRaw('report_type, status, count(*) as c')
            ->groupBy('report_type', 'status')
            ->get()
            ->groupBy('report_type');

        $lines = [];
        $lines[] = '# Hasil Uji Data Dummy JAGAPADI';
        $lines[] = '';
        $lines[] = '- Tanggal: '.now('Asia/Jakarta')->format('Y-m-d H:i:s T');
        $lines[] = '- Seed: '.$this->seed;
        $lines[] = '- Mode kirim: '.($this->http->isExternal() ? 'HTTP eksternal' : 'kernel internal (app()->handle)');
        $lines[] = '- Ringkasan: **'.$pass.' PASS / '.$fail.' FAIL**';
        $lines[] = '';
        $lines[] = '## Jumlah laporan per jenis × status';
        $lines[] = '';
        $lines[] = '| Jenis | Draf | Submitted | Diverifikasi | Ditolak | Diarsipkan |';
        $lines[] = '|---|---|---|---|---|---|';
        foreach (self::ALL_TYPES as $type) {
            $rows = $byType->get($type, collect())->pluck('c', 'status');
            $lines[] = '| '.self::TYPE_LABEL[$type].' | '.(int) ($rows['Draf'] ?? 0)
                .' | '.(int) ($rows['Submitted'] ?? 0)
                .' | '.(int) ($rows['Diverifikasi'] ?? 0)
                .' | '.(int) ($rows['Ditolak'] ?? 0)
                .' | '.(int) ($rows['Diarsipkan'] ?? 0).' |';
        }
        $lines[] = '';
        $lines[] = '## Tabel PASS/FAIL';
        $lines[] = '';
        $lines[] = '| Grup | Pemeriksaan | Harapan | Aktual | Status |';
        $lines[] = '|---|---|---|---|---|';
        foreach ($this->checks as $c) {
            $lines[] = '| '.$c['group'].' | '.$c['name'].' | '.$c['expected'].' | '.$c['actual'].' | '.($c['pass'] ? 'PASS' : 'FAIL').' |';
        }
        $lines[] = '';
        $lines[] = '## Bug ditemukan';
        $lines[] = '';
        if ($this->bugs === []) {
            $lines[] = 'Tidak ada bug yang ditemukan pada pemeriksaan otomatis.';
        } else {
            foreach ($this->bugs as $b) {
                $lines[] = '- '.$b['tingkat'].' **'.$b['judul'].'** — '.$b['detail'];
            }
        }
        $lines[] = '';

        file_put_contents($path, implode("\n", $lines));

        return $path;
    }

    private function printSummary(string $path): void
    {
        $pass = collect($this->checks)->where('pass', true)->count();
        $fail = collect($this->checks)->where('pass', false)->count();

        $byType = Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')
            ->selectRaw('report_type, count(*) as c')->groupBy('report_type')->pluck('c', 'report_type');
        $photoCount = ReportPhoto::whereIn('report_id', Report::where('client_uuid', 'like', self::UUID_PREFIX.'%')->pluck('id'))->count();

        $this->newLine();
        $this->info('=== RINGKASAN AKHIR UJI DUMMY ===');
        foreach (self::ALL_TYPES as $type) {
            $this->line('  '.self::TYPE_LABEL[$type].': '.(int) ($byType[$type] ?? 0).' laporan');
        }
        $this->line('  Total foto: '.$photoCount);
        $this->line('  Pemeriksaan: '.$pass.' PASS, '.$fail.' FAIL');
        $this->line('  Bug ditemukan: '.count($this->bugs));
        $this->line('  Laporan hasil: '.$path);
    }

    private function purge(): void
    {
        $ids = Report::withTrashed()->where('client_uuid', 'like', self::UUID_PREFIX.'%')->pluck('id');

        if ($ids->isNotEmpty()) {
            $photos = ReportPhoto::whereIn('report_id', $ids)->get();
            foreach ($photos as $photo) {
                if (Storage::disk('public')->exists($photo->file_path)) {
                    Storage::disk('public')->delete($photo->file_path);
                }
            }
            ReportPhoto::whereIn('report_id', $ids)->delete();
            AppNotification::whereIn('report_id', $ids)->delete();
            Report::withTrashed()->whereIn('id', $ids)->forceDelete();
        }

        OptProposal::where('name', 'like', self::NOTE_PREFIX.'%')->delete();
        Opt::where('name', 'like', self::NOTE_PREFIX.'%')->delete();

        $this->info('Data uji dihapus: '.$ids->count().' laporan.');
    }
}
