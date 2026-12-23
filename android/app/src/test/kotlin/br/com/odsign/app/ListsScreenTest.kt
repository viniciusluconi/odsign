package br.com.odsign.app

import androidx.compose.ui.semantics.ProgressBarRangeInfo
import androidx.compose.ui.test.SemanticsMatcher
import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.hasProgressBarRangeInfo
import androidx.compose.ui.test.hasScrollToNodeAction
import androidx.compose.ui.test.hasTestTag
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollToIndex
import androidx.compose.ui.test.performScrollToNode
import androidx.compose.ui.test.performTextInput
import androidx.compose.ui.test.performTouchInput
import androidx.compose.ui.test.swipeDown
import br.com.odsign.core.api.NetworkException
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.AppNotification
import br.com.odsign.core.models.DataEnvelope
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.NotificationAction
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import org.robolectric.RuntimeEnvironment
import org.robolectric.Shadows.shadowOf

/** As listas e as páginas com o servidor que pagina, demora e cai: cancelar não é erro, e a lista vazia só depois da resposta. */
class ListsScreenTest : ScreenTest() {
    private companion object {
        /** Um envelope dos dados de exemplo (o detalhe). */
        const val SAMPLE = "0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01"
    }

    private fun TestServer.pages(route: String) = calls("GET $route").map { it.query["page"] ?: "1" }

    /** Rola até o fim de verdade: cada página é pedida quando ele se aproxima, uma vez só. */
    private fun scrollToTheEnd(list: String, last: String) = scrollTo(list, hasTestTag(last))

    private fun scrollTo(list: String, node: SemanticsMatcher) {
        waitUntil { runCatching { compose.onNodeWithTag(list).performScrollToNode(node) }.isSuccess }
    }

    @Test
    fun envelopesLoadEachPageOnce() {
        val server = TestServer(latency = 300)
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.showEnvelopes(EnvelopeFilter.ALL) }
        waitForTag("row-${TestServer.envelopeId(1)}")
        scrollToTheEnd("envelopes", "row-${TestServer.envelopeId(45)}")
        // Subir e voltar ao fim não pede de novo nem mostra erro.
        compose.onNodeWithTag("envelopes").performScrollToIndex(0)
        live(600)
        scrollToTheEnd("envelopes", "row-${TestServer.envelopeId(45)}")
        live(600)
        assertFalse(has("Algo deu errado"))
        assertEquals(listOf("1", "2", "3"), server.pages("envelopes"))
    }

    @Test
    fun contactsTemplatesAndSearchGoPastTheFirstPage() {
        val server = TestServer(latency = 30)
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.navigate(Destination.CONTACTS) }
        waitForTag("contact-1")
        scrollToTheEnd("contacts", "contact-45")
        assertEquals(listOf("1", "2"), server.pages("contacts"))
        compose.runOnIdle { app.navigate(Destination.TEMPLATES) }
        waitForTag("template-modelo-1")
        scrollToTheEnd("templates", "template-modelo-45")
        assertEquals(listOf("1", "2", "3"), server.pages("templates"))
        compose.runOnIdle { app.push(Route.Search) }
        waitForTag("search-field")
        compose.onNodeWithTag("search-field").performTextInput("Envelope")
        waitForTag("row-${TestServer.envelopeId(1)}")
        scrollToTheEnd("search-results", "row-${TestServer.envelopeId(45)}")
    }

    /** A página seguinte que não veio diz isso no fim da lista, com o Tentar de novo. */
    @Test
    fun nextPageThatFailsCanBeRetried() {
        var down = true
        val server = TestServer().apply {
            answer = { request, route -> if (down && route == "contacts" && request.query["page"] == "2") throw NetworkException("sem rede", offline = true) else null }
        }
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.navigate(Destination.CONTACTS) }
        waitForTag("contact-1")
        scrollTo("contacts", hasText("Tentar de novo"))
        assertTrue(has("Sem conexão com a internet"))
        assertTrue("os contatos que já vieram continuam", hasTag("contact-30"))
        live(500)
        assertEquals("não insiste sozinha", listOf("1", "2"), server.pages("contacts"))
        down = false
        compose.onNodeWithText("Tentar de novo").performClick()
        scrollToTheEnd("contacts", "contact-45")
        assertFalse(has("Sem conexão com a internet"))
    }

    /** Sem rede: só o erro, com o Tentar de novo; nunca "Nenhum contato ainda" ou o carregando para sempre. */
    @Test
    fun withoutConnectionThePagesShowOnlyTheErrorAndRetry() {
        val server = TestServer()
        val app = launch(server)
        waitFor("Visão geral")
        val pages = listOf<Triple<() -> Unit, String, String>>(
            Triple({ app.navigate(Destination.CONTACTS) }, "Nenhum contato ainda", "contact-1"),
            Triple({ app.navigate(Destination.TEMPLATES) }, "Nenhum modelo ainda", "template-modelo-1"),
            Triple({ app.navigate(Destination.REPORTS) }, "Enviados", "reports"),
            Triple({ app.push(Route.Template("modelo-1")) }, "Quem recebe", "template"),
            Triple({ app.navigate(Destination.SETTINGS); app.push(Route.Settings(SettingsSection.PROFILE)) }, "Dados pessoais", "profile-name"),
            Triple({ app.navigate(Destination.SETTINGS); app.push(Route.Settings(SettingsSection.SECURITY)) }, "Verificação em duas etapas", "two-factor-totp"),
        )
        server.answer = { request, route ->
            if (request.method == "GET" && route == "templates/modelo-1") {
                TestServer.json("""{"data":{"id":"modelo-1","name":"Termo","recipients":[{"id":1,"role":"Cliente"}]}}""")
            } else {
                null
            }
        }
        for ((open, absent, present) in pages) {
            server.offline = true
            compose.runOnIdle(open)
            waitFor("Sem conexão com a internet")
            assertFalse("$absent não aparece sem resposta", has(absent))
            server.offline = false
            compose.onNodeWithText("Tentar de novo").performClick()
            waitForTag(present)
            assertFalse(has("Sem conexão com a internet"))
        }
    }

    /** Com muitos envelopes aguardando a pessoa, o Início leva à lista inteira da situação. */
    @Test
    fun homeLeadsToEveryEnvelopeWaitingForThePerson() {
        val server = TestServer()
        val rows = (1..10).joinToString(",") { """{"id":"${TestServer.envelopeId(it)}","subject":"Contrato $it","status":"sent","status_label":"Em curso","recipients":"Ana","progress":0}""" }
        server.answer = { _, route ->
            if (route == "home") TestServer.json("""{"data":{"overview":{"action":12,"waiting":0,"expiring":0,"completed":0,"drafts":0},"tasks":[$rows],"recent":[]}}""") else null
        }
        launch(server)
        waitFor("Visão geral")
        compose.onNode(hasScrollToNodeAction()).performScrollToNode(hasTestTag("home-all-tasks"))
        compose.onNodeWithTag("home-all-tasks").performClick()
        waitForTag("row-${TestServer.envelopeId(1)}")
        assertEquals("action", server.calls("GET envelopes").last().query["filter"])
    }

    /** Voltar de um envelope: a lista vem de novo com as páginas que já tinha, e a pessoa continua onde estava. */
    @Test
    fun comingBackFromAnEnvelopeKeepsThePlaceInTheList() {
        val server = TestServer()
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.showEnvelopes(EnvelopeFilter.ALL) }
        waitForTag("row-${TestServer.envelopeId(1)}")
        val last = "row-${TestServer.envelopeId(45)}"
        scrollToTheEnd("envelopes", last)
        compose.runOnIdle { app.push(Route.Envelope(SAMPLE)) }
        waitForTag("envelope")
        compose.runOnIdle { app.back() }
        waitUntil { server.pages("envelopes").size == 6 }
        live(600)
        assertTrue("o último envelope continua na tela", hasTag(last))
        assertEquals(listOf("1", "2", "3", "1", "2", "3"), server.pages("envelopes"))
    }

    /** Atualizar um envelope sem rede: o que já estava na tela fica, com o erro e o Tentar de novo. */
    @Test
    fun envelopeThatDoesNotRefreshSaysSoAndKeepsWhatIsThere() {
        val server = TestServer()
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.push(Route.Envelope(SAMPLE)) }
        waitForTag("envelope")
        server.offline = true
        compose.onNodeWithTag("envelope").performTouchInput { swipeDown() }
        waitFor("Sem conexão com a internet")
        assertTrue(has("Destinatários"))
        server.offline = false
        compose.onNodeWithText("Tentar de novo").performClick()
        waitUntil { !has("Sem conexão com a internet") }
        assertTrue(has("Destinatários"))
    }

    /** O rascunho continua no site, em Preparar; os demais envelopes não têm o aviso. */
    @Test
    fun draftContinuesOnTheSite() {
        val draft = "8d9e0f1a-2b3c-4d4e-5f6a-7b8c9d0e1f09"
        val server = TestServer()
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.push(Route.Envelope(draft)) }
        waitFor("Continue este rascunho no site.")
        compose.onNodeWithText("Abrir no site").performClick()
        compose.waitForIdle()
        val opened = shadowOf(RuntimeEnvironment.getApplication()).nextStartedActivity
        assertEquals("https://app.odsign.com.br/envelopes/$draft/preparar", opened.dataString)
        compose.runOnIdle { app.push(Route.Envelope(SAMPLE)) }
        waitUntil { has("Aditivo contratual") && !has("Continue este rascunho") }
    }

    /** Puxar o Início e sair antes da resposta: ao voltar, nada fica girando, e puxar de novo pede de novo. */
    @Test
    fun leavingHalfwayThroughARefreshDoesNotLeaveItSpinning() {
        val server = TestServer()
        val app = launch(server)
        waitFor("Visão geral")
        val before = server.calls("GET home").size
        server.latency = 800
        compose.onNodeWithTag("home").performTouchInput { swipeDown() }
        waitUntil { server.calls("GET home").size == before + 1 }
        compose.runOnIdle { app.push(Route.Search) }
        live(1_200)
        server.latency = 0
        compose.runOnIdle { app.back() }
        waitForTag("home")
        live(500)
        compose.onNodeWithTag("home").performTouchInput { swipeDown() }
        waitUntil { server.calls("GET home").size > before + 1 }
        waitUntil { compose.onAllNodes(hasProgressBarRangeInfo(ProgressBarRangeInfo.Indeterminate)).fetchSemanticsNodes().isEmpty() }
    }

    /** Muito abaixo na lista: voltar de um envelope mantém o lugar com poucos pedidos (o servidor aceita um tanto por minuto). */
    @Test
    fun comingBackFromFarDownTheListAsksForFewPages() {
        val server = TestServer(total = 400)
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.showEnvelopes(EnvelopeFilter.ALL) }
        waitForTag("row-${TestServer.envelopeId(1)}")
        val far = hasTestTag("row-${TestServer.envelopeId(300)}")
        waitUntil(60_000) { runCatching { compose.onNodeWithTag("envelopes").performScrollToNode(far) }.isSuccess }
        val before = server.calls("GET envelopes").size
        compose.runOnIdle { app.push(Route.Envelope(TestServer.envelopeId(300))) }
        live(500)
        compose.runOnIdle { app.back() }
        waitUntil { server.calls("GET envelopes").size > before }
        live(1_000)
        compose.onNode(far).assertIsDisplayed()
        assertTrue("pediu ${server.calls("GET envelopes").size - before} páginas", server.calls("GET envelopes").size - before <= 5)
    }

    /** Anulado muito abaixo em Em curso: ao voltar, a linha dele não fica na lista, e as outras continuam. */
    @Test
    fun anEnvelopeVoidedFarDownLeavesTheListInProgress() {
        var voided = false
        val number = 150
        val server = TestServer(total = 0)
        fun time(i: Int) = "2026-12-01T%02d:%02d:00+00:00".format(23 - i / 60, 59 - i % 60)
        server.answer = { request, route ->
            when {
                request.method == "GET" && route == "envelopes" -> {
                    val rows = (1..400).filter { !voided || it != number }
                    val page = request.query["page"]?.toInt() ?: 1
                    val data = rows.drop((page - 1) * 20).take(20).joinToString(",") {
                        """{"id":"${TestServer.envelopeId(it)}","subject":"Envelope $it","status":"sent","status_label":"Em curso","recipients":"Ana","progress":0,"updated_at":"${time(it)}"}"""
                    }
                    TestServer.json("""{"data":[$data],"meta":{"page":$page,"per_page":20,"total":${rows.size},"last_page":20}}""")
                }
                route == "envelopes/${TestServer.envelopeId(number)}" || route.endsWith("/void") -> {
                    if (request.method == "POST") voided = true
                    val sample = SampleData.detail(SAMPLE)!!
                    val detail = sample.copy(
                        id = TestServer.envelopeId(number), status = if (voided) "voided" else "sent", updatedAt = java.time.Instant.parse(if (voided) "2026-12-02T10:00:00Z" else "2026-12-01T21:29:00Z"),
                        permissions = sample.permissions.copy(manage = true, void = !voided, sign = false),
                    )
                    TestServer.json(JsonCoding.json.encodeToString(DataEnvelope.serializer(EnvelopeDetail.serializer()), DataEnvelope(detail)))
                }
                else -> null
            }
        }
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.showEnvelopes(EnvelopeFilter.WAITING) }
        waitForTag("row-${TestServer.envelopeId(1)}")
        fun row(i: Int) = hasTestTag("row-${TestServer.envelopeId(i)}")
        waitUntil(60_000) { runCatching { compose.onNodeWithTag("envelopes").performScrollToNode(row(170)) }.isSuccess }
        scrollTo("envelopes", row(number))
        compose.onNode(row(number)).performClick()
        waitForTag("envelope")
        tap("envelope-more")
        tap("void")
        waitForTag("void-reason")
        compose.onNodeWithTag("void-reason").performTextInput("Valor errado")
        compose.onNodeWithTag("confirm-void").performClick()
        waitFor("Envelope anulado")
        waitUntil { !hasTag("void-reason") }
        val before = server.calls("GET envelopes").size
        pressBack()
        waitUntil { server.calls("GET envelopes").size >= before + 5 }
        live(500)
        scrollTo("envelopes", row(149))
        assertFalse("o anulado saiu de Em curso", hasTag("row-${TestServer.envelopeId(number)}"))
        scrollTo("envelopes", row(151))
        waitUntil(60_000) { runCatching { compose.onNodeWithTag("envelopes").performScrollToNode(row(201)) }.isSuccess }
    }

    /** Voltar de um modelo e de um envelope aberto pela busca: a pessoa continua onde estava. Aberta de novo, a busca começa vazia. */
    @Test
    fun templatesAndSearchKeepThePlace() {
        val app = launch(TestServer(latency = 30))
        waitFor("Visão geral")
        compose.runOnIdle { app.navigate(Destination.TEMPLATES) }
        waitForTag("template-modelo-1")
        scrollToTheEnd("templates", "template-modelo-45")
        compose.runOnIdle { app.push(Route.Template("modelo-45")) }
        waitUntil { !hasTag("templates") }
        compose.runOnIdle { app.back() }
        waitForTag("templates")
        live(600)
        assertTrue("o último modelo continua na tela", hasTag("template-modelo-45"))

        compose.runOnIdle { app.push(Route.Search) }
        waitForTag("search-field")
        compose.onNodeWithTag("search-field").performTextInput("Envelope")
        waitForTag("row-${TestServer.envelopeId(1)}")
        scrollToTheEnd("search-results", "row-${TestServer.envelopeId(45)}")
        compose.runOnIdle { app.push(Route.Envelope(SAMPLE)) }
        waitForTag("envelope")
        compose.runOnIdle { app.back() }
        waitForTag("search-results")
        live(600)
        assertTrue(hasTag("row-${TestServer.envelopeId(45)}"))
        compose.runOnIdle { app.back() }
        compose.runOnIdle { app.push(Route.Search) }
        waitFor("Pesquise os seus envelopes")
    }

    /** A exclusão de um aviso muito abaixo falhou: ele volta ao lugar, porque ainda existe. */
    @Test
    fun aNotificationThatWasNotDeletedComesBack() {
        val server = TestServer()
        val sample = JsonCoding.json.encodeToString(AppNotification.serializer(), SampleData.notifications().first())
        server.answer = { request, route ->
            when {
                request.method == "GET" && route == "notifications" -> {
                    val page = request.query["cursor"]?.substringBefore("-")?.toInt() ?: 1
                    val data = ((page - 1) * 20 + 1..page * 20).joinToString(",") { sample.replaceFirst(Regex("\"id\":\\s*\\d+"), "\"id\":$it") }
                    TestServer.json("""{"data":[$data],"next":"${page + 1}-0","summary":{"unseen":0,"unread":0}}""")
                }
                request.method != "GET" && route.startsWith("notifications") -> TestServer.json("""{"message":"Erro"}""", 500)
                else -> null
            }
        }
        val app = launch(server)
        waitFor("Visão geral")
        val model = br.com.odsign.app.ui.notifications.NotificationsModel()
        var done = false
        app.launch {
            model.load(app)
            repeat(7) { model.pages.loadMore(app) }
            assertEquals(160, model.items.size)
            model.apply(NotificationAction.DELETE, listOf(150), app)
            done = true
        }
        waitUntil { done }
        assertEquals((1..160).toList(), model.items.map { it.id })
    }

    /** Trocar de situação, de período ou de página antes de a resposta chegar não é erro. */
    @Test
    fun leavingBeforeTheAnswerIsNotAnError() {
        val server = TestServer(latency = 500)
        val app = launch(server)
        waitFor("Visão geral")
        // Início: a gaveta aberta e fechada antes de os números chegarem.
        tap("menu-button")
        waitForTag("nav-settings")
        compose.onNodeWithTag("nav-settings").performClick()
        waitFor("Excluir minha conta")
        // Meu perfil: voltar antes de carregar.
        compose.runOnIdle { app.push(Route.Settings(SettingsSection.PROFILE)) }
        live(100)
        tap("nav-back")
        // Relatórios: 12 meses e logo 7 dias.
        compose.runOnIdle { app.navigate(Destination.REPORTS) }
        waitForTag("reports")
        tap("report-365")
        live(100)
        tap("report-7")
        live(1_200)
        assertTrue(has("Enviados e concluídos"))
        assertFalse(has("Algo deu errado"))
        // A lista de uma situação e logo outra.
        compose.runOnIdle { app.showEnvelopes(EnvelopeFilter.ALL) }
        live(100)
        compose.runOnIdle { app.showEnvelopes(EnvelopeFilter.COMPLETED) }
        waitForTag("row-${TestServer.envelopeId(1)}")
        compose.runOnIdle { app.navigate(Destination.HOME) }
        live(800)
        assertFalse(has("Algo deu errado"))
        assertEquals(null, app.toast)
    }
}
