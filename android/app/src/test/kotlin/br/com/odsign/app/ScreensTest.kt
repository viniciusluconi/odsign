package br.com.odsign.app

import android.app.Application
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.test.assertIsNotEnabled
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
import androidx.compose.ui.test.hasTestTag
import androidx.compose.ui.test.onAllNodesWithTag
import androidx.compose.ui.test.performTextReplacement
import br.com.odsign.app.ui.root.RootScreen
import br.com.odsign.app.ui.theme.OdsTheme
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.mock.SampleData
import com.github.takahirom.roborazzi.ExperimentalRoborazziApi
import com.github.takahirom.roborazzi.captureRoboImage
import com.github.takahirom.roborazzi.captureScreenRoboImage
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

    private fun launch(mock: Boolean = true, dark: Boolean = false): AppModel {
        val app = model(MainScope(), mock = mock)
        compose.setContent {
            OdsTheme(darkTheme = dark) { RootScreen(app, google = { GoogleSignInResult.Cancelled }, onUnlock = {}) }
            LaunchedEffect(Unit) { app.start() }
        }
        return app
    }

    private fun waitFor(text: String) {
        compose.waitUntil(10_000) { compose.onAllNodesWithText(text, substring = true, ignoreCase = true).fetchSemanticsNodes().isNotEmpty() }
    }

    private fun waitForTag(tag: String) {
        compose.waitUntil(10_000) { compose.onAllNodesWithTag(tag).fetchSemanticsNodes().isNotEmpty() }
    }

    /** Abre a gaveta pelo botão Menu do cabeçalho. */
    private fun openDrawer() {
        compose.onNodeWithTag("menu-button").performClick()
        compose.waitForIdle()
    }

    private fun capture(name: String) {
        compose.waitForIdle()
        compose.onRoot().captureRoboImage("build/outputs/roborazzi/$name.png")
    }

    /** A tela inteira, com a folha (outra janela) por cima. */
    @OptIn(ExperimentalRoborazziApi::class)
    private fun captureScreen(name: String) {
        compose.waitForIdle()
        captureScreenRoboImage("build/outputs/roborazzi/$name.png")
    }

    /** Boas-vindas › Já tenho uma conta › Usar e-mail ou telefone. */
    private fun openLogin() {
        waitFor("Já tenho uma conta")
        compose.onNodeWithTag("welcome-sign-in").performClick()
        waitFor("Usar e-mail ou telefone")
        compose.onNodeWithTag("sheet-email").performClick()
        waitFor("Entre na sua conta do ODSign")
    }

    @Test
    fun passwordLoginWithTheSampleServer() {
        val app = launch(mock = false)
        openLogin()
        compose.onNodeWithTag("login-button").assertIsNotEnabled()
        compose.onNodeWithTag("login-email").performTextInput("carla@odsign.com.br")
        compose.onNodeWithTag("login-password").performTextInput("errada")
        compose.onNodeWithTag("login-button").performClick()
        waitFor("E-mail ou senha incorretos.")
        capture("00-login-senha-errada")
        compose.onNodeWithTag("login-password").performTextInput("1")
        compose.onNodeWithTag("login-button").performClick()
        waitFor("Boas-vindas, Carla")
        assertEquals(SessionState.SignedIn, app.state)
    }

    /** Um campo só: o e-mail abre a senha; o telefone leva ao código, sem senha, pelo WhatsApp ou por SMS. */
    @Test
    fun phoneLoginScreens() {
        val app = launch(mock = false)
        openLogin()
        compose.onNodeWithTag("login-google").assertExists()
        compose.onNodeWithTag("login-password").assertDoesNotExist()
        capture("00-login-1-campo-unico")
        compose.onNodeWithTag("login-email").performTextInput("carla@odsign.com.br")
        waitFor("Senha")
        compose.onNodeWithTag("login-password").assertExists()
        capture("00-login-2-email")
        compose.onNodeWithTag("login-email").performTextReplacement("11987654321")
        waitUntilGone("login-password")
        capture("00-login-3-telefone")
        compose.onNodeWithTag("login-button").performClick()
        waitFor("Digite o código")
        waitFor("pelo WhatsApp em instantes")
        capture("00-login-4-codigo")
        compose.onNodeWithTag("phone-code-other").performScrollTo().performClick()
        waitFor("por SMS em instantes")
        waitFor("Disponível em")
        capture("00-login-5-codigo-sms")
        compose.onNodeWithTag("phone-code").performScrollTo().performTextInput("000000")
        compose.onNodeWithTag("phone-code-button").performScrollTo().performClick()
        waitFor("Código incorreto ou expirado")
        compose.onNodeWithTag("phone-code").performScrollTo().performTextReplacement("123456")
        compose.onNodeWithTag("phone-code-button").performScrollTo().performClick()
        waitFor("Boas-vindas, Carla")
        assertEquals(SessionState.SignedIn, app.state)
    }

    private fun waitUntilGone(tag: String) = compose.waitUntil(5_000) { compose.onAllNodesWithTag(tag).fetchSemanticsNodes().isEmpty() }

    @Test
    fun forgotPasswordScreens() {
        val app = launch(mock = false)
        openLogin()
        waitFor("Esqueceu a senha?")
        compose.onNodeWithTag("forgot-password").performClick()
        waitFor("Crie uma senha nova")
        compose.onNodeWithTag("forgot-email").performTextInput("carla@odsign.com.br")
        capture("00-senha-1-email")
        compose.onNodeWithTag("forgot-send").performClick()
        waitFor("Digite o código")
        compose.onNodeWithTag("reset-code").performTextInput("123456")
        compose.onNodeWithTag("reset-password").performTextInput("nova-senha")
        capture("00-senha-2-codigo")
        compose.onNodeWithTag("reset-submit").performClick()
        waitFor("Boas-vindas, Carla")
        assertEquals(SessionState.SignedIn, app.state)
    }

    @Test
    fun signupScreensWithoutPlans() {
        val app = launch(mock = false)
        waitFor("Primeiros passos")
        compose.onNodeWithTag("welcome-start").performClick()
        waitFor("Continuar com um e-mail")
        captureScreen("00-primeiros-passos")
        compose.onNodeWithTag("sheet-email").performClick()
        waitFor("Insira seu e-mail para começar")
        compose.onNodeWithTag("signup-continue").assertIsNotEnabled()
        compose.onNodeWithTag("signup-email").performTextInput(SampleData.me.user.email)
        compose.onNodeWithTag("signup-continue").performClick()
        waitFor("já tem conta no ODSign")
        capture("00-cadastro-1-ja-existe")
        app.auth.email = "ana@empresa.com.br"
        app.auth.edited("email")
        capture("00-cadastro-1-email")
        compose.onNodeWithTag("signup-continue").performClick()
        waitFor("Etapa 2 de 3")
        compose.onNodeWithTag("signup-first-name").performTextInput("Ana")
        compose.onNodeWithTag("signup-last-name").performTextInput("Souza")
        compose.onNodeWithTag("signup-company").performTextInput("Souza Advocacia")
        compose.onNodeWithTag("signup-password").performScrollTo().performTextInput("segredo1")
        capture("00-cadastro-2-dados")
        compose.onNodeWithTag("signup-next").performScrollTo().performClick()
        waitFor("Etapa 3 de 3")
        waitFor("ana@empresa.com.br")
        capture("00-cadastro-3-codigo")
        for (word in listOf("plano", "preço", "grátis", "teste")) {
            assertTrue("o cadastro não fala de $word", compose.onAllNodesWithText(word, substring = true, ignoreCase = true).fetchSemanticsNodes().isEmpty())
        }
        compose.onNodeWithTag("signup-code").performTextInput("123456")
        compose.onNodeWithTag("signup-verify").performClick()
        waitFor("Boas-vindas, Carla")
        assertEquals(SessionState.SignedIn, app.state)
    }

    @Test
    fun twoFactorScreens() {
        val app = launch(mock = false)
        openLogin()
        compose.onNodeWithTag("login-email").performTextInput("carla@odsign.com.br")
        compose.onNodeWithTag("login-password").performTextInput("duas-etapas")
        compose.onNodeWithTag("login-button").performClick()
        waitFor("Verificação em duas etapas")
        waitFor("app autenticador")
        compose.onNodeWithTag("two-factor-verify").assertIsNotEnabled()
        capture("00-duas-etapas-app")
        compose.onNodeWithTag("two-factor-way-recovery").performScrollTo().performClick()
        waitFor("códigos de recuperação")
        compose.onNodeWithTag("two-factor-recovery").performTextInput("abcd-efgh")
        capture("00-duas-etapas-recuperacao")
        compose.onNodeWithTag("two-factor-verify").performClick()
        waitFor("Boas-vindas, Carla")
        assertEquals(SessionState.SignedIn, app.state)
    }

    @Test
    fun twoFactorByWhatsAppScreen() {
        val app = launch(mock = false)
        openLogin()
        compose.onNodeWithTag("login-email").performTextInput("carla@odsign.com.br")
        compose.onNodeWithTag("login-password").performTextInput("duas-etapas-whatsapp")
        compose.onNodeWithTag("login-button").performClick()
        waitFor("pelo WhatsApp para")
        waitFor("Reenviar código em")
        capture("00-duas-etapas-whatsapp")
        compose.onNodeWithTag("two-factor-code").performTextInput("123456")
        compose.onNodeWithTag("two-factor-verify").performClick()
        waitFor("Boas-vindas, Carla")
        assertEquals(SessionState.SignedIn, app.state)
    }

    @Test
    fun googleConfirmDialog() {
        val app = model(MainScope(), mock = false)
        compose.setContent {
            OdsTheme { RootScreen(app, google = { GoogleSignInResult.Token("token-existente") }, onUnlock = {}) }
            LaunchedEffect(Unit) { app.start() }
        }
        waitFor("Já tenho uma conta")
        compose.onNodeWithTag("welcome-sign-in").performClick()
        waitFor("Continuar com Google")
        captureScreen("00-entrar-folha")
        compose.onNodeWithTag("sheet-google").performClick()
        waitFor("Ligar a sua conta Google")
        compose.onNodeWithTag("confirm-password").performTextInput("segredo")
        capture("00-google-confirmar")
        compose.onNodeWithTag("confirm-google").performClick()
        waitFor("Boas-vindas, Carla")
        assertEquals(SessionState.SignedIn, app.state)
    }

    @Test
    fun mainScreensWithSampleData() {
        val app = launch()
        waitFor("Boas-vindas, Carla")
        waitFor("Visão geral")
        capture("01-inicio")
        compose.onNodeWithTag("home").performScrollToNode(hasTestTag("task-$ADITIVO"))
        capture("01b-inicio-aguardando")

        openDrawer()
        compose.onNodeWithTag("nav-envelopes").performClick()
        compose.waitForIdle()
        capture("15-gaveta")
        compose.onNodeWithTag("nav-envelopes-all").performClick()
        waitForTag("row-$VERTICE")
        compose.onNodeWithTag("page-title").assertExists()
        capture("02-envelopes")

        compose.onNodeWithTag("row-$VERTICE").performClick()
        waitForTag("envelope")
        waitFor("Destinatários")
        capture("03-envelope")

        compose.onNodeWithTag("header-notifications").performClick()
        waitFor("Bruno Lima assinou")
        capture("04-notificacoes")

        app.navigate(Destination.HOME)
        waitForTag("menu-button")
        openDrawer()
        compose.onNodeWithTag("drawer-send").performClick()
        waitFor("Enviar para assinatura")
        capture("05-enviar")
    }

    @Test
    fun drawerOpensTheSituationsAndTheRecentEnvelopes() {
        val app = launch()
        waitFor("Boas-vindas, Carla")
        openDrawer()
        compose.onNodeWithTag("nav-envelopes").performClick()
        compose.onNodeWithTag("nav-envelopes-drafts").performClick()
        compose.waitUntil(10_000) { app.destination == Destination.ENVELOPES }
        assertEquals(br.com.odsign.core.domain.EnvelopeFilter.DRAFTS, app.envelopesFilter)
        assertTrue("sem os Recentes na gaveta", compose.onAllNodesWithText("Recentes").fetchSemanticsNodes().isEmpty())

        // As pastas da pessoa no submenu de Envelopes.
        openDrawer()
        waitForTag("nav-folder-1")
        compose.onNodeWithTag("nav-folder-1").performClick()
        compose.waitUntil(10_000) { app.envelopesFolder?.id == 1 }
        waitFor("Clientes")

        openDrawer()
        compose.onNodeWithTag("nav-account").performClick()
        compose.waitUntil(10_000) { app.stack.lastOrNull() == Route.Settings(SettingsSection.PROFILE) }
        waitForTag("profile-name")
        capture("16-meu-perfil")
    }

    @Test
    fun drawerHasTheWebMenuAndItsPages() {
        val app = launch()
        waitFor("Boas-vindas, Carla")
        openDrawer()
        for (tag in listOf("nav-home", "nav-envelopes", "nav-whatsapp", "nav-plan", "nav-templates", "nav-contacts", "nav-reports", "nav-settings")) {
            compose.onNodeWithTag(tag).assertExists()
        }
        capture("21-gaveta-itens")

        compose.onNodeWithTag("nav-templates").performClick()
        waitForTag("templates")
        waitFor("Termo de confidencialidade")
        capture("22-modelos")
        compose.onNodeWithTag("template-7a1b2c3d-0000-4000-8000-000000000001").performClick()
        waitFor("Quem recebe")
        compose.onNodeWithTag("role-0-name").performTextInput("Ana Souza")
        compose.onNodeWithTag("role-0-email").performTextInput("ana@cliente.com.br")
        compose.onNodeWithTag("role-1-name").performTextInput("Bruno Lima")
        compose.onNodeWithTag("template").performScrollToNode(hasTestTag("role-1-email"))
        compose.onNodeWithTag("role-1-email").performTextInput("bruno@cliente.com.br")
        capture("23-usar-modelo")
        compose.onNodeWithTag("template").performScrollToNode(hasTestTag("use-template"))
        compose.onNodeWithTag("use-template").performClick()
        waitForTag("envelope")
        assertTrue(app.stack.lastOrNull() is Route.Envelope)

        app.navigate(Destination.HOME)
        waitForTag("menu-button")
        openDrawer()
        compose.onNodeWithTag("nav-contacts").performClick()
        waitForTag("contacts")
        waitFor("Marcos Teixeira")
        capture("24-contatos")
        compose.onNodeWithTag("contact-add").performClick()
        waitFor("Novo contato")
        compose.onNodeWithTag("contact-name").performTextInput("Diego Alves")
        compose.onNodeWithTag("contact-save").performClick()
        waitFor("Diego Alves")

        openDrawer()
        compose.onNodeWithTag("nav-reports").performClick()
        waitForTag("reports")
        waitFor("Enviados e concluídos")
        capture("25-relatorios")

        openDrawer()
        compose.onNodeWithTag("nav-whatsapp").performClick()
        waitForTag("whatsapp-page")
        capture("26-aceite-whatsapp")
        app.startNewEnvelope(whatsapp = true)
        waitFor("Cada pessoa recebe o documento no WhatsApp")
        capture("27-preparar-whatsapp")
    }

    @Test
    fun profileAndTwoFactorInSettings() {
        val app = launch()
        waitFor("Boas-vindas, Carla")
        app.navigate(Destination.SETTINGS)
        app.push(Route.Settings(SettingsSection.PROFILE))
        waitForTag("profile-name")
        compose.onNodeWithTag("profile-name").performTextInput(" Souza")
        compose.onNodeWithTag("profile-save").performScrollTo().performClick()
        waitFor("Perfil atualizado.")
        compose.onNodeWithTag("email-change").performScrollTo().performClick()
        compose.onNodeWithTag("email-new").performTextInput("carla.dias@estudioaurora.com.br")
        compose.onNodeWithTag("email-password").performTextInput("segredo1")
        compose.onNodeWithTag("email-request").performScrollTo().performClick()
        waitForTag("email-code")
        capture("28-meu-perfil-email")

        app.back()
        app.toast = null
        app.push(Route.Settings(SettingsSection.SECURITY))
        waitForTag("two-factor-totp")
        capture("29-seguranca")
        compose.onNodeWithTag("two-factor-totp").performScrollTo().performClick()
        waitForTag("totp-secret")
        compose.onNodeWithTag("two-factor-setup-code").performScrollTo().performTextInput("123456")
        capture("30-duas-etapas-ativar")
        app.toast = null
        compose.onNodeWithTag("two-factor-confirm").performScrollTo().performClick()
        waitForTag("recovery-codes")
        capture("31-codigos-de-recuperacao")
        app.toast = null
        compose.onNodeWithText("Copiar").performScrollTo().performClick()
        waitFor("Códigos copiados.")
        app.toast = null
        compose.onNodeWithTag("recovery-done").performScrollTo().performClick()
        waitForTag("two-factor-current")
    }

    @Test
    fun headerSearchFindsEnvelopes() {
        val app = launch()
        waitFor("Boas-vindas, Carla")
        compose.onNodeWithTag("header-search").performClick()
        waitForTag("search-field")
        compose.onNodeWithTag("search-field").performTextInput("Vértice")
        waitForTag("row-$VERTICE")
        capture("17-busca")
        compose.onNodeWithTag("row-$VERTICE").performClick()
        compose.waitUntil(10_000) { app.stack.lastOrNull() == Route.Envelope(VERTICE) }
    }

    @Test
    fun profileMenuHasTheSettingsAndSignOut() {
        val app = launch()
        waitFor("Boas-vindas, Carla")
        compose.onNodeWithTag("header-profile").performClick()
        waitFor("carla@estudioaurora.com.br")
        captureScreen("18-menu-do-perfil")
        compose.onNodeWithTag("profile-menu-sign-out").performClick()
        waitFor("Sair do ODSign neste aparelho?")
        compose.onNodeWithTag("dialog-confirm").performClick()
        compose.waitUntil(10_000) { app.state == SessionState.SignedOut }
    }

    @Test
    @Config(qualifiers = "+night")
    fun darkThemeScreens() {
        launch(dark = true)
        waitFor("Boas-vindas, Carla")
        waitFor("Visão geral")
        capture("19-escuro-inicio")
        openDrawer()
        capture("20-escuro-gaveta")
    }

    @Test
    fun notificationsDeleteOnlyAfterConfirming() {
        launch()
        waitFor("Boas-vindas, Carla")
        compose.onNodeWithTag("header-notifications").performClick()
        waitFor("Ana Souza abriu")
        assertTrue("sem a aba Arquivadas", compose.onAllNodesWithText("Arquivadas").fetchSemanticsNodes().isEmpty())
        compose.onNodeWithTag("notifications-more").performClick()
        compose.onNodeWithTag("notifications-delete-read").performClick()
        waitFor("Excluir as notificações lidas?")
        compose.onNodeWithText("Ana Souza abriu", substring = true).assertExists()
        compose.onNodeWithTag("dialog-confirm").performClick()
        compose.waitUntil(10_000) { compose.onAllNodesWithText("Ana Souza abriu", substring = true).fetchSemanticsNodes().isEmpty() }
        compose.onNodeWithText("Bruno Lima assinou", substring = true).assertExists()
    }

    @Test
    fun signNowOpensTheSigningPage() {
        launch()
        waitFor("Visão geral")
        compose.onNodeWithTag("home").performScrollToNode(hasTestTag("task-$ADITIVO"))
        compose.onNodeWithTag("task-$ADITIVO").performClick()
        waitForTag("sign-now")
        capture("06-assinar-agora")
    }

    @Test
    fun completedEnvelopeHasTheFilesAndTheHistory() {
        val app = launch()
        waitFor("Boas-vindas, Carla")
        app.open(br.com.odsign.core.auth.DeepLink.Envelope(ATLAS))
        waitFor("Documentos assinados")
        capture("07-concluido")
        compose.onNodeWithTag("envelope-more").performClick()
        compose.onNodeWithTag("history").performClick()
        waitFor("Convite enviado")
        capture("08-historico")
    }

    @Test
    fun sendFlowChecksBeforeSending() {
        val app = launch()
        waitFor("Boas-vindas, Carla")
        app.startNewEnvelope()
        waitFor("Enviar para assinatura")
        compose.onNodeWithTag("send-envelope").performClick()
        waitFor("Antes de enviar")
        compose.onNodeWithTag("send-form").performScrollToNode(hasText("Antes de enviar", ignoreCase = true))
        capture("09-enviar-problemas")

        compose.onNodeWithTag("send-form").performScrollToNode(hasTestTag("add-recipient"))
        compose.onNodeWithTag("add-recipient").performClick()
        waitFor("Novo destinatário")
        compose.onNodeWithTag("recipient-name").performTextInput("Ana Souza")
        capture("10-destinatario")
        compose.onNodeWithTag("save-recipient").performClick()
        waitFor("Informe um celular válido com DDD para Ana Souza.")
    }

    @Test
    fun settingsHaveDeletionAndNoPlans() {
        launch()
        waitFor("Boas-vindas, Carla")
        openDrawer()
        compose.onNodeWithTag("nav-settings").performClick()
        waitForTag("settings")
        waitFor("Ajuda e informações")
        capture("11-configuracoes")
        assertTrue("o app não fala de plano nem de contratação", compose.onAllNodesWithText("plano", substring = true, ignoreCase = true).fetchSemanticsNodes().isEmpty())
        compose.onNodeWithTag("settings").performScrollToNode(hasTestTag("delete-account"))
        compose.onNodeWithTag("delete-account").performClick()
        waitFor("Pedir a exclusão da conta")
        capture("12-excluir-conta")
    }

    @Test
    fun loginInactiveAndLockScreens() {
        val app = launch(mock = false)
        waitFor("Do combinado")
        compose.onNodeWithText("Primeiros passos").assertExists()
        capture("00-boas-vindas")
        app.auth.error = "O app é para os usuários das contas do ODSign. Entre com o e-mail de um usuário da sua conta."
        waitFor("O app é para os usuários")
        capture("00-boas-vindas-recusado")
        app.state = SessionState.Inactive("O acesso a esta conta está suspenso no momento. Fale com o administrador da conta.")
        waitFor("Acesso suspenso")
        capture("13-acesso-suspenso")
        app.state = SessionState.SignedIn
        app.isLocked = true
        waitFor("ODSign bloqueado")
        capture("14-bloqueado")
        assertEquals(SessionState.SignedIn, app.state)
    }

    private companion object {
        const val ADITIVO = "0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01"
        const val VERTICE = "1c2d3e4f-5a6b-4c7d-8e9f-0a1b2c3d4e02"
        const val ATLAS = "2d3e4f5a-6b7c-4d8e-9f0a-1b2c3d4e5f03"
    }
}
