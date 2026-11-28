<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\BpsRegionCode;
use PHPUnit\Framework\TestCase;

final class BpsRegionCodeTest extends TestCase
{
    public function test_normalisasi_kode_kabupaten_berbagai_format(): void
    {
        $this->assertSame('3509', BpsRegionCode::normalizeKab('3509'));
        $this->assertSame('3509', BpsRegionCode::normalizeKab('[3509] JEMBER'));
        $this->assertSame('3509', BpsRegionCode::normalizeKab('35|09'));
        $this->assertSame('3509', BpsRegionCode::normalizeKab('35.09'));
        $this->assertSame('3509', BpsRegionCode::normalizeKab('09', '35'));
        $this->assertSame('3509', BpsRegionCode::normalizeKab('9', '35'));
        $this->assertNull(BpsRegionCode::normalizeKab('3500'));
        $this->assertNull(BpsRegionCode::normalizeKab('[3500] JAWA TIMUR'));
        $this->assertNull(BpsRegionCode::normalizeKab('INVALID'));
    }

    public function test_normalisasi_kode_kecamatan(): void
    {
        $this->assertSame('3509010', BpsRegionCode::normalizeKec('3509010'));
        $this->assertSame('3509010', BpsRegionCode::normalizeKec('3509.010'));
        $this->assertSame('3509010', BpsRegionCode::normalizeKec('010', '3509'));
        $this->assertSame('3509010', BpsRegionCode::normalizeKec('10', '[3509] Jember'));
        $this->assertNull(BpsRegionCode::normalizeKec('12345'));
    }

    public function test_presedensi_status_dan_vintage(): void
    {
        $this->assertTrue(BpsRegionCode::shouldOverwrite('sementara', 'KSA 2026.08', 'atap', 'ATAP 2025'));
        $this->assertFalse(BpsRegionCode::shouldOverwrite('atap', 'ATAP 2025', 'sementara', 'KSA 2026.08'));
        $this->assertFalse(BpsRegionCode::shouldOverwrite('sementara', 'KSA 2026.08', 'potensi', 'KSA 2026.08'));
        $this->assertTrue(BpsRegionCode::shouldOverwrite('sementara', 'KSA 2026.07', 'sementara', 'KSA 2026.08'));
        $this->assertFalse(BpsRegionCode::shouldOverwrite('sementara', 'KSA 2026.08', 'sementara', 'KSA 2026.07'));
    }

    public function test_jumlah_kabkota_jawa_timur_38(): void
    {
        $this->assertCount(38, BpsRegionCode::EAST_JAVA_KAB_CODES);
        $this->assertTrue(BpsRegionCode::isEastJavaKab('3509'));
        $this->assertFalse(BpsRegionCode::isEastJavaKab('3599'));
    }
}
