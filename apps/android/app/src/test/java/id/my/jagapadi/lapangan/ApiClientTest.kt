package id.my.jagapadi.lapangan

import id.my.jagapadi.lapangan.core.ApiClient
import id.my.jagapadi.lapangan.core.ApiException
import java.io.File
import kotlinx.coroutines.test.runTest
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import okhttp3.OkHttpClient
import okhttp3.mockwebserver.MockResponse
import okhttp3.mockwebserver.MockWebServer
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder

class ApiClientTest {

    @get:Rule
    val temp = TemporaryFolder()

    private lateinit var server: MockWebServer

    @Before
    fun setUp() {
        server = MockWebServer()
        server.start()
    }

    @After
    fun tearDown() {
        server.shutdown()
    }

    private fun client(
        token: String? = "token-123",
        onUnauthorized: (String) -> Unit = {},
    ): ApiClient = ApiClient(
        baseUrl = { server.url("/").toString().trimEnd('/') },
        token = { token },
        onUnauthorized = onUnauthorized,
        http = OkHttpClient(),
    )

    @Test
    fun headerBearer_danQueryDisertakan() = runTest {
        server.enqueue(MockResponse().setResponseCode(200).setBody("""{"data":[],"meta":{"current_page":1,"last_page":1,"total":0}}"""))

        val page = client().reports(status = "Draf", type = "pest", page = 2, perPage = 20, hasCoordinates = true)

        val request = server.takeRequest()
        assertEquals("GET", request.method)
        assertEquals("Bearer token-123", request.getHeader("Authorization"))
        assertEquals("application/json", request.getHeader("Accept"))
        val url = request.requestUrl!!
        assertEquals("/api/reports", url.encodedPath)
        assertEquals("Draf", url.queryParameter("status"))
        assertEquals("pest", url.queryParameter("report_type"))
        assertEquals("2", url.queryParameter("page"))
        assertEquals("20", url.queryParameter("per_page"))
        assertEquals("1", url.queryParameter("has_coordinates"))
        assertEquals(0, page.data.size)
    }

    @Test
    fun petaMemintaHanyaLaporanTervalidasi() = runTest {
        server.enqueue(MockResponse().setResponseCode(200).setBody("""{"data":[],"meta":{"current_page":1,"last_page":1,"total":0}}"""))

        client().reports(hasCoordinates = true, verifiedOnly = true)

        assertEquals("1", server.takeRequest().requestUrl!!.queryParameter("verified_only"))
    }

    @Test
    fun loginMenandaiKlienAndroid() = runTest {
        server.enqueue(MockResponse().setResponseCode(200).setBody("""{"token":"t","user":{"id":1,"name":"A","email":"a@b.c"}}"""))

        client(token = null).login("a@b.c", "rahasia")

        val body = server.takeRequest().body.readUtf8()
        assertTrue(body, body.contains("\"client\":\"android\""))
    }

    @Test
    fun createReport_multipartMengirimPayloadDanPhotos() = runTest {
        server.enqueue(
            MockResponse().setResponseCode(201).setBody(
                """{"data":{"id":77,"report_type":"pest","status":"Submitted","district_id":35}}"""
            ),
        )
        val photo = File(temp.root, "p1.jpg").apply { writeBytes(byteArrayOf(1, 2, 3, 4)) }
        val payload = buildJsonObject {
            put("client_uuid", "u-1")
            put("action", "submit")
            put("report_type", "pest")
        }

        val report = client().createReport(payload, listOf(photo))

        val request = server.takeRequest()
        val body = request.body.readUtf8()
        assertEquals("POST", request.method)
        assertEquals("/api/reports", request.requestUrl?.encodedPath)
        assertTrue(request.getHeader("Content-Type")?.startsWith("multipart/form-data") == true)
        assertTrue(body.contains("name=\"payload\""))
        assertTrue(body.contains("\"client_uuid\":\"u-1\""))
        assertTrue(body.contains("name=\"photos[]\""))
        assertTrue(body.contains("filename=\"photo-1.jpg\""))
        assertEquals(77L, report.id)
    }

    @Test
    fun pesanErrorLaravel_errorsLebihDidahulukan() = runTest {
        server.enqueue(
            MockResponse().setResponseCode(422).setBody(
                """{"message":"The given data was invalid.","errors":{"notes":["Catatan wajib diisi."],"photo":["Foto terlalu besar."]}}"""
            ),
        )

        val err = runCatching { client().submitReport(10L) }.exceptionOrNull()

        assertTrue(err is ApiException)
        err as ApiException
        assertEquals(422, err.status)
        assertEquals("Catatan wajib diisi.\nFoto terlalu besar.", err.message)
    }

    @Test
    fun status401_memanggilOnUnauthorizedDanMelemparApiException() = runTest {
        server.enqueue(MockResponse().setResponseCode(401).setBody("""{"message":"Unauthenticated."}"""))
        var unauthorizedToken: String? = null

        val err = runCatching {
            client(token = "tok-abc", onUnauthorized = { unauthorizedToken = it }).me()
        }.exceptionOrNull()

        assertEquals("tok-abc", unauthorizedToken)
        assertTrue(err is ApiException)
        err as ApiException
        assertEquals(401, err.status)
        assertEquals("Sesi berakhir. Silakan masuk kembali.", err.message)
    }

    @Test
    fun koneksiPutus_dilemparSebagaiStatus0() = runTest {
        server.shutdown() // paksa koneksi gagal

        val err = runCatching { client().districts() }.exceptionOrNull()

        assertTrue(err is ApiException)
        err as ApiException
        assertEquals(0, err.status)
        assertTrue(err.isNetwork)
        assertTrue(err.message.contains("Tidak dapat terhubung"))
    }

    @Test
    fun decimalStringTerbacaSebagaiDouble() = runTest {
        server.enqueue(
            MockResponse().setResponseCode(200).setBody(
                """
                {"data":{"id":1,"report_type":"pest","status":"Draf","district_id":35,"latitude":"-8.172","longitude":"113.700","pest_detail":{"affected_area_ha":"1.50","population_intensity":"2"}}}
                """.trimIndent()
            ),
        )

        val report = client().report(1L)

        assertEquals(-8.172, report.latitude!!, 0.0001)
        assertEquals(113.7, report.longitude!!, 0.0001)
        assertEquals(1.5, report.pestDetail?.affectedAreaHa!!, 0.0001)
        assertEquals(2.0, report.pestDetail?.populationIntensity!!, 0.0001)
    }

    @Test
    fun verifyDanReject_mengirimIsianYangDimintaServer() = runTest {
        repeat(3) { server.enqueue(MockResponse().setResponseCode(200).setBody("{}")) }

        client().verifyReport(5, "  ")
        client().verifyReport(5, " Sesuai ")
        client().rejectReport(6, " Foto buram ")

        server.takeRequest().let {
            assertEquals("/api/reports/5/verify", it.path)
            assertEquals("{}", it.body.readUtf8())
        }
        assertEquals("""{"notes":"Sesuai"}""", server.takeRequest().body.readUtf8())
        server.takeRequest().let {
            assertEquals("POST", it.method)
            assertEquals("/api/reports/6/reject", it.path)
            assertEquals("""{"reason":"Foto buram"}""", it.body.readUtf8())
        }
    }

    @Test
    fun hapusFoto_404DiperiksaKeLaporan() = runTest {
        server.enqueue(MockResponse().setBody("{\"status\":\"ok\"}"))
        val laporan = { foto: String ->
            MockResponse().setBody("""{"data":{"id":5,"report_type":"pest","status":"Ditolak","district_id":35,"photos":[$foto]}}""")
        }
        // Sudah terhapus sebelumnya.
        server.enqueue(MockResponse().setResponseCode(404).setBody("{}"))
        server.enqueue(laporan(""))
        // Server lama tanpa rute hapus: foto masih ada.
        server.enqueue(MockResponse().setResponseCode(404).setBody("{}"))
        server.enqueue(laporan("""{"id":11,"file_path":"reports/5/lama.webp"}"""))
        server.enqueue(MockResponse().setResponseCode(422).setBody("{\"message\":\"terkunci\"}"))

        client().deleteReportPhoto(5, 11)
        val request = server.takeRequest()
        assertEquals("DELETE", request.method)
        assertEquals("/api/reports/5/photos/11", request.path)
        client().deleteReportPhoto(5, 11)
        val lama = runCatching { client().deleteReportPhoto(5, 11) }.exceptionOrNull()
        assertTrue((lama as ApiException).message.contains("belum mendukung"))
        val error = runCatching { client().deleteReportPhoto(5, 11) }.exceptionOrNull()
        assertEquals(422, (error as ApiException).status)
    }

    @Test
    fun filterMine_dikirimUntukDaftarDanMetrik() = runTest {
        server.enqueue(MockResponse().setResponseCode(200).setBody("""{"data":[]}"""))
        server.enqueue(MockResponse().setResponseCode(200).setBody("""{"data":{"total":2}}"""))

        client().reports(mine = true)
        client().metrics(mine = true)

        assertEquals("1", server.takeRequest().requestUrl!!.queryParameter("mine"))
        assertEquals("1", server.takeRequest().requestUrl!!.queryParameter("mine"))
    }
}
