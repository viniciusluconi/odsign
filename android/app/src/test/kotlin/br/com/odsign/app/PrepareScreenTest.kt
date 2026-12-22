package br.com.odsign.app

import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import br.com.odsign.core.api.NetworkException
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** Enviar documento (Preparar) com o servidor falso, que demora, cai e guarda o que recebeu. */
class PrepareScreenTest : ScreenTest() {
    /** Sem a resposta do servidor, a tela manda conferir em Envelopes, e a nova tentativa leva a mesma chave. */
    @Test
    fun sendWithoutAnAnswerTellsToCheckTheEnvelopes() {
        var lost = true
        val server = TestServer().apply {
            answer = { request, route ->
                if (lost && request.method == "POST" && route == "envelopes") throw NetworkException("tempo esgotado", offline = true, sent = true)
                null
            }
        }
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.startNewEnvelope(pdf("Contrato.pdf")) }
        addRecipient("Ana Souza", email = "ana@x.test")
        tap("send-envelope")
        waitFor("o envelope pode ter saído. Confira em Envelopes antes de enviar de novo")
        tap("discard-envelope")
        waitFor("O envelope pode ter saído na última tentativa")
        compose.onNodeWithText("Cancelar").performClick()
        lost = false
        tap("send-envelope")
        waitFor("Você recebe um aviso a cada assinatura")
        val keys = server.calls("POST envelopes").map { it.header("Idempotency-Key") }
        assertEquals(2, keys.size)
        assertNotNull(keys[0])
        assertEquals("a nova tentativa do mesmo envelope leva a mesma chave", keys[0], keys[1])
    }

    /** No Aceite via WhatsApp, "Enviar outro documento" segue no mesmo modo, com a foto do documento quando pedida. */
    @Test
    fun sendAnotherKeepsTheWhatsAppMode() {
        val server = TestServer()
        val app = launch(server, picked = "Termo 2.pdf")
        waitFor("Visão geral")
        compose.runOnIdle { app.startNewEnvelope(pdf("Termo 1.pdf"), whatsapp = true) }
        fun fillAndSend(name: String, phone: String) {
            addRecipient(name, phone = phone) { compose.onNodeWithText("CPF e foto do documento").performClick() }
            tap("send-envelope")
            waitFor("Você recebe um aviso a cada assinatura")
        }
        fillAndSend("Ana Souza", "11987654321")
        compose.onNodeWithText("Enviar outro documento").performClick()
        waitFor("aceita ali mesmo, com o CPF")
        compose.onNodeWithTag("add-document").performScrollTo().performClick()
        tap("pick-file")
        waitFor("Termo 2.pdf")
        fillAndSend("Bruno Lima", "11912345678")

        val sent = server.calls("POST envelopes").map { formFields(it.body!!.toString(Charsets.UTF_8)) }
        assertEquals(2, sent.size)
        for (fields in sent) {
            assertTrue("$fields", "mode=whatsapp" in fields)
            assertTrue("$fields", "recipients[0][auth_methods][0]=whatsapp_sign" in fields)
            assertTrue("$fields", "recipients[0][auth_methods][1]=document" in fields)
        }
        assertTrue("o segundo envio é outro envelope", sent[1].contains("recipients[0][name]=Bruno Lima"))
    }
}
