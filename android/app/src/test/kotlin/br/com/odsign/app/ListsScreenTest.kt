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
