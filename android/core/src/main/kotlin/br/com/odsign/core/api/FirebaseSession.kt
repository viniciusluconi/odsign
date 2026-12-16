package br.com.odsign.core.api

import kotlinx.serialization.Serializable

/**
 * Sessão do Firebase do aparelho (Fase 3, docs/integracoes/firebase-auth.md): o servidor liga o token do aparelho ao
 * Firebase e o token passa a valer só com o ID token (1 hora), renovado pelo próprio servidor com o refresh token
 * (`POST /api/app/auth/firebase/refresh`), sem o SDK do Firebase.
 */
@Serializable
data class FirebaseSession(val idToken: String, val refreshToken: String, val expiresAtMillis: Long) {
    /** Vence em menos de um minuto: renovar antes de usar. */
    fun expiring(nowMillis: Long): Boolean = expiresAtMillis - nowMillis < 60_000
}

/** A sessão como o servidor devolve (`firebase` no login, na ligação e na renovação). */
@Serializable
data class FirebaseTokens(val idToken: String, val refreshToken: String, val expiresIn: Int = 3600) {
    fun session(nowMillis: Long): FirebaseSession = FirebaseSession(idToken, refreshToken, nowMillis + expiresIn * 1000L)
}

/** Onde o app guarda a sessão do Firebase (cifrada, junto do token do aparelho); null apaga. */
interface FirebaseSessionStore {
    fun loadFirebase(): FirebaseSession?
    fun saveFirebase(session: FirebaseSession?)
}

/** Em memória: testes e prévias. */
class MemoryFirebaseSessionStore(@Volatile var session: FirebaseSession? = null) : FirebaseSessionStore {
    override fun loadFirebase(): FirebaseSession? = session
    override fun saveFirebase(session: FirebaseSession?) {
        this.session = session
    }
}
