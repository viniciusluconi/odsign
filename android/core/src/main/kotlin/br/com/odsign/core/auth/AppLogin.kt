package br.com.odsign.core.auth

import java.net.URI

/**
 * Textos do login nas telas do app (docs/modulos/app-login.md). O login antigo pelo navegador com PKCE saiu do app
 * Android; o servidor o mantém para as versões já publicadas.
 */
object AppLogin {
    /**
     * Texto da recusa pelo `code` do 403 (o mesmo de MobileApp::refusalMessage no servidor), sem caminho de contratação.
     * O servidor também manda o `message`, que vale no lugar deste quando vem.
     */
    fun refusalMessage(reason: String): String = when (reason) {
        "conta" -> "O app é para os usuários das contas do ODSign. Entre com o e-mail de um usuário da sua conta."
        "bloqueado" -> "Este usuário está bloqueado. Fale com o administrador da conta."
        "celular" -> "Confirme o seu celular antes de usar o app: entre no ODSign pelo navegador e siga o pedido de confirmação."
        "refused" -> "Não foi possível entrar com esta conta. Tente de novo ou use o e-mail e a senha."
        else -> "O acesso a esta conta está suspenso no momento. Fale com o administrador da conta."
    }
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
