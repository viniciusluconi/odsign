package br.com.odsign.core.auth

import br.com.odsign.core.models.TwoFactorChallenge

/** Forma de digitar o código da verificação em duas etapas. */
enum class TwoFactorMode {
    /** Código de 6 dígitos do app autenticador. */
    AUTHENTICATOR,

    /** Código de 6 dígitos enviado pelo WhatsApp (11/12/2026), que o servidor já mandou com o desafio. */
    WHATSAPP,

    /** Um dos códigos de recuperação guardados ao ativar (texto livre). */
    RECOVERY,
}

/**
 * Regras da tela do código da verificação em duas etapas nos apps (docs/modulos/app-login.md), sem nada do Android: as
 * formas do código, os textos e a conferência do que foi digitado antes de ir ao servidor.
 */
class TwoFactorFlow(val challenge: TwoFactorChallenge) {
    /** A forma do desafio, com que a tela abre: o app autenticador ou o WhatsApp. */
    val primary: TwoFactorMode = if (challenge.whatsapp) TwoFactorMode.WHATSAPP else TwoFactorMode.AUTHENTICATOR

    /** "Tentar de outra forma": a forma do desafio ou o código de recuperação, sem a da vez. */
    fun otherWays(current: TwoFactorMode): List<TwoFactorMode> = listOf(primary, TwoFactorMode.RECOVERY) - current

    /** O código do WhatsApp que não saiu com o desafio: o aviso da tela, até o Reenviar. */
    val sendError: String? get() = challenge.sendError?.takeIf { challenge.whatsapp }

    /** O que vale no campo: só dígitos (até 6) no app autenticador; o código de recuperação como foi digitado (até 20). */
    fun normalize(mode: TwoFactorMode, text: String): String = when (mode) {
        TwoFactorMode.RECOVERY -> text.take(MAX_CODE)
        else -> text.filter(Char::isDigit).take(CODE_LENGTH)
    }

    /** Problema do código antes de ir ao servidor, ou nulo. */
    fun problem(mode: TwoFactorMode, code: String): String? = when (mode) {
        TwoFactorMode.RECOVERY -> if (code.isBlank()) "Informe um código de recuperação." else null
        else -> if (code.length == CODE_LENGTH && code.all(Char::isDigit)) null else "Informe o código de $CODE_LENGTH dígitos."
    }

    /** O código vai ao servidor sem os espaços das pontas. */
    fun payload(code: String): String = code.trim()

    /** A frase sob o título. */
    fun message(mode: TwoFactorMode): String = when (mode) {
        TwoFactorMode.AUTHENTICATOR -> "Digite o código de 6 dígitos do app autenticador."
        TwoFactorMode.WHATSAPP -> challenge.phone?.let { "Enviamos um código de 6 dígitos pelo WhatsApp para $it." }
            ?: "Enviamos um código de 6 dígitos pelo WhatsApp para o seu celular."
        TwoFactorMode.RECOVERY -> "Digite um dos códigos de recuperação que você guardou ao ativar a verificação em duas etapas."
    }

    /** Título e linha de apoio de cada forma na lista "Tentar de outra forma". */
    fun wayTitle(mode: TwoFactorMode): String = when (mode) {
        TwoFactorMode.AUTHENTICATOR -> "Usar o app autenticador"
        TwoFactorMode.WHATSAPP -> "Usar o código pelo WhatsApp"
        TwoFactorMode.RECOVERY -> "Usar um código de recuperação"
    }

    fun waySupporting(mode: TwoFactorMode): String = when (mode) {
        TwoFactorMode.AUTHENTICATOR -> "O código de 6 dígitos do app"
        TwoFactorMode.WHATSAPP -> challenge.phone ?: "O código de 6 dígitos enviado"
        TwoFactorMode.RECOVERY -> "Um dos códigos guardados ao ativar"
    }

    companion object {
        const val TITLE = "Verificação em duas etapas"
        const val CODE_LENGTH = 6
        const val MAX_CODE = 20
    }
}
