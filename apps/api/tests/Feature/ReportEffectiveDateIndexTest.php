<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReportEffectiveDateIndexTest extends TestCase
{
    public function test_expression_index_ada_pada_pgsql(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Index ekspresi hanya dibuat pada PostgreSQL.');
        }

        $rows = DB::select(
            "SELECT indexname FROM pg_indexes WHERE tablename = 'reports' AND indexname = 'reports_effective_event_date_idx'"
        );

        $this->assertNotEmpty($rows);
    }
}
