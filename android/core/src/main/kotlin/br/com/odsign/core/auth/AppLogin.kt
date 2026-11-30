package br.com.odsign.core.auth

import java.net.URI
import java.net.URLDecoder
import java.net.URLEncoder
import java.security.MessageDigest
import java.security.SecureRandom
import java.util.Base64

/**
 * PKCE (RFC 7636) do login do app: o verificador fica só no aparelho; o servidor recebe o desafio S256 no começo e
 * confere o verificador na troca do código pelo token (App\Services\Auth\AppLogins).
 */
data class Pkce(val verifier: String) {
    val challenge: String = challenge(verifier)

    companion object {
        val UNRESERVED: String = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-._~"
        private val random = SecureRandom()

        /** Verificador aleatório de 64 caracteres do conjunto permitido. */
        fun random(): Pkce = Pkce(String(CharArray(64) { UNRESERVED[random.nextInt(UNRESERVED.length)] }))

        /** BASE64URL(SHA-256(verificador)), sem "=". */
        fun challenge(verifier: String): String =
            Base64.getUrlEncoder().withoutPadding().encodeToString(Sha256.hash(verifier.toByteArray(Charsets.UTF_8)))
    }
}

object Sha256 {
    fun hash(message: ByteArray): ByteArray = MessageDigest.getInstance("SHA-256").digest(message)
    fun hex(message: ByteArray): String = hash(message).joinToString("") { "%02x".format(it) }
}

/** Endereços do login do app (o servidor está em App\Services\Auth\AppLogins). */
object AppLogin {
    /** Esquema da volta ao app (intent-filter da MainActivity; quem interceptar o código sem o verificador não o troca). */
    const val CALLBACK_SCHEME = "odsign"

    /**
     * Onde o login começa: /app/entrar com o desafio PKCE, o nome do aparelho e a plataforma (no Android, a tela de login
     * mostra o Continuar com o Google e não mostra o código por SMS).
     */
    fun startUrl(base: String, pkce: Pkce, deviceName: String): String {
        val query = listOf("challenge" to pkce.challenge, "method" to "S256", "aparelho" to deviceName.take(100), "plataforma" to "android")
            .joinToString("&") { (k, v) -> "$k=${URLEncoder.encode(v, "UTF-8").replace("+", "%20")}" }
        return "${base.trimEnd('/')}/app/entrar?$query"
    }

    /** O que voltou do navegador em odsign://entrar. */
    sealed class Callback {
        data class Code(val code: String) : Callback()
        data class Refused(val reason: String) : Callback()
        data object Invalid : Callback()
    }

    fun parse(url: String): Callback {
        val uri = runCatching { URI(url) }.getOrNull() ?: return Callback.Invalid
        if (uri.scheme != CALLBACK_SCHEME) return Callback.Invalid
        val items = query(uri)
        val code = items["code"]
        if (code != null && code.length == 48 && code.all { it.isLetterOrDigit() }) {
            return Callback.Code(code)
        }
        items["erro"]?.let { return Callback.Refused(it) }
        return Callback.Invalid
    }

    /** Texto da recusa (o mesmo de MobileApp::refusalMessage no servidor), sem caminho de contratação. */
    fun refusalMessage(reason: String): String = when (reason) {
        "conta" -> "O app é para os usuários das contas do ODSign. Entre com o e-mail de um usuário da sua conta."
        "bloqueado" -> "Este usuário está bloqueado. Fale com o administrador da conta."
        "celular" -> "Confirme o seu celular antes de usar o app: entre no ODSign pelo navegador e siga o pedido de confirmação."
        else -> "O acesso a esta conta está suspenso no momento. Fale com o administrador da conta."
    }

    internal fun query(uri: URI): Map<String, String> =
        uri.rawQuery?.split("&")?.filter { it.isNotEmpty() }?.associate { pair ->
            URLDecoder.decode(pair.substringBefore("="), "UTF-8") to URLDecoder.decode(pair.substringAfter("=", ""), "UTF-8")
        } ?: emptyMap()
}

/** Para onde um link, um push ou um arquivo aberto leva dentro do app. */
sealed class DeepLink {
    data class Envelope(val id: String) : DeepLink()
    data object Notifications : DeepLink()
    data object Home : DeepLink()

    companion object {
        /** App Link do app.odsign.com.br (os mesmos caminhos do apple-app-site-association e do assetlinks). */
        fun fromUrl(url: String): DeepLink? {
            val uri = runCatching { URI(url) }.getOrNull() ?: return null
            val parts = uri.path.orEmpty().split("/").filter { it.isNotEmpty() }
            if (parts.size >= 2 && parts[0] == "envelopes" && isEnvelopeId(parts[1])) {
                if (parts.size >= 3 && parts[2] in setOf("baixar", "documentos")) return null
                return Envelope(parts[1].lowercase())
            }
            if (parts.firstOrNull() == "notificacoes") return Notifications
            return null
        }

        /** Dados do push (`envelope_id` e `type` do PushNotifications no servidor). */
        fun fromPush(data: Map<String, String?>): DeepLink {
            val id = data["envelope_id"]
            if (id != null && isEnvelopeId(id)) return Envelope(id.lowercase())
            return Notifications
        }

        fun isEnvelopeId(text: String): Boolean = text.length == 36 && text.all { it.isDigit() || it in 'a'..'f' || it in 'A'..'F' || it == '-' }
    }
}
