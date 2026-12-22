package br.com.odsign.app

import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import br.com.odsign.core.api.NetworkException
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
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
}
