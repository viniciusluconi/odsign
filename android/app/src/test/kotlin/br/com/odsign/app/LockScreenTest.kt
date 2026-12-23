package br.com.odsign.app

import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.performTextReplacement
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** Bloqueado pela biometria, nada do app aparece nem recebe toque, nem o que estava numa janela por cima; o que foi digitado fica. */
class LockScreenTest : ScreenTest() {
    private fun lock(app: AppModel) {
        compose.runOnIdle { app.isLocked = true }
        waitFor("ODSign bloqueado")
        compose.waitForIdle()
    }

    private fun unlock(app: AppModel) {
        compose.runOnIdle { app.unlocked() }
        waitUntil { !has("ODSign bloqueado") }
    }

    @Test
    fun openWindowsStayBehindTheLock() {
        val app = launch(TestServer())
        waitFor("Visão geral")
        lock(app)
        assertFalse("o leitor de tela também não acha o Início", has("Visão geral"))
        unlock(app)
        waitFor("Visão geral")

        // O contato aberto numa tela por cima, com um texto já digitado.
        compose.runOnIdle { app.navigate(Destination.CONTACTS) }
        tap("contact-1")
        waitForTag("contact-name")
        compose.onNodeWithTag("contact-name").performTextReplacement("Nome corrigido")
        lock(app)
        assertFalse(hasTag("contact-name"))
        assertFalse(has("Nome corrigido"))
        pressBack()
        unlock(app)
        waitForTag("contact-name")
        assertTrue("o que estava digitado continua", has("Nome corrigido"))

        // A confirmação por cima do contato.
        tap("contact-delete")
        waitFor("Excluir o contato?")
        lock(app)
        assertFalse(has("Excluir o contato?"))
        unlock(app)
        waitFor("Excluir o contato?")
    }

    @Test
    fun menuAndNoticesStayBehindTheLock() {
        val app = launch(TestServer())
        waitFor("Visão geral")
        tap("header-profile")
        waitForTag("profile-menu-sign-out")
        lock(app)
        assertFalse(hasTag("profile-menu-sign-out"))
        compose.runOnIdle { app.show("Não foi possível ler Contrato.pdf.") }
        compose.waitForIdle()
        assertFalse(has("Contrato.pdf"))
        unlock(app)
        waitFor("Contrato.pdf")
        assertEquals(SessionState.SignedIn, app.state)
    }
}
