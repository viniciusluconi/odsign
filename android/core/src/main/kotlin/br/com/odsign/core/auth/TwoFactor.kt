package br.com.odsign.core.auth

import br.com.odsign.core.models.TwoFactorChallenge

/** Forma de digitar o código da verificação em duas etapas. */
enum class TwoFactorMode {
    /** Código de 6 dígitos do app autenticador (só no método `totp`). */
    AUTHENTICATOR,

    /** Código de 6 dígitos por SMS (no método `sms` ou com o `sms_fallback`); entrar nele pede o envio. */
    SMS,

    /** Um dos códigos de recuperação guardados ao ativar (texto livre). */
    RECOVERY,
}

/**
 * Regras da tela do código da verificação em duas etapas nos apps (docs/modulos/app-login.md), sem nada do Android: as
 * formas que o desafio aceita, a forma inicial, os textos e a conferência do que foi digitado antes de ir ao servidor.
 */
class TwoFactorFlow(val challenge: TwoFactorChallenge) {
    /** A conta usa o SMS como forma principal (o envio sai ao abrir a tela). */
    val usesSms: Boolean get() = challenge.method == SMS_METHOD

    /** Celular mascarado para onde vai o SMS: o do método `sms` ou o da alternativa do `totp`. */
    val smsPhone: String? get() = if (usesSms) challenge.phone else challenge.smsFallback

    /** As formas que o desafio aceita, na ordem da lista "Tentar de outra forma". */
    val modes: List<TwoFactorMode>
        get() = buildList {
            if (!usesSms) add(TwoFactorMode.AUTHENTICATOR)
            if (usesSms || challenge.smsFallback != null) add(TwoFactorMode.SMS)
            add(TwoFactorMode.RECOVERY)
        }

    val initialMode: TwoFactorMode get() = if (usesSms) TwoFactorMode.SMS else TwoFactorMode.AUTHENTICATOR

    /** "Tentar de outra forma": as outras formas aceitas, sem a da vez. */
    fun otherWays(current: TwoFactorMode): List<TwoFactorMode> = modes - current

    /** Entrar na forma pede o envio do código por SMS. */
    fun needsSending(mode: TwoFactorMode): Boolean = mode == TwoFactorMode.SMS

    /** O que vale no campo: só dígitos (até 6) no app e no SMS; o código de recuperação como foi digitado (até 20). */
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

    /** A frase sob o título, com o celular mascarado no SMS. */
    fun message(mode: TwoFactorMode, sent: Boolean): String = when (mode) {
        TwoFactorMode.AUTHENTICATOR -> "Digite o código de 6 dígitos do app autenticador."
        TwoFactorMode.SMS -> {
            val phone = smsPhone
            when {
                phone == null -> if (sent) "Enviamos um código por SMS para o seu celular." else "Vamos enviar um código por SMS para o seu celular."
                sent -> "Enviamos um código por SMS para $phone."
                else -> "Vamos enviar um código por SMS para $phone."
            }
        }
        TwoFactorMode.RECOVERY -> "Digite um dos códigos de recuperação que você guardou ao ativar a verificação em duas etapas."
    }

    /** Título e linha de apoio de cada forma na lista "Tentar de outra forma". */
    fun wayTitle(mode: TwoFactorMode): String = when (mode) {
        TwoFactorMode.AUTHENTICATOR -> "Usar o app autenticador"
        TwoFactorMode.SMS -> "Receber código por SMS"
        TwoFactorMode.RECOVERY -> "Usar um código de recuperação"
    }

    fun waySupporting(mode: TwoFactorMode): String? = when (mode) {
        TwoFactorMode.AUTHENTICATOR -> "O código de 6 dígitos do app"
        TwoFactorMode.SMS -> smsPhone?.let { "Para $it" }
        TwoFactorMode.RECOVERY -> "Um dos códigos guardados ao ativar"
    }

    companion object {
        const val TITLE = "Verificação em duas etapas"
        const val CODE_LENGTH = 6
        const val MAX_CODE = 20
        private const val SMS_METHOD = "sms"
    }
}
