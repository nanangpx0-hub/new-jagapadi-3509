package id.my.jagapadi.lapangan

import id.my.jagapadi.lapangan.core.AppJson
import id.my.jagapadi.lapangan.core.Labels
import id.my.jagapadi.lapangan.core.Report
import id.my.jagapadi.lapangan.core.User
import org.junit.Assert.assertEquals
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

    @Test
    fun userTanpaInstitutionBerdefaultBps() {
        val tanpaInstitution = AppJson.decodeFromString(
            User.serializer(),
            """{"id":3,"name":"Petugas BPS","email":"c@example.com"}""",
        )
        assertEquals("bps", tanpaInstitution.institution)

        val dinasTphp = AppJson.decodeFromString(
            User.serializer(),
            """{"id":4,"name":"Petugas TPHP","email":"d@example.com","institution":"dinas_tphp"}""",
        )
        assertEquals("dinas_tphp", dinasTphp.institution)
    }

    @Test
    fun akunDobelRole_melihatLaporanLintasPenggunaTanpaHakValidasi() {
        val dobelRole = User(
            3,
            "Petugas Viewer",
            "e@example.com",
            roles = listOf("petugas", "viewer"),
            permissions = listOf("reports.create", "reports.view"),
        )
        assertTrue(dobelRole.isOfficerAndViewer)
        assertTrue(dobelRole.canSeeCrossUserReports)
        assertFalse(dobelRole.canVerify)
        assertFalse(report(owner = 2).canBeVerifiedBy(dobelRole))
    }

    @Test
    fun labelInstansi() {
        assertEquals("BPS", Labels.institution("bps"))
        assertEquals("Dinas TPHP", Labels.institution("dinas_tphp"))
        assertEquals("—", Labels.institution(null))
    }
}
