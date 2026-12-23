package br.com.odsign.app

import androidx.compose.ui.test.assertIsNotEnabled
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextInput
import br.com.odsign.core.api.NetworkException
import br.com.odsign.core.auth.DeepLink
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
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
        // Outro erro na tentativa seguinte não muda isso: a primeira ainda pode ter saído.
        lost = false
        server.offline = true
        tap("send-envelope")
        waitFor("Sem conexão com a internet")
        tap("discard-envelope")
        waitFor("O envelope pode ter saído na última tentativa")
        compose.onNodeWithText("Cancelar").performClick()
        server.offline = false
        tap("send-envelope")
        waitFor("Você recebe um aviso a cada assinatura")
        val keys = server.calls("POST envelopes").map { it.header("Idempotency-Key") }.filterIndexed { i, _ -> i != 1 }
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

    private fun prepareAndSend(server: TestServer, latency: Long): AppModel {
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.startNewEnvelope(pdf("Contrato.pdf")) }
        addRecipient("Ana Souza", email = "ana@x.test")
        server.latency = latency
        compose.onNodeWithTag("send-envelope").performClick()
        waitUntil { server.calls("POST envelopes").isNotEmpty() }
        return app
    }

    /** Com o envio em curso, não dá para descartar nem mudar o envelope: o que está na tela é o que está saindo. */
    @Test
    fun nothingCanBeDiscardedOrChangedWhileSending() {
        val server = TestServer()
        val app = prepareAndSend(server, latency = 3_000)
        compose.onNodeWithTag("discard-envelope").assertIsNotEnabled()
        compose.onNodeWithTag("focus-close").assertIsNotEnabled()
        pressBack()
        compose.onNodeWithText("Ana Souza").performClick()
        compose.waitForIdle()
        assertFalse(has("Descartar este envelope?"))
        assertFalse("o destinatário não abre", hasTag("recipient-name"))
        assertNotNull(app.newEnvelope)
        compose.runOnIdle { app.newEnvelope!!.model.remove(app.newEnvelope!!.model.draft.recipients.first().id) }
        assertEquals(1, app.newEnvelope!!.model.draft.recipients.size)
        waitFor("Você recebe um aviso a cada assinatura")
    }

    /** Um aviso tocado com o envelope em montagem: a tela pergunta antes de descartar. */
    @Test
    fun notificationTappedWithAnOpenEnvelopeAsksFirst() {
        val app = launch(TestServer())
        waitFor("Visão geral")
        compose.runOnIdle { app.startNewEnvelope(pdf("Contrato.pdf")) }
        addRecipient("Ana Souza", email = "ana@x.test")
        val link = DeepLink.Envelope("0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01")
        compose.runOnIdle { app.open(link) }
        waitFor("Descartar este envelope?")
        compose.onNodeWithText("Cancelar").performClick()
        compose.waitForIdle()
        assertTrue("o envelope continua na tela", has("Contrato.pdf") && has("Ana Souza"))
        compose.runOnIdle { app.open(link) }
        waitFor("Descartar e abrir")
        compose.onNodeWithTag("dialog-confirm").performClick()
        waitForTag("envelope")
        assertFalse(has("Contrato.pdf"))
    }

    /** Se Preparar fechar no meio do envio, o envio termina e a pessoa fica sabendo. */
    @Test
    fun sendThatFinishesWithTheScreenClosedTellsThePerson() {
        val app = prepareAndSend(TestServer(), latency = 1_000)
        compose.runOnIdle { app.newEnvelope = null }
        waitUntil { app.toast != null }
        assertEquals("Envelope enviado.", app.toast?.message)
        assertEquals(1, app.sentCount)
    }

    /** Ver envelope com outro documento esperando: abre o envelope que saiu, sem perguntar se descarta nada, e o documento depois. */
    @Test
    fun theEnvelopeJustSentOpensBeforeTheFileThatWaits() {
        val server = TestServer()
        val post = java.util.concurrent.CountDownLatch(1)
        val summary = java.util.concurrent.CountDownLatch(1)
        var sent = false
        server.answer = { request, route ->
            if (request.method == "POST" && route == "envelopes") {
                post.await()
                sent = true
            }
            if (sent && request.method == "GET" && route == "notifications/summary") summary.await()
            null
        }
        val app = prepareAndSend(server, latency = 0)
        compose.runOnIdle { app.receivedFile(pdf("Contrato do Bruno.pdf")) }
        waitFor("“Contrato do Bruno.pdf” abre depois deste envelope.")
        post.countDown()
        waitForTag("open-sent")
        // O aviso de baixo cobre o botão enquanto dura.
        waitUntil { app.toast == null }
        tap("open-sent")
        waitFor("Contrato do Bruno.pdf")
        assertFalse(has("Descartar este envelope?"))
        assertEquals(null, app.linkToConfirm)
        assertTrue("${app.stack.toList()}", app.stack.single() is Route.Envelope)
        summary.countDown()
    }

    /** Na confirmação, os contadores ainda atualizam, mas o envio já terminou: o que chega de fora abre na hora. */
    @Test
    fun theConfirmationIsNotStillSending() {
        val server = TestServer()
        val held = java.util.concurrent.CountDownLatch(1)
        server.answer = { request, route ->
            if (server.calls("POST envelopes").isNotEmpty() && request.method == "GET" && route == "notifications/summary") held.await()
            null
        }
        val app = prepareAndSend(server, latency = 0)
        waitFor("Você recebe um aviso a cada assinatura")
        assertFalse(app.newEnvelope!!.model.sending)
        held.countDown()
    }

    /** Ao digitar o nome, os contatos da conta: escolher um preenche a pessoa toda; seguir para o e-mail fecha a lista. */
    @Test
    fun accountContactsAreSuggestedWhileTypingTheName() {
        val server = TestServer()
        server.answer = { request, route ->
            if (route == "contacts" && request.query["suggest"] == "1") {
                TestServer.json("""{"data":[{"id":1,"name":"Adriana Sá"},{"id":2,"name":"Ana Souza","phone":"5511987654300","company":"Vértice"}],"meta":{"page":1,"per_page":30,"total":2,"last_page":1}}""")
            } else {
                null
            }
        }
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.startNewEnvelope(pdf("Contrato.pdf")) }
        waitForTag("add-recipient")
        compose.onNodeWithTag("add-recipient").performScrollTo().performClick()
        waitForTag("recipient-name")
        compose.onNodeWithTag("recipient-name").performTextInput("an")
        waitForTag("suggestion-1")
        assertEquals("an", server.calls("GET contacts").last().query["q"])
        compose.onNodeWithTag("suggestion-2").performClick()
        waitUntil { !hasTag("suggestion-2") }
        assertTrue(has("(11) 98765-4300"))
        live(500)
        assertFalse("o nome escolhido não abre a lista de novo", hasTag("suggestion-2"))
        compose.onNodeWithTag("save-recipient").performClick()
        waitUntil { !hasTag("recipient-name") }
        assertEquals("Ana Souza", app.newEnvelope!!.model.draft.recipients.single().name)

        compose.onNodeWithTag("add-recipient").performScrollTo().performClick()
        waitForTag("recipient-name")
        compose.onNodeWithTag("recipient-name").performTextInput("Ana Nova")
        compose.onNodeWithTag("recipient-phone").performScrollTo().performTextInput("11")
        live(500)
        assertFalse(hasTag("suggestion-1"))
    }
}
