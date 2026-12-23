package br.com.odsign.core

import br.com.odsign.core.domain.Arrivals
import br.com.odsign.core.domain.DraftStage
import br.com.odsign.core.domain.SessionStage
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** O que chega de fora do app (arquivo, link, aviso tocado) em cada momento da sessão e de Preparar. */
class ArrivalsTest {
    @Test
    fun fileOpensPrepareOrWaits() {
        fun file(session: SessionStage, draft: DraftStage = DraftStage.NONE, canSend: Boolean = true) = Arrivals.file(session, draft, canSend)
        assertEquals(Arrivals.File.START, file(SessionStage.READY))
        assertEquals("entra no envelope que já está aberto", Arrivals.File.ADD, file(SessionStage.READY, DraftStage.EDITING))
        assertEquals("também no Preparar vazio, no modo dele", Arrivals.File.ADD, file(SessionStage.READY, DraftStage.EMPTY))
        assertEquals(Arrivals.File.WAIT_FOR_SENDING, file(SessionStage.READY, DraftStage.SENDING))
        assertEquals(Arrivals.File.REFUSE, file(SessionStage.READY, canSend = false))
        assertEquals("o app abriu pelo Compartilhar: espera a conta, sem pedir login", Arrivals.File.WAIT, file(SessionStage.STARTING, canSend = false))
        assertEquals(Arrivals.File.WAIT, file(SessionStage.SUSPENDED, canSend = false))
        assertEquals(Arrivals.File.SIGN_IN, file(SessionStage.SIGNED_OUT, canSend = false))
        assertEquals("sem a conta carregada, o aviso é o da rede, não o do perfil", Arrivals.File.WAIT_FOR_CONNECTION, file(SessionStage.WITHOUT_ACCOUNT, canSend = false))
        // Só o recusado se perde; o que espera fica guardado.
        assertEquals(listOf(Arrivals.File.START, Arrivals.File.ADD, Arrivals.File.REFUSE), Arrivals.File.entries.filterNot { it.waits })
        assertEquals(null, Arrivals.File.WAIT.message)
        assertTrue(Arrivals.File.SIGN_IN.message!!.contains("Entre na sua conta"))
        assertFalse(Arrivals.File.WAIT_FOR_CONNECTION.message!!.contains("administrador"))
    }

    @Test
    fun linkNeverDiscardsTheEnvelopeWithoutAsking() {
        assertEquals(Arrivals.Link.OPEN, Arrivals.link(SessionStage.READY, DraftStage.NONE))
        assertEquals("nada escolhido, nada a perder", Arrivals.Link.OPEN, Arrivals.link(SessionStage.READY, DraftStage.EMPTY))
        assertEquals(Arrivals.Link.ASK, Arrivals.link(SessionStage.READY, DraftStage.EDITING))
        assertEquals("espera o envio terminar", Arrivals.Link.WAIT, Arrivals.link(SessionStage.READY, DraftStage.SENDING))
        assertEquals("sem rede, a tela abre com o Tentar de novo", Arrivals.Link.OPEN, Arrivals.link(SessionStage.WITHOUT_ACCOUNT, DraftStage.NONE))
        for (session in listOf(SessionStage.STARTING, SessionStage.SIGNED_OUT, SessionStage.SUSPENDED)) {
            for (draft in DraftStage.entries) assertEquals("$session, $draft", Arrivals.Link.WAIT, Arrivals.link(session, draft))
        }
    }
}
