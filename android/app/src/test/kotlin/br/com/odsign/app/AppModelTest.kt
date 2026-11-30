package br.com.odsign.app

import br.com.odsign.core.api.HttpRequest
import br.com.odsign.core.api.HttpResponse
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.auth.DeepLink
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.SessionResponse
import br.com.odsign.core.models.UploadFile
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.net.URI

/** Estado do app com o servidor falso: sessão, login com PKCE, links que abrem uma tela, o arquivo recebido e o bloqueio. */
@OptIn(ExperimentalCoroutinesApi::class)
class AppModelTest {
    @Test
    fun demoSessionStartsSignedIn() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals("Carla Dias", app.me?.user?.name)
        assertEquals(3, app.summary.unread)
    }

    @Test
    fun appLinkOpensTheEnvelope() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.open(DeepLink.fromUrl("https://app.odsign.com.br/envelopes/0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01")!!)
        assertEquals(AppTab.ENVELOPES, app.selectedTab)
        assertEquals(listOf(Route.Envelope("0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01")), app.stacks.getValue(AppTab.ENVELOPES).toList())

        app.open(DeepLink.Notifications)
        assertEquals(AppTab.NOTIFICATIONS, app.selectedTab)
    }

    @Test
    fun linkBeforeLoginWaitsForTheSession() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope, mock = false)
        app.open(DeepLink.Notifications)
        assertEquals("sem sessão, o link espera o login", AppTab.HOME, app.selectedTab)
    }

    @Test
    fun receivedFileStartsANewEnvelope() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.receivedFile(UploadFile(filename = "Contrato recebido.pdf", mimeType = "application/pdf", data = SampleData.pdf, pages = 1))
        assertEquals("Contrato recebido.pdf", app.newEnvelope?.file?.filename)
        assertEquals(1, app.newEnvelope?.file?.pages)
        app.receivedFile(null)
        assertTrue(app.toast!!.isError)
    }

    @Test
    fun showEnvelopesKeepsTheFilterAndBackReturns() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.showEnvelopes(EnvelopeFilter.COMPLETED)
        assertEquals(AppTab.ENVELOPES, app.selectedTab)
        assertEquals(EnvelopeFilter.COMPLETED, app.envelopesFilter)
        app.push(Route.Envelope("x"))
        assertTrue(app.back())
        assertTrue(app.stacks.getValue(AppTab.ENVELOPES).isEmpty())
        assertTrue("da aba volta ao Início", app.back())
        assertEquals(AppTab.HOME, app.selectedTab)
        assertFalse("no Início, o voltar fecha o app", app.back())
    }

    @Test
    fun sendTabOpensTheSendScreenOnTop() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.select(AppTab.NOTIFICATIONS)
        app.select(AppTab.SEND)
        assertEquals(AppTab.NOTIFICATIONS, app.selectedTab)
        assertNotNull(app.newEnvelope)
    }

    /** Servidor do login: guarda o corpo da troca e responde com o token e a pessoa. */
    private class LoginServer : HttpTransport {
        var exchange: String? = null
        val devices = mutableListOf<String>()
        override suspend fun send(request: HttpRequest): HttpResponse = when {
            request.path.endsWith("/sessions") -> {
                exchange = request.body!!.toString(Charsets.UTF_8)
                HttpResponse(201, JsonCoding.json.encodeToString(SessionResponse.serializer(), SessionResponse("ods_token_novo", SampleData.me)).toByteArray())
            }
            request.path.endsWith("/device") -> {
                devices += request.body!!.toString(Charsets.UTF_8)
                HttpResponse(200, """{"data":{"push_enabled":true,"push_registered":true}}""".toByteArray())
            }
            else -> HttpResponse(404, """{"message":"x"}""".toByteArray())
        }
    }

    @Test
    fun signInWithPkceStoresTheDeviceTokenAndRegistersPush() = runTest(UnconfinedTestDispatcher()) {
        val server = LoginServer()
        val tokens = MemoryTokens()
        val prefs = MemoryPreferences()
        val platform = FakePlatform()
        val app = model(backgroundScope, mock = false, transport = server, tokens = tokens, prefs = prefs, platform = platform)
        app.start()
        assertEquals(SessionState.SignedOut, app.state)

        val url = URI(app.beginSignIn()!!)
        assertEquals("/app/entrar", url.path)
        assertTrue(url.rawQuery.contains("method=S256"))
        assertTrue(url.rawQuery.contains("aparelho=Pixel%20de%20Carla"))
        assertTrue(app.signingIn)
        val verifier = prefs.string(AppModel.VERIFIER_KEY)!!

        app.completeSignIn("odsign://entrar?code=${"aB3".repeat(16)}")
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals("ods_token_novo", tokens.token)
        assertFalse(app.signingIn)
        assertNull("o verificador é de uso único", prefs.string(AppModel.VERIFIER_KEY))
        assertTrue(server.exchange!!.contains("\"code_verifier\":\"$verifier\""))
        assertTrue(server.exchange!!.contains("\"platform\":\"android\""))
        assertEquals(listOf("token-fcm"), platform.pushTokens)
        assertTrue(server.devices.any { it.contains("\"push_token\":\"token-fcm\"") && it.contains("\"platform\":\"android\"") })
    }

    @Test
    fun refusedLoginShowsTheNeutralMessage() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope, mock = false, transport = LoginServer())
        app.start()
        app.beginSignIn()
        app.completeSignIn("odsign://entrar?erro=conta")
        assertEquals(SessionState.SignedOut, app.state)
        assertTrue(app.loginError!!.contains("usuários das contas do ODSign"))
        assertFalse(app.signingIn)
    }

    @Test
    fun revokedTokenGoesBackToTheLogin() = runTest(UnconfinedTestDispatcher()) {
        val platform = FakePlatform()
        val tokens = MemoryTokens("revogado")
        val app = model(backgroundScope, mock = false, transport = { HttpResponse(401, "{}".toByteArray()) }, tokens = tokens, platform = platform)
        app.start()
        assertEquals(SessionState.SignedOut, app.state)
        assertNull(tokens.token)
        assertEquals(1, platform.cleared)
    }

    @Test
    fun suspendedAccountKeepsTheDeviceConnected() = runTest(UnconfinedTestDispatcher()) {
        val tokens = MemoryTokens("ativo")
        val app = model(backgroundScope, mock = false, transport = { HttpResponse(403, """{"message":"Acesso suspenso.","code":"inactive"}""".toByteArray()) }, tokens = tokens)
        app.start()
        assertEquals(SessionState.Inactive("Acesso suspenso."), app.state)
        assertEquals("ativo", tokens.token)
    }

    @Test
    fun lockAfterThirtySecondsAway() = runTest(UnconfinedTestDispatcher()) {
        var now = 1_000_000L
        val prefs = MemoryPreferences().apply { set(AppModel.LOCK_KEY, true) }
        val app = model(backgroundScope, mock = false, transport = { HttpResponse(200, JsonCoding.json.encodeToString(br.com.odsign.core.models.DataEnvelope.serializer(br.com.odsign.core.models.Me.serializer()), br.com.odsign.core.models.DataEnvelope(SampleData.me)).toByteArray()) }, tokens = MemoryTokens("t"), prefs = prefs, clock = { now })
        app.start()
        assertTrue("abre bloqueado com o bloqueio ligado", app.isLocked)
        app.unlocked()
        app.onBackground()
        now += 10_000
        app.onForeground()
        assertFalse(app.isLocked)
        app.onBackground()
        now += 31_000
        app.onForeground()
        assertTrue(app.isLocked)
    }

    @Test
    fun personWhoCannotSendGetsTheMessage() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.me = SampleData.me.copy(user = SampleData.me.user.copy(canSend = false))
        app.startNewEnvelope()
        assertNull(app.newEnvelope)
        assertTrue(app.toast!!.message.contains("administrador"))
    }
}
