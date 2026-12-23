package br.com.odsign.core

import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.api.HttpRequest
import br.com.odsign.core.api.HttpResponse
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.api.NetworkException
import br.com.odsign.core.api.SendKey
import br.com.odsign.core.domain.AuthMethod
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.EnvelopeFile
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.RecipientKind
import br.com.odsign.core.mock.MockStore
import br.com.odsign.core.mock.MockTransport
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.AuthResult
import br.com.odsign.core.models.DeviceUpdate
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.EnvelopeDraft
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.NotificationAction
import br.com.odsign.core.models.NotificationFilter
import br.com.odsign.core.models.SignupProgress
import br.com.odsign.core.models.SignupStarted
import br.com.odsign.core.models.UploadFile
import kotlinx.coroutines.test.runTest
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotEquals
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

        val login = RecordingTransport(200, signedIn("ods_x"))
        val result = ApiClient(base, login) { null }.login("carla@odsign.com.br", "segredo", DeviceUpdate(platform = "android", name = "Pixel", appVersion = "1.0 (1)"))
        assertEquals("ods_x", (result as AuthResult.SignedIn).session.token)
        assertEquals("https://app.odsign.com.br/api/app/auth/login", login.requests.first().url)
        assertNull("o login não leva token", login.requests.first().header("Authorization"))
        val json = JsonCoding.json.parseToJsonElement(login.requests.first().body!!.toString(Charsets.UTF_8)).jsonObject
        assertEquals("carla@odsign.com.br", json["email"]!!.jsonPrimitive.content)
        assertEquals("segredo", json["password"]!!.jsonPrimitive.content)
        val device = json["device"] as JsonObject
        assertEquals("1.0 (1)", device["app_version"]!!.jsonPrimitive.content)
        assertEquals("android", device["platform"]!!.jsonPrimitive.content)
        assertFalse("o que é nulo não vai", device.containsKey("push_token"))
    }

    private fun signedIn(token: String) =
        """{"status":"signed_in","token":"$token","data":${JsonCoding.json.encodeToString(Me.serializer(), SampleData.me)}}"""

    @Test
    fun authOptions() = runTest {
        val transport = RecordingTransport(
            body = """{"data":{"signup":true,"password_reset":true,"google":{"client_id":"000-abc.apps.googleusercontent.com"},"apple":false,"terms_url":"https://odsign.com.br/termos","privacy_url":"https://odsign.com.br/privacidade","password_min":8}}""",
        )
        val options = ApiClient(base, transport) { null }.authOptions("android")
        assertEquals("https://app.odsign.com.br/api/app/auth/options?platform=android", transport.requests.first().url)
        assertTrue(options.signup)
        assertEquals("000-abc.apps.googleusercontent.com", options.google?.clientId)
        assertEquals("https://odsign.com.br/termos", options.termsUrl)
        assertEquals(8, options.passwordMin)

        val off = ApiClient(base, RecordingTransport(body = """{"data":{"signup":false,"google":null,"apple":false,"password_min":6}}""")) { null }.authOptions("android")
        assertNull(off.google)
        assertFalse(off.signup)
        assertTrue("sem o campo, a senha nova continua", off.passwordReset)
    }

    @Test
    fun googleStatuses() = runTest {
        val device = DeviceUpdate(platform = "android")
        val confirm = RecordingTransport(body = """{"status":"confirm","email":"ana@empresa.com","message":"Digite a senha da conta."}""")
        assertEquals(
            AuthResult.Confirm("ana@empresa.com", "Digite a senha da conta."),
            ApiClient(base, confirm) { null }.google("id-token", null, device),
        )
        val body = JsonCoding.json.parseToJsonElement(confirm.requests.first().body!!.toString(Charsets.UTF_8)).jsonObject
        assertEquals("id-token", body["id_token"]!!.jsonPrimitive.content)
        assertFalse("sem senha, o campo não vai", body.containsKey("password"))

        val signup = RecordingTransport(body = """{"status":"signup","identity":"opaco","email":"ana@gmail.com","first_name":"Ana","last_name":"Souza"}""")
        assertEquals(AuthResult.Signup("opaco", "ana@gmail.com", "Ana", "Souza"), ApiClient(base, signup) { null }.google("t", "s", device))
        assertEquals("s", JsonCoding.json.parseToJsonElement(signup.requests.first().body!!.toString(Charsets.UTF_8)).jsonObject["password"]!!.jsonPrimitive.content)

        val signedIn = ApiClient(base, RecordingTransport(body = signedIn("ods_g"))) { null }.google("t", null, device)
        assertEquals("Carla Dias", (signedIn as AuthResult.SignedIn).session.data.user.name)

        try {
            ApiClient(base, RecordingTransport(body = """{"status":"outro"}""")) { null }.google("t", null, device)
            fail("esperava erro")
        } catch (error: ApiError) {
            assertTrue(error is ApiError.Decoding)
        }
    }

    @Test
    fun passwordAndSignupBodies() = runTest {
        val device = DeviceUpdate(platform = "android")
        val code = RecordingTransport(body = """{"message":"Se houver uma conta, enviamos o código.","ttl":10,"resend_in":60}""")
        val sent = ApiClient(base, code) { null }.passwordCode("ana@empresa.com")
        assertEquals(60, sent.resendIn)
        assertEquals(10, sent.ttl)
        assertEquals("https://app.odsign.com.br/api/app/auth/password/code", code.requests.first().url)

        val reset = RecordingTransport(body = signedIn("ods_r"))
        ApiClient(base, reset) { null }.passwordReset("ana@empresa.com", "123456", "nova-senha", device)
        val resetBody = JsonCoding.json.parseToJsonElement(reset.requests.first().body!!.toString(Charsets.UTF_8)).jsonObject
        assertEquals("123456", resetBody["code"]!!.jsonPrimitive.content)
        assertEquals("android", (resetBody["device"] as JsonObject)["platform"]!!.jsonPrimitive.content)

        val start = RecordingTransport(body = """{"signup":"cad-1","email":"ana@empresa.com","identity":true}""")
        val started = ApiClient(base, start) { null }.signup("ana@empresa.com", "opaco")
        assertEquals(SignupStarted("cad-1", "ana@empresa.com", true), started)
        val startBody = JsonCoding.json.parseToJsonElement(start.requests.first().body!!.toString(Charsets.UTF_8)).jsonObject
        assertEquals("opaco", startBody["identity"]!!.jsonPrimitive.content)

        val details = RecordingTransport(body = """{"message":"Código enviado para ana@empresa.com.","masked":"ana@empresa.com","ttl":10,"resend_in":60}""")
        val progress = ApiClient(base, details) { null }.signupDetails("cad-1", "Ana", "Souza", null, null, device) as SignupProgress.Code
        assertEquals("ana@empresa.com", progress.sent.masked)
        val detailsBody = JsonCoding.json.parseToJsonElement(details.requests.first().body!!.toString(Charsets.UTF_8)).jsonObject
        assertEquals("Ana", detailsBody["first_name"]!!.jsonPrimitive.content)
        assertEquals("Souza", detailsBody["last_name"]!!.jsonPrimitive.content)
        assertFalse(detailsBody.containsKey("company"))
        assertFalse(detailsBody.containsKey("password"))

        assertFalse("o cadastro não tem celular", detailsBody.containsKey("phone"))
        assertEquals("android", (detailsBody["device"] as JsonObject)["platform"]!!.jsonPrimitive.content)
        // Pelo Google, a conta já nasce com os dados.
        val google = ApiClient(base, RecordingTransport(body = signedIn("ods_d"))) { null }.signupDetails("cad-1", "Ana", "Souza", null, null, device)
        assertEquals("ods_d", (google as SignupProgress.SignedIn).result.session.token)

        val verify = RecordingTransport(body = signedIn("ods_v"))
        assertTrue(ApiClient(base, verify) { null }.signupVerify("cad-1", "123456", device) is AuthResult.SignedIn)
        assertEquals("https://app.odsign.com.br/api/app/signup/verify", verify.requests.first().url)
    }

    @Test
    fun authErrorsKeepTheCode() = runTest {
        val device = DeviceUpdate(platform = "android")
        val exists = ApiClient(base, RecordingTransport(422, """{"message":"Já existe uma conta.","code":"exists","errors":{"email":["Já existe uma conta com este e-mail."]}}""")) { null }
        try {
            exists.signup("ana@empresa.com")
            fail("esperava erro")
        } catch (error: ApiError.Validation) {
            assertEquals("exists", error.code)
            assertEquals("Já existe uma conta com este e-mail.", error.message)
            assertEquals(listOf("Já existe uma conta com este e-mail."), error.errors("email"))
        }
        val expired = ApiClient(base, RecordingTransport(422, """{"message":"O Google expirou.","code":"identity_expired","errors":{"password":["Crie uma senha."]}}""")) { null }
        try {
            expired.signupVerify("cad-1", "123456", device)
            fail("esperava erro")
        } catch (error: ApiError.Validation) {
            assertEquals("identity_expired", error.code)
            assertEquals(listOf("Crie uma senha."), error.errors("password"))
        }
        val wrong = ApiClient(base, RecordingTransport(422, """{"message":"E-mail ou senha incorretos.","errors":{"email":["E-mail ou senha incorretos."]}}""")) { null }
        try {
            wrong.login("a@b.com", "x", device)
            fail("esperava erro")
        } catch (error: ApiError.Validation) {
            assertNull(error.code)
            assertEquals("E-mail ou senha incorretos.", error.message)
        }
        val refused = ApiClient(base, RecordingTransport(403, """{"message":"Este usuário está bloqueado.","code":"bloqueado"}""")) { null }
        try {
            refused.login("a@b.com", "x", device)
            fail("esperava erro")
        } catch (error: ApiError.Forbidden) {
            assertEquals("bloqueado", error.code)
            assertEquals("o texto do servidor vale", "Este usuário está bloqueado.", error.message)
        }
        val bare = ApiClient(base, RecordingTransport(403, """{"code":"conta"}""")) { null }
        try {
            bare.login("a@b.com", "x", device)
            fail("esperava erro")
        } catch (error: ApiError.Forbidden) {
            assertTrue("sem o texto do servidor, o do app", error.message.contains("usuários das contas do ODSign"))
        }
        val limited = ApiClient(base, RecordingTransport(429, """{"message":"Muitas tentativas. Tente de novo em instantes."}""")) { null }
        try {
            limited.passwordCode("a@b.com")
            fail("esperava erro")
        } catch (error: ApiError.RateLimited) {
            assertEquals("Muitas tentativas. Tente de novo em instantes.", error.message)
        }
    }

    @Test
    fun mockServerAuth() = runTest {
        val client = ApiClient(base, MockTransport()) { null }
        val device = DeviceUpdate(platform = "android")
        assertEquals("000000000000-exemplo.apps.googleusercontent.com", client.authOptions("android").google?.clientId)
        assertTrue(client.login("carla@odsign.com.br", "segredo", device) is AuthResult.SignedIn)
        assertTrue(client.google("token-novo", null, device) is AuthResult.Signup)
        assertTrue(client.google("token-existente", null, device) is AuthResult.Confirm)
        val started = client.signup("ana@empresa.com.br")
        client.signupDetails(started.signup, "Ana", "Souza", null, "segredo", device)
        assertTrue(client.signupVerify(started.signup, MockStore.CODE, device) is AuthResult.SignedIn)
        try {
            client.signupResend("outro")
            fail("esperava erro")
        } catch (error: ApiError.Validation) {
            assertEquals("expired", error.code)
        }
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

    /** 413: a recusa vem antes do app, em HTML ou com um texto que não é para a pessoa. */
    @Test
    fun requestTooLargeSaysWhatToDo() = runTest {
        for (body in listOf("<html><h1>413 Request Entity Too Large</h1></html>", """{"message":"The POST data is too large."}""")) {
            val client = ApiClient(base, RecordingTransport(413, body)) { "t" }
            val error = runCatching { client.createEnvelope(EnvelopeDraft()) }.exceptionOrNull() as ApiError
            assertEquals("Os documentos passam do tamanho aceito num envio. Escolha arquivos menores ou envie menos arquivos por vez.", error.sendingMessage)
        }
    }

    /** O envio espera 3 minutos em qualquer tamanho (o Word pequeno também é convertido); o resto, 30 segundos. */
    @Test
    fun sendsWaitLongerThanTheOtherRequests() = runTest {
        val transport = RecordingTransport(status = 422)
        val client = ApiClient(base, transport) { "t" }
        runCatching { client.createEnvelope(EnvelopeDraft(files = listOf(UploadFile(filename = "a.docx", mimeType = "", data = ByteArray(10))))) }
        runCatching { client.useTemplate("m1", emptyList()) }
        runCatching { client.sendDraft("e1") }
        runCatching { client.resend("e1") }
        assertEquals(listOf(180_000, 180_000, 180_000, 30_000), transport.requests.map { it.timeoutMillis })
    }

    /** A nova tentativa do mesmo envelope leva a mesma chave; mudou alguma coisa, é outro envio. */
    @Test
    fun sendKeyIsTheSameWhileTheEnvelopeDoesNotChange() = runTest {
        val key = SendKey<EnvelopeDraft>()
        val draft = EnvelopeDraft(subject = "Contrato", files = listOf(UploadFile(filename = "a.pdf", mimeType = "application/pdf", data = ByteArray(10))))
        val first = key.of(draft)
        assertEquals(first, key.of(draft.copy()))
        val changed = key.of(draft.copy(recipients = listOf(DraftRecipient(name = "Ana"))))
        assertNotEquals(first, changed)
        assertNotEquals("voltou ao que era, mas é outro envio", first, key.of(draft))
        assertNotEquals("outro envelope igual, outra chave", first, SendKey<EnvelopeDraft>().of(draft))

        val transport = RecordingTransport(status = 422)
        val client = ApiClient(base, transport) { "t" }
        runCatching { client.createEnvelope(draft, first) }
        runCatching { client.useTemplate("m1", emptyList(), key = changed) }
        runCatching { client.createEnvelope(draft) }
        assertEquals(listOf(first, changed, null), transport.requests.map { it.header("Idempotency-Key") })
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
