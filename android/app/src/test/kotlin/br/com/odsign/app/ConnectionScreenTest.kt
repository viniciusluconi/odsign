package br.com.odsign.app

import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** O app aberto sem rede e a rede que volta. */
class ConnectionScreenTest : ScreenTest() {
    /** O Tentar de novo do Início traz também a conta: a área de envio e os itens da gaveta aparecem. */
    @Test
    fun retryOnHomeBringsTheAccountToo() {
        val server = TestServer().apply { offline = true }
        launch(server)
        waitFor("Sem conexão com a internet")
        assertFalse(hasTag("home-send"))
        server.offline = false
        compose.onNodeWithText("Tentar de novo").performClick()
        waitForTag("home-send")
        waitFor("Boas-vindas, Carla")
        tap("menu-button")
        waitForTag("drawer-send")
        assertTrue(hasTag("nav-templates") && hasTag("nav-contacts") && hasTag("nav-reports"))
    }

    /** As opções de entrar que não vieram sem rede são lidas de novo ao abrir o painel. */
    @Test
    fun entryOptionsAreReadAgain() {
        tokens.token = null
        val server = TestServer().apply { offline = true }
        val app = launch(server)
        waitForTag("welcome-sign-in")
        waitUntil { server.calls("GET auth/options").isNotEmpty() }
        live(300)
        server.offline = false
        tap("welcome-sign-in")
        waitForTag("sheet-google")
        assertTrue(app.auth.signupAvailable)
    }
}
