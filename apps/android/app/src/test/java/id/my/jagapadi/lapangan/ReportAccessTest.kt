package id.my.jagapadi.lapangan

import id.my.jagapadi.lapangan.core.Report
import id.my.jagapadi.lapangan.core.User
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** Pengawas KSA (petugas + operator) memvalidasi laporan orang lain, bukan laporannya sendiri. */
class ReportAccessTest {
    private val pengawas = User(1, "Pengawas", "a@example.com", roles = listOf("petugas", "operator"), permissions = listOf("reports.create", "reports.verify"))
    private val petugas = User(2, "Petugas", "b@example.com", roles = listOf("petugas"), permissions = listOf("reports.create"))

    private fun report(owner: Long, status: String = "Submitted") =
        Report(id = 9, userId = owner, reportType = "pest", status = status, districtId = 1)

    @Test
    fun hanyaLaporanSubmittedMilikOrangLainYangBisaDivalidasi() {
        assertTrue(report(owner = 2).canBeVerifiedBy(pengawas))
        assertFalse(report(owner = 1).canBeVerifiedBy(pengawas))
        assertFalse(report(owner = 2, status = "Diverifikasi").canBeVerifiedBy(pengawas))
    }

    @Test
    fun petugasMurniTidakBisaMemvalidasi() {
        assertFalse(report(owner = 1).canBeVerifiedBy(petugas))
        assertTrue(report(owner = 2).isOwnedBy(petugas))
    }
}
