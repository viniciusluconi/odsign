package br.com.odsign.core

import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.api.HttpRequest
import br.com.odsign.core.api.HttpResponse
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.api.NetworkException
import br.com.odsign.core.domain.AuthMethod
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.EnvelopeFile
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.RecipientKind
import br.com.odsign.core.mock.MockTransport
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.DeviceUpdate
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.EnvelopeDraft
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.NotificationAction
import br.com.odsign.core.models.NotificationFilter
import br.com.odsign.core.models.SessionResponse
import br.com.odsign.core.models.UploadFile
import kotlinx.coroutines.test.runTest
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assert.fail
import org.junit.Test

/** Guarda as requisições e devolve uma resposta pronta. */
class RecordingTransport(
    private val status: Int = 200,
    private val body: String = "{}",
    private val headers: Map<String, String> = mapOf("Content-Type" to "application/json"),
) : HttpTransport {
    val requests = mutableListOf<HttpRequest>()

    override suspend fun send(request: HttpRequest): HttpResponse {
        requests += request
        return HttpResponse(status, body.toByteArray(), headers)
    }
}

class ApiClientTest {
    private val base = "https://app.odsign.com.br"

    @Test
    fun requestsCarryTheDeviceTokenAndTheAppPath() = runTest {
        val transport = RecordingTransport(body = """{"data":{"unseen":0,"unread":2}}""")
        val client = ApiClient(base, transport, "ODSign-Android/1.0") { "ods_token" }
        assertEquals(2, client.notificationSummary().unread)
        val request = transport.requests.first()
        assertEquals("https://app.odsign.com.br/api/app/notifications/summary", request.url)
        assertEquals("Bearer ods_token", request.header("Authorization"))
        assertEquals("application/json", request.header("Accept"))
        assertEquals("ODSign-Android/1.0", request.header("User-Agent"))
    }

    @Test
    fun listQueryAndJsonBodies() = runTest {
        val transport = RecordingTransport(body = """{"data":[],"meta":{"page":2,"per_page":20,"total":21,"last_page":2}}""")
        val client = ApiClient(base, transport) { null }
        val page = client.envelopes(EnvelopeFilter.WAITING, "locação", 2)
        assertEquals(21, page.meta.total)
        val query = transport.requests.first().query
        assertEquals("waiting", query["filter"])
        assertEquals("locação", query["q"])
        assertEquals("2", query["page"])
        assertNull(transport.requests.first().header("Authorization"))

        val response = JsonCoding.json.encodeToString(SessionResponse.serializer(), SessionResponse("ods_x", SampleData.me))
        val exchange = RecordingTransport(201, response)
        val session = ApiClient(base, exchange) { null }.exchange("c", "v", DeviceUpdate(platform = "android", name = "Pixel", appVersion = "1.0 (1)"))
        assertEquals("ods_x", session.token)
        val json = JsonCoding.json.parseToJsonElement(exchange.requests.first().body!!.toString(Charsets.UTF_8)).jsonObject
        assertEquals("v", json["code_verifier"]!!.jsonPrimitive.content)
        val device = json["device"] as JsonObject
        assertEquals("1.0 (1)", device["app_version"]!!.jsonPrimitive.content)
        assertEquals("android", device["platform"]!!.jsonPrimitive.content)
        assertFalse("o que é nulo não vai", device.containsKey("push_token"))
    }

    @Test
    fun errorsAndOffline() = runTest {
        val client = ApiClient(base, RecordingTransport(422, """{"message":"The given data was invalid.","errors":{"reason":["Informe o motivo."]}}""")) { "t" }
        try {
            client.void("x", "")
            fail("esperava erro")
        } catch (error: ApiError) {
            assertEquals("Informe o motivo.", error.message)
        }
        val offline = ApiClient(base, { throw NetworkException("sem rede", offline = true) }) { "t" }
        try {
            offline.me()
            fail("esperava erro")
        } catch (error: ApiError) {
            assertEquals(ApiError.Offline, error)
        }
    }

    @Test
    fun multipartFormOfANewEnvelope() {
        val draft = EnvelopeDraft(
            subject = " Contrato ", message = "Olá", signingOrder = true,
            files = listOf(UploadFile(filename = "Contrato \"final\".pdf", mimeType = "application/pdf", data = "PDF".toByteArray())),
            recipients = listOf(
                DraftRecipient(name = "Ana", email = "ana@x.com.br", phone = "(11) 98765-4321", channel = Channel.WHATSAPP, authMethod = AuthMethod.SELFIE, requireTaxId = false),
                DraftRecipient(name = "Diego", email = "diego@x.com.br", kind = RecipientKind.CC),
            ),
        )
        val body = draft.multipartForm("B").finished().toString(Charsets.UTF_8)
        assertTrue(body.contains("name=\"subject\"\r\n\r\nContrato\r\n"))
        assertTrue(body.contains("name=\"send\"\r\n\r\n1\r\n"))
        assertTrue(body.contains("name=\"signing_order\"\r\n\r\n1\r\n"))
        assertTrue(body.contains("name=\"recipients[0][phone]\"\r\n\r\n+5511987654321\r\n"))
        assertTrue(body.contains("name=\"recipients[0][auth_method]\"\r\n\r\nselfie\r\n"))
        assertTrue(body.contains("name=\"recipients[0][require_tax_id]\"\r\n\r\n0\r\n"))
        assertTrue(body.contains("name=\"recipients[1][type]\"\r\n\r\ncc\r\n"))
        assertTrue(body.contains("name=\"recipients[1][routing_order]\"\r\n\r\n2\r\n"))
        assertFalse("quem só recebe a cópia não tem autenticação", body.contains("recipients[1][auth_method]"))
        assertTrue(body.contains("filename=\"Contrato %22final%22.pdf\""))
        assertTrue(body.endsWith("--B--\r\n"))
    }

    @Test
    fun filenameFromContentDisposition() {
        assertEquals("Contrato assinado.pdf", ApiClient.filename("attachment; filename=\"Contrato assinado.pdf\""))
        assertEquals("contrato.pdf", ApiClient.filename("inline; filename=contrato.pdf; size=3"))
        assertNull(ApiClient.filename("attachment"))
        // Com acentos, o servidor manda também o filename* em UTF-8, que vale no lugar da reserva sem acentos.
        assertEquals(
            "Contrato de Locação-ODSign.pdf",
            ApiClient.filename("attachment; filename=\"Contrato de Locacao-ODSign.pdf\"; filename*=UTF-8''Contrato%20de%20Loca%C3%A7%C3%A3o-ODSign.pdf"),
        )
        assertEquals("Relação.pdf", ApiClient.filename("attachment; filename*=utf-8''Rela%C3%A7%C3%A3o.pdf"))
        assertEquals("só UTF-8; outro conjunto fica com o filename", "contrato.pdf", ApiClient.filename("attachment; filename=\"contrato.pdf\"; filename*=ISO-8859-1''contrato%E7.pdf"))
    }

    @Test
    fun mockServerFlow() = runTest {
        val client = ApiClient(base, MockTransport()) { "ods_exemplo_do_app" }
        assertEquals("Carla Dias", client.me().user.name)
        assertEquals(1, client.home().tasks.size)
        val action = client.envelopes(EnvelopeFilter.ACTION)
        assertTrue(action.data.first().isWaitingForMe)
        val mine = client.envelopes(EnvelopeFilter.WAITING, "vértice")
        assertEquals(1, mine.data.size)
        val id = mine.data.first().id
        assertTrue(client.envelope(id).permissions.void)
        assertEquals(EnvelopeStatus.VOIDED, client.void(id, "Teste").envelopeStatus)
        assertTrue(client.signingUrl(action.data[0].id).contains("/assinar/"))
        val file = client.file(id, EnvelopeFile.ORIGINAL)
        assertTrue(file.filename.endsWith(".pdf"))
        assertTrue(file.data.copyOf(8).toString(Charsets.US_ASCII).startsWith("%PDF-1.4"))

        val draft = EnvelopeDraft(
            subject = "Novo contrato pelo app",
            files = listOf(UploadFile(filename = "a.pdf", mimeType = "application/pdf", data = SampleData.pdf)),
            recipients = listOf(DraftRecipient(name = "Ana", email = "ana@x.com.br")),
        )
        val created = client.createEnvelope(draft)
        assertEquals("Novo contrato pelo app", created.subject)
        assertEquals(created.id, client.envelopes(EnvelopeFilter.ALL).data.first().id)

        assertEquals(3, client.notifications(NotificationFilter.UNREAD).summary.unread)
        assertEquals(0, client.markNotificationsSeen().unseen)
        assertEquals(0, client.updateNotifications(NotificationAction.READ).data.unread)
        assertTrue(client.requestAccountDeletion(null).contains("15 dias"))
    }
}
