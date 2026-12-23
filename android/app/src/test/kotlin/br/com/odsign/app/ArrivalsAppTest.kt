package br.com.odsign.app

import br.com.odsign.app.ui.home.HomeModel
import br.com.odsign.core.api.HttpRequest
import br.com.odsign.core.api.HttpResponse
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.api.MemoryEndedSessionStore
import br.com.odsign.core.api.NetworkException
import br.com.odsign.core.auth.DeepLink
import br.com.odsign.core.mock.MockTransport
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.UploadFile
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.launch
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertSame
import org.junit.Assert.assertTrue
import org.junit.Test

/** O arquivo compartilhado, o link e o aviso tocado em cada momento do app, a conta que carrega depois e a sessão que cai. */
@OptIn(ExperimentalCoroutinesApi::class)
class ArrivalsAppTest {
    private val link = DeepLink.Envelope("0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01")

    /** Servidor de exemplo com a rede, um portão por caminho e uma resposta trocada na mão. */
    private class Server : HttpTransport {
        var offline = false
        val gates = mutableMapOf<String, CompletableDeferred<Unit>>()
        val answers = mutableMapOf<String, HttpResponse>()
        val calls = mutableListOf<String>()
        private val mock = MockTransport()

        override suspend fun send(request: HttpRequest): HttpResponse {
            val call = "${request.method} ${request.path.substringAfter("/api/app/")}"
            calls += call
            gates[call]?.await()
            if (offline) throw NetworkException("sem rede", offline = true)
            return answers[call] ?: mock.send(request)
        }
    }

    private fun file(name: String) = UploadFile(filename = name, mimeType = "application/pdf", data = SampleData.pdf, pages = 1)

    private fun AppModel.files() = newEnvelope?.model?.draft?.files?.map { it.filename }

    private suspend fun AppModel.enter() {
        auth.email = "carla@odsign.com.br"
        auth.password = "segredo"
        auth.signIn()
    }

    private fun signedInAs(id: Int): HttpResponse {
        val me = SampleData.me.copy(user = SampleData.me.user.copy(id = id))
        return HttpResponse(200, """{"status":"signed_in","token":"ods_outro","data":${JsonCoding.json.encodeToString(Me.serializer(), me)}}""".toByteArray())
    }

    /** Aberto pelo Compartilhar, o app lê o arquivo antes de a conta responder. */
    @Test
    fun sharedFileOnColdStartOpensWhenTheAccountLoads() = runTest(UnconfinedTestDispatcher()) {
        val server = Server().apply { gates["GET me"] = CompletableDeferred() }
        val app = model(backgroundScope, mock = false, transport = server, tokens = MemoryTokens("ods_teste"))
        backgroundScope.launch { app.start() }
        app.receivedFile(file("Contrato do WhatsApp.pdf"))
        app.open(link)
        assertEquals(SessionState.Launching, app.state)
        assertNull("não pede login a quem já entrou", app.toast)
        server.gates["GET me"]!!.complete(Unit)
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals(listOf("Contrato do WhatsApp.pdf"), app.files())
        assertEquals("o link também esperou", listOf<Route>(Route.Envelope(link.id)), app.stack.toList())
    }

    @Test
    fun sharedFileWithoutLoginWaitsForTheSignIn() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope, mock = false, transport = Server())
        app.start()
        app.receivedFile(file("Contrato.pdf"))
        assertEquals("Entre na sua conta para enviar o documento.", app.toast?.message)
        assertNull(app.newEnvelope)
        app.enter()
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals(listOf("Contrato.pdf"), app.files())
    }

    /** Aberto sem rede: a conta carrega quando ela volta, e o que esperava por ela abre. */
    @Test
    fun accountLoadsWhenTheConnectionReturns() = runTest(UnconfinedTestDispatcher()) {
        for (comeBack in listOf<suspend (AppModel) -> Unit>({ HomeModel().load(it) }, { it.onForeground() })) {
            val server = Server().apply { offline = true }
            val app = model(backgroundScope, mock = false, transport = server, tokens = MemoryTokens("ods_teste"))
            app.open(link)
            app.start()
            assertEquals(SessionState.SignedIn, app.state)
            assertNull(app.me)
            assertEquals("a tela abre, com o erro e o Tentar de novo", listOf<Route>(Route.Envelope(link.id)), app.stack.toList())
            app.startNewEnvelope()
            assertTrue(app.toast!!.message, app.toast!!.message.startsWith("Sem conexão com a internet."))
            app.receivedFile(file("Contrato.pdf"))
            assertEquals("Sem conexão com a internet. O documento abre quando a conta carregar.", app.toast?.message)

            server.offline = false
            comeBack(app)
            assertNotNull(app.me)
            assertEquals(listOf("Contrato.pdf"), app.files())
            val calls = server.calls.count { it == "GET me" }
            comeBack(app)
            assertEquals("com a conta carregada, não pede de novo", calls, server.calls.count { it == "GET me" })
        }
    }

    @Test
    fun reactivatedAccountOpensWhatWasWaiting() = runTest(UnconfinedTestDispatcher()) {
        val server = Server().apply { answers["GET me"] = HttpResponse(403, """{"message":"Acesso suspenso.","code":"inactive"}""".toByteArray()) }
        val app = model(backgroundScope, mock = false, transport = server, tokens = MemoryTokens("ods_teste"))
        app.start()
        app.open(link)
        app.receivedFile(file("Contrato.pdf"))
        assertTrue(app.stack.isEmpty())
        server.answers.clear()
        app.retryInactive()
        assertEquals(listOf<Route>(Route.Envelope(link.id)), app.stack.toList())
        assertEquals(listOf("Contrato.pdf"), app.files())
    }

    @Test
    fun secondSharedFileEntersTheOpenEnvelope() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.startNewEnvelope(whatsapp = true)
        val open = app.newEnvelope
        app.receivedFile(file("Contrato.pdf"))
        assertSame("entra no Preparar aberto, no modo dele", open, app.newEnvelope)
        open!!.model.upsert(DraftRecipient(name = "Ana"))
        app.receivedFile(file("Anexo.pdf"))
        assertSame(open, app.newEnvelope)
        assertEquals(listOf("Contrato.pdf", "Anexo.pdf"), app.files())
        assertEquals(1, open.model.draft.recipients.size)
        assertEquals("Documento adicionado ao envelope.", app.toast?.message)
    }

    @Test
    fun linkWithAnOpenEnvelopeAsksFirst() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.startNewEnvelope()
        app.open(DeepLink.Notifications)
        assertNull("nada escolhido, nada a perguntar", app.newEnvelope)
        app.startNewEnvelope(file("Contrato.pdf"))
        app.open(link)
        assertEquals(link, app.linkToConfirm)
        assertEquals(listOf("Contrato.pdf"), app.files())
        assertEquals("o envelope não abriu por baixo", listOf<Route>(Route.Notifications), app.stack.toList())
        app.discardAndOpen(link)
        assertNull(app.newEnvelope)
        assertNull(app.linkToConfirm)
        assertEquals(listOf<Route>(Route.Envelope(link.id)), app.stack.toList())
    }

    /** O que chega no meio de um envio espera por ele, e a confirmação do envio vira um aviso. */
    @Test
    fun whatArrivesWhileSendingOpensAfterIt() = runTest(UnconfinedTestDispatcher()) {
        val server = Server().apply { gates["POST envelopes"] = CompletableDeferred() }
        val app = model(backgroundScope, mock = false, transport = server, tokens = MemoryTokens("ods_teste"))
        app.start()
        app.startNewEnvelope(file("Contrato.pdf"))
        val sending = app.newEnvelope!!.model
        sending.upsert(DraftRecipient(name = "Ana", email = "ana@x.test"))
        app.launch { sending.send(app) }
        app.receivedFile(file("Outro.pdf"))
        assertEquals("O documento abre depois deste envio.", app.toast?.message)
        app.open(link)
        assertNull(app.linkToConfirm)
        assertSame(sending, app.newEnvelope?.model)
        server.gates["POST envelopes"]!!.complete(Unit)
        assertNotNull(sending.created)
        assertEquals("Envelope enviado.", app.toast?.message)
        assertEquals(listOf("Outro.pdf"), app.files())
        assertEquals(listOf<Route>(Route.Envelope(link.id)), app.stack.toList())
    }

    /** O envio falhou: o que chegou no meio dele é de outro envelope, e espera este sair ou fechar. */
    @Test
    fun whatArrivesWhileSendingNeverEntersTheEnvelopeThatFailed() = runTest(UnconfinedTestDispatcher()) {
        for (discards in listOf(false, true)) {
            val server = Server().apply {
                gates["POST envelopes"] = CompletableDeferred()
                answers["POST envelopes"] = HttpResponse(422, """{"message":"O limite do mês foi atingido.","errors":{}}""".toByteArray())
            }
            val app = model(backgroundScope, mock = false, transport = server, tokens = MemoryTokens("ods_teste"))
            app.start()
            app.startNewEnvelope(file("Contrato da Ana.pdf"))
            val ana = app.newEnvelope!!.model
            ana.upsert(DraftRecipient(name = "Ana", email = "ana@x.test"))
            app.launch { ana.send(app) }
            app.receivedFile(file("Contrato do Bruno.pdf"))
            server.gates["POST envelopes"]!!.complete(Unit)
            assertEquals("O limite do mês foi atingido.", ana.error)
            assertEquals(listOf("Contrato da Ana.pdf"), app.files())

            if (discards) {
                app.closeEnvelope()
            } else {
                server.answers.clear()
                ana.send(app)
                assertEquals(listOf("Contrato da Ana.pdf"), ana.draft.files.map { it.filename })
            }
            assertEquals("depois dele, o do Bruno abre num envelope próprio", listOf("Contrato do Bruno.pdf"), app.files())
            assertTrue(app.newEnvelope!!.model.draft.recipients.isEmpty())
        }
    }

    /** Compartilhado na tela de entrada: o envelope que estava em montagem volta como era, e o arquivo abre depois dele. */
    @Test
    fun whatArrivesAtTheEntryWaitsForTheEnvelopeThatCameBack() = runTest(UnconfinedTestDispatcher()) {
        val server = Server().apply { answers["POST envelopes"] = HttpResponse(401, "{}".toByteArray()) }
        val app = model(backgroundScope, mock = false, transport = server, tokens = MemoryTokens("ods_teste"))
        app.start()
        app.startNewEnvelope(file("Contrato da Ana.pdf"))
        app.newEnvelope!!.model.upsert(DraftRecipient(name = "Ana", email = "ana@x.test"))
        app.newEnvelope!!.model.send(app)
        app.receivedFile(file("Contrato do Bruno.pdf"))
        app.enter()
        assertEquals(listOf("Contrato da Ana.pdf"), app.files())
        app.closeEnvelope()
        assertEquals(listOf("Contrato do Bruno.pdf"), app.files())
    }

    /** O arquivo que esperava a conta de uma pessoa não abre para outra que entra depois. */
    @Test
    fun fileThatWaitedForOnePersonIsNotOpenedForAnother() = runTest(UnconfinedTestDispatcher()) {
        for (samePerson in listOf(true, false)) {
            val server = Server().apply { gates["POST envelopes"] = CompletableDeferred() }
            val app = model(backgroundScope, mock = false, transport = server, tokens = MemoryTokens("ods_teste"))
            app.start()
            app.startNewEnvelope(file("Contrato.pdf"))
            val sending = app.newEnvelope!!.model
            sending.upsert(DraftRecipient(name = "Ana", email = "ana@x.test"))
            app.launch { sending.send(app) }
            app.receivedFile(file("Da mesma pessoa.pdf"))
            server.answers["POST envelopes"] = HttpResponse(401, "{}".toByteArray())
            server.gates["POST envelopes"]!!.complete(Unit)
            assertEquals(SessionState.SignedOut, app.state)
            if (!samePerson) server.answers["POST auth/login"] = signedInAs(SampleData.me.user.id + 1)
            app.enter()
            app.closeEnvelope()
            assertEquals(if (samePerson) listOf("Da mesma pessoa.pdf") else null, app.files())
        }
    }

    /** Compartilhado com o app aberto sem rede: a sessão tinha terminado, e o arquivo é de quem usou o app por último. */
    @Test
    fun fileSharedOfflineIsNotOpenedForAnother() = runTest(UnconfinedTestDispatcher()) {
        for (samePerson in listOf(true, false)) {
            val prefs = MemoryPreferences()
            val tokens = MemoryTokens("ods_teste")
            model(backgroundScope, mock = false, transport = Server(), tokens = tokens, prefs = prefs).start()

            val server = Server().apply { offline = true }
            val app = model(backgroundScope, mock = false, transport = server, tokens = tokens, prefs = prefs)
            app.start()
            app.receivedFile(file("Contrato da Ana.pdf"))
            server.offline = false
            server.answers["GET me"] = HttpResponse(401, "{}".toByteArray())
            app.onForeground()
            assertEquals(SessionState.SignedOut, app.state)
            if (!samePerson) server.answers["POST auth/login"] = signedInAs(SampleData.me.user.id + 1)
            app.enter()
            assertEquals(if (samePerson) listOf("Contrato da Ana.pdf") else null, app.files())
        }
    }

    /** O que espera aparece em Preparar; compartilhado de novo, não entra no envelope aberto, que é de outra pessoa. */
    @Test
    fun whatWaitsIsShownAndNeverGoesToTheOpenEnvelope() = runTest(UnconfinedTestDispatcher()) {
        val server = Server().apply {
            gates["POST envelopes"] = CompletableDeferred()
            answers["POST envelopes"] = HttpResponse(422, """{"message":"O limite do mês foi atingido.","errors":{}}""".toByteArray())
        }
        val app = model(backgroundScope, mock = false, transport = server, tokens = MemoryTokens("ods_teste"))
        app.start()
        app.startNewEnvelope(file("Contrato da Ana.pdf"))
        val ana = app.newEnvelope!!.model
        ana.upsert(DraftRecipient(name = "Ana", email = "ana@x.test"))
        assertNull(app.waitingNotice)
        app.launch { ana.send(app) }
        app.receivedFile(file("Contrato do Bruno.pdf"))
        server.gates["POST envelopes"]!!.complete(Unit)
        assertEquals("“Contrato do Bruno.pdf” abre depois deste envelope.", app.waitingNotice)
        app.receivedFile(file("Contrato do Bruno.pdf"))
        assertEquals(app.waitingNotice, app.toast?.message)
        assertEquals(listOf("Contrato da Ana.pdf"), app.files())
        app.receivedFile(file("Anexo da Ana.pdf"))
        assertEquals("outro arquivo entra, como sempre", listOf("Contrato da Ana.pdf", "Anexo da Ana.pdf"), app.files())
        app.closeEnvelope()
        assertEquals(listOf("Contrato do Bruno.pdf"), app.files())
        assertNull(app.waitingNotice)
    }

    /** A sessão que cai no envio diz o motivo na entrada e devolve o envelope à mesma pessoa. */
    @Test
    fun sessionThatEndsKeepsTheEnvelopeForTheSamePerson() = runTest(UnconfinedTestDispatcher()) {
        for (samePerson in listOf(true, false)) {
            val server = Server().apply { answers["POST envelopes"] = HttpResponse(401, """{"message":"Não autenticado."}""".toByteArray()) }
            val app = model(backgroundScope, mock = false, transport = server, tokens = MemoryTokens("ods_teste"))
            app.start()
            app.startNewEnvelope(file("Contrato.pdf"))
            val open = app.newEnvelope!!
            open.model.upsert(DraftRecipient(name = "Ana", email = "ana@x.test"))
            open.model.send(app)
            assertEquals(SessionState.SignedOut, app.state)
            assertNull("nada da conta fica na tela de entrada", app.newEnvelope)
            assertEquals("Sua sessão terminou. Entre de novo.", app.auth.error)
            assertNull("o motivo aparece uma vez só", app.toast)

            if (!samePerson) server.answers["POST auth/login"] = signedInAs(SampleData.me.user.id + 1)
            app.enter()
            assertEquals(SessionState.SignedIn, app.state)
            if (samePerson) {
                assertSame(open, app.newEnvelope)
                assertEquals(listOf("Ana"), open.model.draft.recipients.map { it.name })
                assertNull(open.model.error)
            } else {
                assertNull("outra pessoa não vê o envelope", app.newEnvelope)
            }
        }
    }

    /** Várias chamadas com o token revogado respondem quase juntas: a segunda não apaga o que a pessoa já digita. */
    @Test
    fun repeatedRevokedAnswersDoNotRestartTheEntry() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.message(br.com.odsign.core.api.ApiError.Unauthorized)
        app.auth.backToLogin()
        app.auth.password = "digitando"
        app.message(br.com.odsign.core.api.ApiError.Unauthorized)
        assertEquals("digitando", app.auth.password)
    }

    /** Sair sem rede: a conta sai do aparelho na hora, os avisos param nele, e o servidor é avisado quando a rede volta. */
    @Test
    fun signingOutWithoutConnectionStillStopsTheNotifications() = runTest(UnconfinedTestDispatcher()) {
        val server = Server()
        val platform = FakePlatform()
        val tokens = MemoryTokens("ods_teste")
        val ended = MemoryEndedSessionStore()
        val app = model(backgroundScope, mock = false, transport = server, tokens = tokens, platform = platform, ended = ended)
        app.start()
        server.offline = true
        app.signOut()
        assertEquals(SessionState.SignedOut, app.state)
        assertNull(tokens.token)
        assertTrue(platform.stopped > 0)
        assertEquals("os documentos de antes saem do aparelho ao abrir e ao sair", 2, platform.filesCleared)
        assertEquals(listOf("ods_teste"), ended.sessions.map { it.token })
        assertFalse("o aviso que chegar atrasado não aparece", app.hasSession)

        server.offline = false
        app.onForeground()
        assertEquals("a tentativa sem rede e a que chegou ao servidor", 2, server.calls.count { it == "DELETE sessions/current" })
        assertTrue("o servidor confirmou", ended.sessions.isEmpty())
        val calls = server.calls.size
        app.onForeground()
        assertEquals("não repete depois de confirmar", calls, server.calls.size)
    }

    @Test
    fun signingOutDropsWhatWasWaiting() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope, mock = false, transport = Server(), tokens = MemoryTokens("ods_teste"))
        app.start()
        app.startNewEnvelope(file("Contrato.pdf"))
        app.signOut()
        assertNull("sair não é erro", app.auth.error)
        app.enter()
        assertFalse(app.newEnvelope != null)
    }
}
