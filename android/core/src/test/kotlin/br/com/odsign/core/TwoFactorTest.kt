package br.com.odsign.core

import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.auth.TwoFactorFlow
import br.com.odsign.core.auth.TwoFactorMode
import br.com.odsign.core.mock.MockStore
import br.com.odsign.core.mock.MockTransport
import br.com.odsign.core.models.AuthResult
import br.com.odsign.core.models.DeviceUpdate
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.TwoFactorChallenge
import kotlinx.coroutines.test.runTest
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assert.fail
import org.junit.Test
import java.io.File

/** Verificação em duas etapas no login dos apps (docs/modulos/app-login.md, seção "Verificação em duas etapas"). */
class TwoFactorTest {
    private val base = "https://app.odsign.com.br"
    private val device = DeviceUpdate(platform = "android", name = "Pixel", appVersion = "1.0 (1)")

    private fun fixture(name: String): String = File(System.getProperty("odsign.fixtures"), "$name.json").readText()

    @Test
    fun theFixtureBecomesAChallenge() {
        val error = ApiClient.error(403, fixture("auth-two-factor").toByteArray()) as ApiError.TwoFactorRequired
        assertTrue(error.challenge.challenge.isNotEmpty())
        assertEquals(600, error.challenge.expiresIn)
    }

    @Test
    fun everyLoginReturnsTheChallenge() = runTest {
        val body = """{"message":"Atualize o app.","code":"two_factor","challenge":"abc","expires_in":600,"method":"totp"}"""
        val client = ApiClient(base, RecordingTransport(403, body)) { null }
        for (result in listOf(
            client.login("carla@odsign.com.br", "segredo", device),
            client.google("token", null, device),
            client.google("token", "senha", device),
            client.passwordReset("carla@odsign.com.br", "123456", "segredo", device),
        )) {
            val challenge = (result as AuthResult.TwoFactor).challenge
            assertEquals("abc", challenge.challenge)
        }
    }

    @Test
    fun aChallengeWithoutTheTokenShowsTheServerMessage() {
        val error = ApiClient.error(403, """{"message":"Atualize o app.","code":"two_factor"}""".toByteArray())
        assertEquals(ApiError.Forbidden("Atualize o app.", "two_factor"), error)
    }

    @Test
    fun codeRequest() = runTest {
        val code = RecordingTransport(200, """{"status":"signed_in","token":"ods_x","data":${JsonCoding.json.encodeToString(br.com.odsign.core.models.Me.serializer(), br.com.odsign.core.mock.SampleData.me)}}""")
        val result = ApiClient(base, code) { null }.twoFactor("abc", "123456", device)
        assertTrue(result is AuthResult.SignedIn)
        assertEquals("https://app.odsign.com.br/api/app/auth/two-factor", code.requests.first().url)
        val json = JsonCoding.json.parseToJsonElement(code.requests.first().body!!.toString(Charsets.UTF_8)).jsonObject
        assertEquals("123456", json["code"]?.jsonPrimitive?.content)
        assertEquals("android", json["device"]?.jsonObject?.get("platform")?.jsonPrimitive?.content)
    }

    @Test
    fun wrongCodeAndExpiredChallenge() = runTest {
        val client = ApiClient(base, MockTransport(MockStore(), latencyMillis = 0)) { null }
        val challenge = (client.login("carla@odsign.com.br", "duas-etapas", device) as AuthResult.TwoFactor).challenge
        try {
            client.twoFactor(challenge.challenge, "000000", device)
            fail("código errado")
        } catch (error: ApiError.Validation) {
            assertTrue(error.errors["code"]!!.isNotEmpty())
        }
        try {
            client.twoFactor("vencido", "123456", device)
            fail("desafio vencido")
        } catch (error: ApiError.Forbidden) {
            assertEquals("refused", error.code)
        }
        assertTrue(client.twoFactor(challenge.challenge, "abcd-efgh", device) is AuthResult.SignedIn)
    }

    @Test
    fun theAuthenticatorChallengeOffersOnlyTheAppAndTheRecoveryCode() {
        val flow = TwoFactorFlow(TwoFactorChallenge("abc"))
        assertEquals(TwoFactorMode.AUTHENTICATOR, flow.primary)
        assertEquals(listOf(TwoFactorMode.RECOVERY), flow.otherWays(TwoFactorMode.AUTHENTICATOR))
        assertEquals(listOf(TwoFactorMode.AUTHENTICATOR), flow.otherWays(TwoFactorMode.RECOVERY))
        assertEquals("Digite o código de 6 dígitos do app autenticador.", flow.message(TwoFactorMode.AUTHENTICATOR))
        assertNull(flow.sendError)
        // Forma desconhecida (de um servidor mais novo): o app autenticador.
        assertEquals(TwoFactorMode.AUTHENTICATOR, TwoFactorFlow(TwoFactorChallenge("abc", method = "outra")).primary)
    }

    @Test
    fun theWhatsAppFixtureOpensInTheWhatsAppWithThePhone() {
        val error = ApiClient.error(403, fixture("auth-two-factor-whatsapp").toByteArray()) as ApiError.TwoFactorRequired
        val flow = TwoFactorFlow(error.challenge)
        assertTrue(error.challenge.whatsapp)
        assertEquals("+55 11 •••••-4321", error.challenge.phone)
        assertEquals(60, error.challenge.resendIn)
        assertNull(flow.sendError)
        assertEquals(TwoFactorMode.WHATSAPP, flow.primary)
        assertEquals(listOf(TwoFactorMode.RECOVERY), flow.otherWays(TwoFactorMode.WHATSAPP))
        assertEquals(listOf(TwoFactorMode.WHATSAPP), flow.otherWays(TwoFactorMode.RECOVERY))
        assertEquals("Enviamos um código de 6 dígitos pelo WhatsApp para +55 11 •••••-4321.", flow.message(TwoFactorMode.WHATSAPP))
        assertEquals("123456", flow.normalize(TwoFactorMode.WHATSAPP, "123 456 7"))
        assertNull(flow.problem(TwoFactorMode.WHATSAPP, "123456"))
        val failed = TwoFactorFlow(TwoFactorChallenge("abc", method = "whatsapp", sendError = "Aguarde 60 s para pedir um novo código."))
        assertEquals("Aguarde 60 s para pedir um novo código.", failed.sendError)
    }

    @Test
    fun resendPostsTheChallengeAndReadsTheFixture() = runTest {
        val transport = RecordingTransport(200, fixture("two-factor-whatsapp-sent"))
        val sent = ApiClient(base, transport) { null }.twoFactorWhatsApp("abc")
        assertEquals(60, sent.resendIn)
        assertEquals("+55 11 •••••-4321", sent.phone)
        assertEquals("https://app.odsign.com.br/api/app/auth/two-factor/whatsapp", transport.requests.first().url)
        val json = JsonCoding.json.parseToJsonElement(transport.requests.first().body!!.toString(Charsets.UTF_8)).jsonObject
        assertEquals("abc", json["challenge"]?.jsonPrimitive?.content)
    }

    @Test
    fun theMockDemonstratesTheWhatsApp() = runTest {
        val client = ApiClient(base, MockTransport(MockStore(), latencyMillis = 0)) { null }
        val challenge = (client.login("carla@odsign.com.br", "duas-etapas-whatsapp", device) as AuthResult.TwoFactor).challenge
        assertTrue(challenge.whatsapp)
        assertEquals(60, client.twoFactorWhatsApp(challenge.challenge).resendIn)
        assertTrue(client.twoFactor(challenge.challenge, "123456", device) is AuthResult.SignedIn)
    }

    @Test
    fun codesAreCheckedBeforeTheServer() {
        val flow = TwoFactorFlow(TwoFactorChallenge("abc"))
        assertEquals("123456", flow.normalize(TwoFactorMode.AUTHENTICATOR, "12 34-567"))
        assertEquals("Informe o código de 6 dígitos.", flow.problem(TwoFactorMode.AUTHENTICATOR, "12345"))
        assertNull(flow.problem(TwoFactorMode.AUTHENTICATOR, "123456"))
        assertEquals("abcd-efgh", flow.normalize(TwoFactorMode.RECOVERY, "abcd-efgh"))
        assertEquals("Informe um código de recuperação.", flow.problem(TwoFactorMode.RECOVERY, "  "))
        assertNull(flow.problem(TwoFactorMode.RECOVERY, "abcd-efgh"))
        assertEquals("abcd-efgh", flow.payload(" abcd-efgh "))
        assertEquals(20, flow.normalize(TwoFactorMode.RECOVERY, "x".repeat(40)).length)
    }
}
