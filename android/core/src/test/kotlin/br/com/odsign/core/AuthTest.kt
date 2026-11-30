package br.com.odsign.core

import br.com.odsign.core.auth.AppLogin
import br.com.odsign.core.auth.DeepLink
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** Textos das recusas do login e os links que abrem uma tela do app. */
class AuthTest {
    @Test
    fun refusalMessagesNeverOfferAPlan() {
        assertTrue(AppLogin.refusalMessage("conta").contains("usuários das contas do ODSign"))
        assertTrue(AppLogin.refusalMessage("bloqueado").contains("bloqueado"))
        assertTrue(AppLogin.refusalMessage("refused").contains("Não foi possível entrar"))
        for (code in listOf("conta", "bloqueado", "suspensa", "plano", "celular", "refused")) {
            assertFalse(AppLogin.refusalMessage(code).lowercase().contains("contrat"))
            assertFalse(AppLogin.refusalMessage(code).lowercase().contains("plano"))
        }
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
