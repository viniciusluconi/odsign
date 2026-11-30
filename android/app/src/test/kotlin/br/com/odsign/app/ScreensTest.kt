package br.com.odsign.app

import android.app.Application
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onAllNodesWithText
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.onRoot
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performScrollToNode
import androidx.compose.ui.test.performTextInput
import androidx.compose.ui.test.hasScrollAction
import br.com.odsign.app.design.OdsTheme
import br.com.odsign.app.features.root.RootScreen
import br.com.odsign.core.domain.Formatting
import com.github.takahirom.roborazzi.captureRoboImage
import kotlinx.coroutines.MainScope
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode
import java.time.ZoneId

/**
 * Percorre o app com os dados de exemplo (o -ODSignMock do iPhone) e guarda a imagem de cada tela em
 * app/build/outputs/roborazzi (as capturas da Play Store saem daqui: `./gradlew :app:recordRoborazziDebug`). Roda na JVM
 * (Robolectric): não precisa de emulador.
 */
@RunWith(RobolectricTestRunner::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [35], qualifiers = "w412dp-h732dp-xxhdpi", application = Application::class)
class ScreensTest {
    @get:Rule
    val compose = createComposeRule()

    @Before
    fun zone() {
        Formatting.zone = ZoneId.of("America/Sao_Paulo")
    }

    private fun launch(mock: Boolean = true): AppModel {
        val app = model(MainScope(), mock = mock)
        compose.setContent {
            OdsTheme { RootScreen(app, onSignIn = {}, onUnlock = {}) }
            LaunchedEffect(Unit) { app.start() }
        }
        return app
    }

    private fun waitFor(text: String) {
        compose.waitUntil(10_000) { compose.onAllNodesWithText(text, substring = true, ignoreCase = true).fetchSemanticsNodes().isNotEmpty() }
    }

    private fun capture(name: String) {
        compose.waitForIdle()
        compose.onRoot().captureRoboImage("build/outputs/roborazzi/$name.png")
    }

    @Test
    fun mainScreensWithSampleData() {
        launch()
        waitFor("Olá, Carla")
        waitFor("Aguardando a sua assinatura")
        capture("01-inicio")

        compose.onNodeWithTag("tab-envelopes").performClick()
        waitFor("Grupo Vértice")
        capture("02-envelopes")

        compose.onNodeWithText("Contrato de prestação de serviços — Grupo Vértice").performClick()
        waitFor("Destinatários")
        capture("03-envelope")

        compose.onNodeWithTag("tab-notifications").performClick()
        waitFor("Bruno Lima assinou")
        capture("04-notificacoes")

        compose.onNodeWithTag("tab-send").performClick()
        waitFor("Enviar documento")
        capture("05-enviar")
    }

    @Test
    fun signNowOpensTheSigningPage() {
        launch()
        waitFor("Aditivo contratual")
        compose.onAllNodesWithText("Aditivo contratual", substring = true)[0].performClick()
        compose.waitUntil(10_000) { compose.onAllNodes(androidx.compose.ui.test.hasTestTag("sign-now")).fetchSemanticsNodes().isNotEmpty() }
        capture("06-assinar-agora")
    }

    @Test
    fun completedEnvelopeHasTheFilesAndTheHistory() {
        val app = launch()
        waitFor("Olá, Carla")
        app.open(br.com.odsign.core.auth.DeepLink.Envelope("2d3e4f5a-6b7c-4d8e-9f0a-1b2c3d4e5f03"))
        waitFor("Baixar e compartilhar")
        capture("07-concluido")
        compose.onNodeWithTag("history").performScrollTo().performClick()
        waitFor("Convite enviado")
        capture("08-historico")
    }

    @Test
    fun sendFlowChecksBeforeSending() {
        val app = launch()
        waitFor("Olá, Carla")
        app.startNewEnvelope()
        waitFor("Adicionar documento")
        compose.onNodeWithTag("send-envelope").performClick()
        waitFor("Antes de enviar")
        compose.onNodeWithTag("send-form").performScrollToNode(hasText("Antes de enviar", ignoreCase = true))
        capture("09-enviar-problemas")

        compose.onNodeWithTag("send-form").performScrollToNode(hasText("Adicionar destinatário"))
        compose.onNodeWithTag("add-recipient").performClick()
        waitFor("Novo destinatário")
        compose.onNodeWithTag("recipient-name").performTextInput("Ana Souza")
        capture("10-destinatario")
        compose.onNodeWithTag("save-recipient").performClick()
        waitFor("Informe um e-mail válido para Ana Souza.")
    }

    @Test
    fun accountHasDeletionAndNoPlans() {
        launch()
        waitFor("Olá, Carla")
        compose.onNodeWithTag("tab-account").performClick()
        waitFor("Segurança")
        capture("11-conta")
        compose.onNode(hasScrollAction()).performScrollToNode(hasText("Excluir minha conta"))
        compose.onNodeWithText("Excluir minha conta").assertExists()
        assertTrue("o app não fala de plano nem de contratação", compose.onAllNodesWithText("plano", substring = true, ignoreCase = true).fetchSemanticsNodes().isEmpty())
        compose.onNodeWithTag("delete-account").performClick()
        waitFor("Pedir a exclusão da conta")
        capture("12-excluir-conta")
    }

    @Test
    fun loginInactiveAndLockScreens() {
        val app = launch(mock = false)
        waitFor("Seus documentos assinados")
        capture("00-login")
        app.loginError = "O app é para os usuários das contas do ODSign. Entre com o e-mail de um usuário da sua conta."
        capture("00-login-recusado")
        app.state = SessionState.Inactive("O acesso a esta conta está suspenso no momento. Fale com o administrador da conta.")
        waitFor("Acesso suspenso")
        capture("13-acesso-suspenso")
        app.state = SessionState.SignedIn
        app.isLocked = true
        waitFor("ODSign bloqueado")
        capture("14-bloqueado")
        assertEquals(SessionState.SignedIn, app.state)
    }
}
