package br.com.odsign.app

import androidx.compose.ui.test.hasTestTag
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollToNode
import androidx.compose.ui.test.performTextReplacement
import org.junit.Assert.assertTrue
import org.junit.Test

/** As páginas do menu do site com o servidor falso: Contatos e Modelos. */
class LibraryScreensTest : ScreenTest() {
    /** Corrigir só o nome de um contato de outro país não mexe no celular dele. */
    @Test
    fun editingAContactFromAnotherCountryKeepsThePhone() {
        val server = TestServer().apply {
            answer = { request, route ->
                when {
                    request.method == "GET" && route == "contacts" ->
                        TestServer.json("""{"data":[{"id":7,"name":"João","phone":"351912345678"}],"meta":{"page":1,"per_page":30,"total":1,"last_page":1}}""")
                    request.method == "PUT" -> TestServer.json("""{"message":"Contato atualizado.","data":{"id":7,"name":"João Pinto","phone":"351912345678"}}""")
                    else -> null
                }
            }
        }
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.navigate(Destination.CONTACTS) }
        waitForTag("contact-7")
        compose.onNodeWithTag("contact-7").performClick()
        waitForTag("contact-name")
        compose.onNodeWithTag("contact-name").performTextReplacement("João Pinto")
        compose.onNodeWithTag("contact-save").performClick()
        waitUntil { server.calls("PUT contacts/7").isNotEmpty() }
        assertTrue(server.body("PUT contacts/7"), server.body("PUT contacts/7").contains("\"phone\":\"+351912345678\""))
    }

    /** Celular sem o DDD: o campo diz o que falta, e nada é salvo sem o número. */
    @Test
    fun contactWithAnIncompletePhoneIsNotSaved() {
        val server = TestServer()
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.navigate(Destination.CONTACTS) }
        tap("contact-add")
        waitForTag("contact-name")
        compose.onNodeWithTag("contact-name").performTextReplacement("Pedro Alves")
        compose.onNodeWithTag("contact-phone").performTextReplacement("98765-4321")
        tap("contact-save")
        waitFor("Informe um celular válido com DDD.")
        assertTrue(server.calls("POST contacts").isEmpty())
        // Sem rede, o erro aparece na própria tela, que cobre o aviso do app.
        compose.onNodeWithTag("contact-phone").performTextReplacement("11987654321")
        compose.onNodeWithTag("contact-tax-id").performTextReplacement("12ABC34501DE35")
        server.offline = true
        tap("contact-save")
        waitFor("Sem conexão com a internet")
        assertTrue("o que foi digitado continua", has("(11) 98765-4321") && has("12ABC34501DE35"))
        server.offline = false
        tap("contact-save")
        waitUntil { app.toast?.message == "Contato adicionado." }
        assertTrue(server.body("POST contacts"), server.body("POST contacts").contains("\"phone\":\"+5511987654321\""))
    }

    /** O papel do modelo com uma pessoa de outro país sai para o número dela. */
    @Test
    fun templateRoleFromAnotherCountryKeepsThePhone() {
        val server = TestServer().apply {
            answer = { request, route ->
                if (request.method == "GET" && route == "templates/m1") {
                    TestServer.json(
                        """{"data":{"id":"m1","name":"Termo","documents":1,"documents_list":[{"id":1,"name":"Termo.pdf","pages":1}],
                           "recipients":[{"id":1,"role":"Cliente","name":"Lars","phone":"4791234567","channel":"whatsapp"}]}}""",
                    )
                } else {
                    null
                }
            }
        }
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.push(Route.Template("m1")) }
        waitForTag("template")
        compose.onNodeWithTag("template").performScrollToNode(hasTestTag("use-template"))
        compose.onNodeWithTag("use-template").performClick()
        waitUntil { server.calls("POST templates/m1/use").isNotEmpty() }
        assertTrue(server.body("POST templates/m1/use").contains("\"phone\":\"+4791234567\""))
    }
}
