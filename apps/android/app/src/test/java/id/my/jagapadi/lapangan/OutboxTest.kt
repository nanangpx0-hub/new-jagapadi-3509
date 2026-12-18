package id.my.jagapadi.lapangan

import id.my.jagapadi.lapangan.core.ApiException
import id.my.jagapadi.lapangan.core.OutboxStatus
import id.my.jagapadi.lapangan.core.OutboxStore
import id.my.jagapadi.lapangan.core.OutboxSyncer
import id.my.jagapadi.lapangan.core.Report
import id.my.jagapadi.lapangan.core.SendResult
import java.io.File
import kotlinx.coroutines.test.runTest
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder

class OutboxTest {

    @get:Rule
    val temp = TemporaryFolder()

    private fun payload(uuid: String, type: String = "pest", action: String = "submit") = buildJsonObject {
        put("client_uuid", uuid)
        put("action", action)
        put("report_type", type)
        put("report_date", "2026-12-12")
        put("district_id", 35)
    }

    private fun photo(name: String, content: String = "img"): File =
        temp.newFile(name).apply { writeText(content) }

    @Test
    fun putListPerPemilik_danGantiFotoMenghapusBerkasLama() = runTest {
        val store = OutboxStore(temp.newFolder("outbox"))
        val ownerA = 1L
        val ownerB = 2L

        val first = store.put("uuid-a", ownerA, payload("uuid-a"), listOf(photo("a1.jpg", "one")))
        store.put("uuid-b", ownerB, payload("uuid-b", type = "irrigation"), listOf(photo("b1.jpg", "two")))

        val listA = store.list(ownerA)
        assertEquals(1, listA.size)
        assertEquals("uuid-a", listA.first().id)
        assertEquals("pest", listA.first().field("report_type"))

        val oldPhoto = store.photos(first).single()
        assertTrue(oldPhoto.exists())

        val replacement = photo("a2.jpg", "replacement")
        val updated = store.put("uuid-a", ownerA, payload("uuid-a", action = "draft"), listOf(replacement))
        assertEquals("draft", updated.field("action"))

        val newPhotos = store.photos(updated)
        assertEquals(1, newPhotos.size)
        assertTrue(newPhotos.single().exists())
        assertFalse("berkas foto lama harus dihapus", oldPhoto.exists())
        assertEquals("replacement", newPhotos.single().readText())
    }

    @Test
    fun sendNow_sentMenghapusItem() = runTest {
        val store = OutboxStore(temp.newFolder("outbox"))
        store.put("uuid-sent", 1L, payload("uuid-sent"), listOf(photo("sent.jpg")))
        var called = 0
        val syncer = OutboxSyncer(store) { _, _ ->
            called++
            Report(
                id = 99L,
                reportType = "pest",
                status = "Submitted",
                districtId = 35L,
            )
        }

        val result = syncer.sendNow("uuid-sent")

        assertTrue(result is SendResult.Sent)
        assertEquals(99L, (result as SendResult.Sent).reportId)
        assertEquals(1, called)
        assertEquals(null, store.get("uuid-sent"))
    }

    @Test
    fun sendNow_network500Dan401TetapQueued_422MenjadiFailed() = runTest {
        fun syncerFor(status: Int): Pair<OutboxStore, OutboxSyncer> {
            val store = OutboxStore(temp.newFolder("outbox-$status"))
            val syncer = OutboxSyncer(store) { _, _ -> throw ApiException(status, "err-$status") }
            return store to syncer
        }

        val (storeNetwork, net) = syncerFor(0)
        storeNetwork.put("uuid-net", 1L, payload("uuid-net"), emptyList())
        val netResult = net.sendNow("uuid-net")
        assertTrue(netResult is SendResult.Deferred)
        assertEquals(OutboxStatus.QUEUED, storeNetwork.get("uuid-net")?.status)
        assertEquals("err-0", storeNetwork.get("uuid-net")?.lastError)

        val (store500, s500) = syncerFor(500)
        store500.put("uuid-500", 1L, payload("uuid-500"), emptyList())
        val result500 = s500.sendNow("uuid-500")
        assertTrue(result500 is SendResult.Deferred)
        assertEquals(OutboxStatus.QUEUED, store500.get("uuid-500")?.status)

        val (store401, s401) = syncerFor(401)
        store401.put("uuid-401", 1L, payload("uuid-401"), emptyList())
        val result401 = s401.sendNow("uuid-401")
        assertTrue(result401 is SendResult.Deferred)
        assertEquals(OutboxStatus.QUEUED, store401.get("uuid-401")?.status)

        val (store422, s422) = syncerFor(422)
        store422.put("uuid-422", 1L, payload("uuid-422"), emptyList())
        val result422 = s422.sendNow("uuid-422")
        assertTrue(result422 is SendResult.Rejected)
        assertEquals(OutboxStatus.FAILED, store422.get("uuid-422")?.status)
        assertEquals("err-422", store422.get("uuid-422")?.lastError)
    }

    @Test
    fun syncAll_mengirimQueuedDanMengembalikanTrueBilaMasihAdaPending() = runTest {
        val store = OutboxStore(temp.newFolder("outbox"))
        store.put("uuid-ok", 1L, payload("uuid-ok"), emptyList())
        store.put("uuid-fail", 1L, payload("uuid-fail"), emptyList())
        val seen = mutableListOf<String>()
        val syncer = OutboxSyncer(store) { p, _ ->
            val id = (p["client_uuid"] as JsonPrimitive).content
            seen += id
            if (id == "uuid-fail") throw ApiException(500, "server error")
            Report(id = 7L, reportType = "pest", status = "Submitted", districtId = 35L)
        }

        val hasPending = syncer.syncAll(1L)

        assertTrue(hasPending)
        assertEquals(listOf("uuid-ok", "uuid-fail"), seen)
        assertEquals(null, store.get("uuid-ok"))
        assertEquals(OutboxStatus.QUEUED, store.get("uuid-fail")?.status)
    }

    @Test
    fun syncAll_galatServerTidakMenahanLaporanLainTapiOfflineMenghentikan() = runTest {
        val store = OutboxStore(temp.newFolder("outbox"))
        store.put("uuid-a", 1L, payload("uuid-a"), emptyList(), now = 1)
        store.put("uuid-b", 1L, payload("uuid-b"), emptyList(), now = 2)
        var code = 500
        val seen = mutableListOf<String>()
        val syncer = OutboxSyncer(store) { p, _ ->
            seen += (p["client_uuid"] as JsonPrimitive).content
            throw ApiException(code, "gagal")
        }

        assertTrue(syncer.syncAll(1L))
        assertEquals(listOf("uuid-a", "uuid-b"), seen)

        seen.clear()
        code = 0
        assertTrue(syncer.syncAll(1L))
        assertEquals(listOf("uuid-a"), seen)
    }

    @Test
    fun syncAll_fotoHilangMenjadiFailedTanpaMenahanAntrian() = runTest {
        val store = OutboxStore(temp.newFolder("outbox"))
        val broken = store.put("uuid-a", 1L, payload("uuid-a"), listOf(photo("a.jpg")), now = 1)
        store.put("uuid-b", 1L, payload("uuid-b"), listOf(photo("b.jpg")), now = 2)
        store.photos(broken).single().delete()
        val sent = mutableListOf<String>()
        val syncer = OutboxSyncer(store) { p, _ ->
            sent += (p["client_uuid"] as JsonPrimitive).content
            Report(id = 9L, reportType = "pest", status = "Submitted", districtId = 35L)
        }

        assertFalse(syncer.syncAll(1L))
        assertEquals(listOf("uuid-b"), sent)
        val left = store.list(1L).single()
        assertEquals("uuid-a", left.id)
        assertEquals(OutboxStatus.FAILED, left.status)
    }
}
