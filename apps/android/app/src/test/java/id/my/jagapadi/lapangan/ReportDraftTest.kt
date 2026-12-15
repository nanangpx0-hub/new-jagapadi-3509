package id.my.jagapadi.lapangan

import id.my.jagapadi.lapangan.core.ReportDraft
import id.my.jagapadi.lapangan.core.ReportFields
import java.time.LocalDate
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.double
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import kotlinx.serialization.json.long
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class ReportDraftTest {

    private val today = LocalDate.of(2026, 12, 12)

    private fun basePest(): ReportDraft = ReportDraft(
        clientUuid = "11111111-1111-4111-8111-111111111111",
        reportType = "pest",
        reportDate = "2026-12-12",
        eventDate = "2026-12-10",
        districtId = 35L,
        villageId = 1L,
        slsId = 2L,
        latitude = "-8,172",
        longitude = "113.700",
        detail = mapOf(
            "opt_id" to "10",
            "crop_type" to "padi",
            "intensity_level" to "ringan",
            "affected_area_ha" to "1,5",
        ),
    )

    @Test
    fun validateDraft_hanyaWajibJenisDanKecamatan() {
        val draft = ReportDraft(reportType = "pest", districtId = 35L, reportDate = "2026-12-12")
        val errors = draft.validate(submit = false, photoCount = 0, today = today)
        assertTrue(errors.isEmpty())
    }

    @Test
    fun validateDraft_tanpaJenisMengembalikanErrorJenis() {
        val errors = ReportDraft(districtId = 35L).validate(submit = false, photoCount = 0, today = today)
        assertEquals("Pilih jenis laporan terlebih dahulu.", errors["report_type"])
        assertEquals(1, errors.size)
    }

    @Test
    fun validateDraftBaru_wajibFoto_draftLamaTidak() {
        val draft = ReportDraft(reportType = "weather", districtId = 35L, reportDate = "2026-12-12")
        assertEquals(
            "Minimal 1 foto bukti lapangan wajib dilampirkan.",
            draft.validate(submit = false, photoCount = 0, today = today, requirePhoto = true)["photos"],
        )
        assertEquals(null, draft.validate(submit = false, photoCount = 1, today = today, requirePhoto = true)["photos"])
        assertEquals(null, draft.validate(submit = false, photoCount = 0, today = today)["photos"])
    }

    @Test
    fun validateSubmit_mewajibkanFieldDanFotoPerJenis() {
        val pest = ReportDraft(reportType = "pest", districtId = 35L, reportDate = "2026-12-12")
            .validate(submit = true, photoCount = 0, today = today)
        assertEquals("Wajib diisi.", pest["opt_id"])
        assertEquals("Wajib diisi.", pest["intensity_level"])
        assertEquals("Wajib diisi.", pest["affected_area_ha"])
        assertEquals("Minimal 1 foto bukti lapangan wajib dilampirkan.", pest["photos"])

        val irrigation = ReportDraft(reportType = "irrigation", districtId = 35L, reportDate = "2026-12-12")
            .validate(submit = true, photoCount = 1, today = today)
        assertEquals("Wajib diisi.", irrigation["channel_type"])
        assertEquals("Wajib diisi.", irrigation["physical_condition"])
        assertEquals("Wajib diisi.", irrigation["water_discharge_status"])

        val fertilizer = ReportDraft(reportType = "fertilizer", districtId = 35L, reportDate = "2026-12-12")
            .validate(submit = true, photoCount = 1, today = today)
        assertEquals("Wajib diisi.", fertilizer["fertilizer_type"])

        val weather = ReportDraft(reportType = "weather", districtId = 35L, reportDate = "2026-12-12")
            .validate(submit = true, photoCount = 1, today = today)
        assertEquals("Wajib diisi.", weather["weather_condition"])

        val equipment = ReportDraft(reportType = "equipment", districtId = 35L, reportDate = "2026-12-12")
            .validate(submit = true, photoCount = 1, today = today)
        assertEquals("Wajib diisi.", equipment["equipment_category"])
        assertEquals("Wajib diisi.", equipment["equipment_name"])
        assertEquals("Wajib diisi.", equipment["unit_count"])
        assertEquals("Wajib diisi.", equipment["condition_status"])
    }

    @Test
    fun validateSubmit_lengkapTanpaError() {
        val errors = basePest().validate(submit = true, photoCount = 1, today = today)
        assertTrue(errors.toString(), errors.isEmpty())
    }

    @Test
    fun validate_batasTanggalKejadian45Hari() {
        val ok = basePest().copy(eventDate = "2026-10-28") // 45 hari sebelum 2026-12-12
        assertFalse(ok.validate(submit = false, photoCount = 0, today = today).containsKey("event_date"))

        val terlaluLama = basePest().copy(eventDate = "2026-10-27")
        assertEquals(
            "Tanggal kejadian maksimal 45 hari sebelum tanggal laporan.",
            terlaluLama.validate(submit = false, photoCount = 0, today = today)["event_date"],
        )

        val setelahLaporan = basePest().copy(eventDate = "2026-12-13")
        assertEquals(
            "Tanggal kejadian tidak boleh setelah tanggal laporan.",
            setelahLaporan.validate(submit = false, photoCount = 0, today = today)["event_date"],
        )
    }

    @Test
    fun parseNumber_menerimaKomaDanTitik() {
        assertEquals(1.5, ReportDraft.parseNumber("1,5")!!, 0.0001)
        assertEquals(1.5, ReportDraft.parseNumber("1.5")!!, 0.0001)
        assertNull(ReportDraft.parseNumber("abc"))
    }

    @Test
    fun toPayload_postMemuatClientUuidActionDanDetail() {
        val payload = basePest().toPayload(submit = true)
        assertEquals(basePest().clientUuid, payload["client_uuid"]!!.jsonPrimitive.content)
        assertEquals("submit", payload["action"]!!.jsonPrimitive.content)
        assertEquals("pest", payload["report_type"]!!.jsonPrimitive.content)
        assertEquals(-8.172, payload["latitude"]!!.jsonPrimitive.double, 0.0001)
        assertEquals(113.7, payload["longitude"]!!.jsonPrimitive.double, 0.0001)
        assertEquals("padi", payload["commodity"]!!.jsonPrimitive.content)

        val detail = payload["pest_detail"]!!.jsonObject
        assertEquals(10L, detail["opt_id"]!!.jsonPrimitive.long)
        assertEquals("padi", detail["crop_type"]!!.jsonPrimitive.content)
        assertEquals("ringan", detail["intensity_level"]!!.jsonPrimitive.content)
        assertEquals(1.5, detail["affected_area_ha"]!!.jsonPrimitive.double, 0.0001)
    }

    @Test
    fun toPayload_putTanpaClientUuidActionDanMengirimNullFieldKosong() {
        val payload = basePest().copy(notes = "", eventDate = null).toPayload(submit = null)
        assertNull(payload["client_uuid"])
        assertNull(payload["action"])
        assertTrue(payload.containsKey("event_date"))
        assertEquals(null, payload["event_date"]!!.jsonPrimitive.contentOrNull)
        assertTrue(payload.containsKey("notes"))
        assertEquals(null, payload["notes"]!!.jsonPrimitive.contentOrNull)
    }

    @Test
    fun withType_membuangRincianJenisSebelumnya() {
        val pest = basePest()
        val irrigation = pest.withType("irrigation")
        assertEquals("irrigation", irrigation.reportType)
        assertTrue(irrigation.detail.isEmpty())
        assertNull(irrigation.commodity)

        val backToPest = irrigation.withType("pest")
        assertEquals("pest", backToPest.reportType)
        assertEquals(mapOf("crop_type" to "padi"), backToPest.detail)

        val same = pest.withType("pest")
        assertEquals(pest, same)
    }

    @Test
    fun fromPayload_bolakBalikMempertahankanFieldPenting() {
        val original = basePest()
        val payload = original.toPayload(submit = true)
        val restored = ReportDraft.fromPayload(payload)

        assertEquals(original.clientUuid, restored.clientUuid)
        assertEquals(original.reportType, restored.reportType)
        assertEquals(original.reportDate, restored.reportDate)
        assertEquals(original.eventDate, restored.eventDate)
        assertEquals(original.districtId, restored.districtId)
        assertEquals(original.villageId, restored.villageId)
        assertEquals(original.slsId, restored.slsId)
        assertEquals("-8.172", restored.latitude)
        assertEquals("113.7", restored.longitude)
        assertEquals(original["opt_id"], restored["opt_id"])
        assertEquals(original["crop_type"], restored["crop_type"])
        assertEquals(original["intensity_level"], restored["intensity_level"])
        assertEquals("1.5", restored["affected_area_ha"])
    }

    @Test
    fun harvest_tidakMengirimDetailDanTidakPunyaFieldForm() {
        assertTrue(ReportFields.of("harvest").isEmpty())
        val draft = ReportDraft(
            reportType = "harvest",
            reportDate = "2026-12-12",
            districtId = 35L,
            commodity = "padi",
        )
        val payload = draft.toPayload(submit = true)
        assertNull(payload["harvest_detail"])
        assertEquals("padi", payload["commodity"]!!.jsonPrimitive.content)

        val errors = draft.validate(submit = true, photoCount = 1, today = today)
        assertTrue(errors.toString(), errors.isEmpty())
    }
}
