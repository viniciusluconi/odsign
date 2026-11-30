package br.com.odsign.core

import br.com.odsign.core.auth.AppLogin
import br.com.odsign.core.auth.DeepLink
import br.com.odsign.core.auth.Pkce
import br.com.odsign.core.auth.Sha256
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.net.URI
import java.net.URLDecoder

/** Login do app: PKCE igual ao do servidor (AppLogins::challengeFor), endereços e a volta por odsign://. */
class AuthTest {
    @Test
    fun sha256() {
        assertEquals("ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad", Sha256.hex("abc".toByteArray()))
        assertEquals("e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855", Sha256.hex(ByteArray(0)))
        assertEquals("41edece42d63e8d9bf515a9ba6932e1c20cbc9f5a5d134645adb5db1b9737ea3", Sha256.hex("a".repeat(1000).toByteArray()))
    }

    @Test
    fun challengeMatchesTheRfcAndTheServer() {
        assertEquals("E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM", Pkce.challenge("dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk"))
        assertEquals("pJ4qtrKnaRmtkC4jIiyPLJtPHoC7Q35PYWHWxbRNSCM", Pkce.challenge("odsign-verificador-de-teste-com-64-caracteres-0123456789-abcdef"))
    }

    @Test
    fun randomVerifierFollowsTheRules() {
        val pkce = Pkce.random()
        assertEquals(64, pkce.verifier.length)
        assertTrue(pkce.verifier.all { it in Pkce.UNRESERVED })
        assertEquals(43, pkce.challenge.length)
        assertNotEquals(Pkce.random().verifier, pkce.verifier)
    }

    @Test
    fun startUrl() {
        val pkce = Pkce("dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk")
        val uri = URI(AppLogin.startUrl("https://app.odsign.com.br", pkce, "Pixel de Carla"))
        assertEquals("/app/entrar", uri.path)
        val query = uri.rawQuery.split("&").associate { it.substringBefore("=") to URLDecoder.decode(it.substringAfter("="), Charsets.UTF_8) }
        assertEquals("E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM", query["challenge"])
        assertEquals("S256", query["method"])
        assertEquals("Pixel de Carla", query["aparelho"])
        assertEquals("android", query["plataforma"])
    }

    @Test
    fun callback() {
        val code = "aB3".repeat(16)
        assertEquals(AppLogin.Callback.Code(code), AppLogin.parse("odsign://entrar?code=$code"))
        assertEquals(AppLogin.Callback.Refused("plano"), AppLogin.parse("odsign://entrar?erro=plano"))
        assertEquals(AppLogin.Callback.Invalid, AppLogin.parse("odsign://entrar?code=curto"))
        assertEquals(AppLogin.Callback.Invalid, AppLogin.parse("https://app.odsign.com.br/entrar?code=$code"))
        assertFalse(AppLogin.refusalMessage("plano").lowercase().contains("contrat"))
    }

    @Test
    fun deepLinks() {
        val id = "0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01"
        assertEquals(DeepLink.Envelope(id), DeepLink.fromUrl("https://app.odsign.com.br/envelopes/$id"))
        assertEquals(DeepLink.Envelope(id), DeepLink.fromUrl("https://app.odsign.com.br/envelopes/${id.uppercase()}?x=1"))
        assertNull(DeepLink.fromUrl("https://app.odsign.com.br/envelopes/$id/baixar/signed"))
        assertNull(DeepLink.fromUrl("https://app.odsign.com.br/envelopes/123"))
        assertEquals(DeepLink.Notifications, DeepLink.fromUrl("https://app.odsign.com.br/notificacoes"))
        assertEquals(DeepLink.Envelope(id), DeepLink.fromPush(mapOf("envelope_id" to id, "type" to "envelope.signed")))
        assertEquals(DeepLink.Notifications, DeepLink.fromPush(mapOf("type" to "envelope.signed")))
    }
}
