package br.com.odsign.core.models

import kotlinx.serialization.Serializable

/**
 * Login, cadastro e senha nas telas do app (docs/modulos/app-login.md): `/api/app/auth/…` e `/api/app/signup…`, sem
 * token. Toda entrada bem-sucedida devolve o token do aparelho e o mesmo Me de `GET /api/app/me`.
 */

/** O que a tela de login mostra (`GET /api/app/auth/options?platform=android`). */
@Serializable
data class AuthOptions(
    val signup: Boolean = false,
    val passwordReset: Boolean = true,
    /** Nulo quando o Continuar com o Google não está pronto. No Android, o client_id é o do cliente Web (serverClientId). */
    val google: GoogleOptions? = null,
    val apple: Boolean = false,
    val termsUrl: String? = null,
    val privacyUrl: String? = null,
    val passwordMin: Int = 6,
)

@Serializable
data class GoogleOptions(val clientId: String)

/** Resposta das entradas (`status`): entrou, falta a senha para ligar o Google, ou falta criar a conta. */
sealed class AuthResult {
    data class SignedIn(val session: SessionResponse) : AuthResult()

    /** O e-mail já tem conta e ainda não está ligado a este Google: o app pede a senha e repete a mesma chamada. */
    data class Confirm(val email: String, val message: String?) : AuthResult()

    /** Não há conta com o e-mail: o cadastro abre com o e-mail travado e manda o `identity` (vale por 60 minutos). */
    data class Signup(val identity: String, val email: String, val firstName: String?, val lastName: String?) : AuthResult()

    /**
     * A conta usa a verificação em duas etapas: o login responde 403 com `code: two_factor` e o desafio; o app pede o
     * código e manda `POST /api/app/auth/two-factor` (docs/modulos/app-login.md, seção "Verificação em duas etapas").
     */
    data class TwoFactor(val challenge: TwoFactorChallenge) : AuthResult()
}

/**
 * Desafio da verificação em duas etapas (403 com `code: two_factor`): o código vem do app autenticador, do WhatsApp (já
 * enviado com o desafio, 11/12/2026: `phone` mascarado, `resend_in` até o Reenviar e `send_error` quando não saiu) ou é
 * um de recuperação. Sem `method`, ou com uma forma desconhecida, é o app autenticador.
 */
@Serializable
data class TwoFactorChallenge(
    val challenge: String,
    val expiresIn: Int = 600,
    val message: String? = null,
    val method: String = "totp",
    val phone: String? = null,
    val resendIn: Int = 0,
    val sendError: String? = null,
) {
    /** O código vai pelo WhatsApp. */
    val whatsapp: Boolean get() = method == "whatsapp"
}

/** Outro código da verificação em duas etapas pelo WhatsApp (`POST /api/app/auth/two-factor/whatsapp`). */
@Serializable
data class TwoFactorCodeSent(
    val status: String = "sent",
    val phone: String? = null,
    val resendIn: Int = 60,
)

/** Forma crua das respostas com `status`, convertida em [AuthResult]. */
@Serializable
data class AuthResponse(
    val status: String,
    val token: String? = null,
    val data: Me? = null,
    val email: String? = null,
    val message: String? = null,
    val identity: String? = null,
    val firstName: String? = null,
    val lastName: String? = null,
) {
    fun result(): AuthResult = when (status) {
        "signed_in" -> AuthResult.SignedIn(SessionResponse(requireNotNull(token) { "token" }, requireNotNull(data) { "data" }))
        "confirm" -> AuthResult.Confirm(requireNotNull(email) { "email" }, message)
        "signup" -> AuthResult.Signup(requireNotNull(identity) { "identity" }, requireNotNull(email) { "email" }, firstName, lastName)
        else -> throw IllegalArgumentException("status desconhecido: $status")
    }
}

/** Código enviado por e-mail (senha nova e cadastro, com o endereço em [masked]): validade e espera para reenviar, em minutos e segundos. */
@Serializable
data class CodeSent(
    val message: String? = null,
    val masked: String? = null,
    val ttl: Int = 10,
    val resendIn: Int = 60,
)

/** Etapa 2 do cadastro: falta o código enviado ao e-mail ou, pelo Google (e-mail já confirmado), a conta foi criada. */
sealed class SignupProgress {
    data class Code(val sent: CodeSent) : SignupProgress()
    data class SignedIn(val result: AuthResult.SignedIn) : SignupProgress()
}

/** Forma crua da etapa 2: com `status` é a entrada; sem ele, o código enviado. */
@Serializable
data class SignupDetailsResponse(
    val status: String? = null,
    val token: String? = null,
    val data: Me? = null,
    val message: String? = null,
    val masked: String? = null,
    val ttl: Int = 10,
    val resendIn: Int = 60,
) {
    fun progress(): SignupProgress = when (status) {
        null -> SignupProgress.Code(CodeSent(message, masked, ttl, resendIn))
        "signed_in" -> SignupProgress.SignedIn(
            AuthResult.SignedIn(SessionResponse(requireNotNull(token) { "token" }, requireNotNull(data) { "data" })),
        )
        else -> throw IllegalArgumentException("status desconhecido: $status")
    }
}

/** Etapa 1 do cadastro: o `signup` (opaco) segue nas próximas etapas; com `identity`, a etapa 2 não pede senha. */
@Serializable
data class SignupStarted(val signup: String, val email: String, val identity: Boolean = false)
