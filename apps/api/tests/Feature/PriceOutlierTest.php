<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ExtPriceObservation;
use App\Models\User;
use App\Services\Siskaperbapo\PriceOutlierDetector;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class PriceOutlierTest extends TestCase
{
    use DatabaseTransactions;

    private const KAB = 'ujipencilan';

    /** @param list<float> $prices */
    private function series(array $prices, int $itemId = 4, string $start = '2021-06-25'): void
    {
        $d = Carbon::parse($start);
        foreach ($prices as $p) {
            ExtPriceObservation::create([
                'source' => 'siskaperbapo', 'level' => 'konsumen', 'date' => $d->toDateString(), 'kabkota' => self::KAB,
                'market' => '', 'source_item_id' => $itemId, 'item_name' => 'Uji', 'unit' => 'kg', 'kode' => 'beras_medium',
                'price' => $p,
            ]);
            $d->addDay();
        }
    }

    /** @return list<bool> */
    private function flags(int $itemId = 4): array
    {
        return ExtPriceObservation::where('kabkota', self::KAB)->where('source_item_id', $itemId)->orderBy('date')
            ->pluck('is_outlier')->map(fn ($v) => (bool) $v)->all();
    }

    public function test_lonjakan_satu_hari_yang_kembali_ditandai(): void
    {
        $this->series([4566, 4566, 18066, 4566, 4570]); // pola Urea non-subsidi Jun 2021
        app(PriceOutlierDetector::class)->recompute('siskaperbapo', self::KAB);

        $this->assertSame([false, false, true, false, false], $this->flags());
        $reason = ExtPriceObservation::where('kabkota', self::KAB)->where('is_outlier', true)->value('outlier_reason');
        $this->assertStringContainsString('naik', (string) $reason);
    }

    public function test_dataran_dua_hari_dan_penurunan_tajam_ditandai(): void
    {
        $this->series([10666, 43666, 43666, 10666, 10700]);
        $this->series([12000, 12000, 3000, 12100], 5);
        app(PriceOutlierDetector::class)->recompute('siskaperbapo', self::KAB);

        $this->assertSame([false, true, true, false, false], $this->flags());
        $this->assertSame([false, false, true, false], $this->flags(5));
    }

    public function test_lonjakan_yang_bertahan_tidak_ditandai(): void
    {
        // Cabai: naik tajam dan bertahan -> bisa jadi perubahan harga nyata.
        $this->series([19000, 57200, 58000, 59000, 57000, 56000]);
        app(PriceOutlierDetector::class)->recompute('siskaperbapo', self::KAB);

        $this->assertNotContains(true, $this->flags());
    }

    public function test_kembali_belum_dekat_harga_awal_tidak_ditandai(): void
    {
        // Pola wortel Apr 2019: 7.166 -> 11.833 -> 10.500 (masih +46%): kenaikan nyata.
        $this->series([7166, 7166, 11833, 10500, 10400]);
        app(PriceOutlierDetector::class)->recompute('siskaperbapo', self::KAB);

        $this->assertNotContains(true, $this->flags());
    }

    public function test_rata_rata_bulanan_mengabaikan_pencilan_kecuali_diminta(): void
    {
        $this->series([10000, 10000, 40000, 10000], 4, '2021-06-01');
        app(PriceOutlierDetector::class)->recompute('siskaperbapo', self::KAB);
        $viewer = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();

        $res = $this->actingAs($viewer)->getJson('/api/v1/reference/prices/series?kode=beras_medium&kabkota='.self::KAB)
            ->assertOk()
            ->assertJsonPath('meta.pencilan_dikeluarkan', 1);
        $this->assertEquals(10000, $res->json('data.0.harga'));

        $with = $this->actingAs($viewer)->getJson('/api/v1/reference/prices/series?kode=beras_medium&termasuk_pencilan=1&kabkota='.self::KAB);
        $this->assertEquals(17500, $with->json('data.0.harga'));
    }
}
