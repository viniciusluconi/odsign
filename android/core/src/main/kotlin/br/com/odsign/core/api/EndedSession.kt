package br.com.odsign.core.api

import kotlinx.serialization.Serializable

/** Uma sessão que já saiu deste aparelho e ainda precisa ser encerrada no servidor (a pessoa saiu sem rede, por exemplo). */
@Serializable
data class EndedSession(val token: String, val firebase: FirebaseSession? = null)

/** Onde o app guarda essas sessões, cifradas, até o servidor confirmar. */
interface EndedSessionStore {
    fun loadEnded(): List<EndedSession>
    fun saveEnded(sessions: List<EndedSession>)
}

/** Em memória: testes e prévias. */
class MemoryEndedSessionStore(@Volatile var sessions: List<EndedSession> = emptyList()) : EndedSessionStore {
    override fun loadEnded(): List<EndedSession> = sessions
    override fun saveEnded(sessions: List<EndedSession>) {
        this.sessions = sessions
    }
}
