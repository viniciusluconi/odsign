package br.com.odsign.core.domain

import br.com.odsign.core.models.AiMention
import br.com.odsign.core.models.AiNote
import br.com.odsign.core.models.AiSuggestion
import br.com.odsign.core.models.Capabilities
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.MeUser

/**
 * As sugestões da IA na lista de destinatários, com as regras de Preparar no site (`applyAi`): quem já está na lista ganha só o
 * motivo, você mesmo vira o Incluir-me, os demais entram com a forma de envio do preenchimento manual, e nada do que a pessoa digitou
 * é apagado nem trocado.
 */
object AiFill {
    /** O envelope vai até 50 pessoas (o limite do servidor). */
    const val MAX_RECIPIENTS = 50
    const val FAILED = "Não consegui ler os destinatários deste documento. Preencha abaixo."
    const val NOBODY = "A IA não encontrou quem assina neste documento. Preencha abaixo."

    /** Etapas mostradas enquanto a IA lê, por tempo; a última espera o resultado, para nunca parecer pronto antes da hora. */
    val steps = listOf("Abrindo o documento", "Entendendo o tipo de documento", "Encontrando quem assina", "Preenchendo nome, CPF e contato", "Escolhendo a forma de envio")
    const val STEP_MILLIS = 2_500L
    const val POLL_MILLIS = 1_500L

    /** Quanto a tela espera a IA antes de cair no manual (o servidor desiste em 60 s). */
    const val TIMEOUT_MILLIS = 75_000L

    fun step(elapsed: Long): Int = (elapsed / STEP_MILLIS).toInt().coerceIn(0, steps.lastIndex)

    /** A lista com esta sugestão; nula quando a pessoa não cabe no envelope. */
    fun adding(suggestion: AiSuggestion, to: List<DraftRecipient>, me: MeUser?, capabilities: Capabilities?, whatsapp: Boolean = false): List<DraftRecipient>? {
        val s = suggestion
        val note = AiNote(
            reason = s.represents?.takeIf { it !in s.reason }?.let { "${s.reason} · Representa $it" } ?: s.reason,
            excerpt = s.excerpt, page = s.page, taxId = s.taxIdFormatted, check = s.check,
        )
        val existing = to.indexOfFirst { samePerson(it.name, s.name) && !conflicts(it, s) }.takeIf { it >= 0 }
            ?: to.indexOfFirst { it.name.isBlank() && (sameEmail(it, s) || samePhone(it, s)) }
        if (existing >= 0) return to.toMutableList().also { it[existing] = it[existing].copy(ai = note) }
        if (to.size >= MAX_RECIPIENTS) return null

        val roles = s.roles.take(DraftRecipient.MAX_ROLES)
        val self = me != null && !whatsapp && (s.email?.lowercase() == me.email.lowercase() || (s.email == null && s.phone == null && samePerson(me.name, s.name)))
        val person = if (self) {
            DraftRecipient(name = me!!.name, email = me.email, channel = Channel.EMAIL)
        } else {
            DraftRecipient(name = s.name.orEmpty(), email = if (whatsapp) "" else s.email.orEmpty(), phone = PhoneNumber.editable(s.phone), channel = channel(s, capabilities, whatsapp))
        }.copy(signAs = roles, signAsLabel = s.roleLabel.orEmpty())
        // Você mesmo entra com os seus dados: não há campo da IA a conferir, só o papel.
        val filled = note.copy(
            check = if (self) note.check.filter { it == "roles" } else note.check,
            name = person.name, email = person.email, phone = person.phone, signAs = roles,
        )
        return to + person.copy(ai = filled)
    }

    /** Citado que a IA deixou de fora: Adicionar traz a pessoa para a lista, só com o nome; nula quando não cabe. */
    fun adding(mention: AiMention, to: List<DraftRecipient>, capabilities: Capabilities?, whatsapp: Boolean = false): List<DraftRecipient>? {
        if (to.size >= MAX_RECIPIENTS) return null
        return to + DraftRecipient(name = mention.name, channel = if (whatsapp) Channel.WHATSAPP else capabilities?.defaultChannel ?: Channel.EMAIL)
    }

    fun omittedTitle(count: Int): String = if (count == 1) "Falta 1 pessoa que assina este documento" else "Faltam $count pessoas que assinam este documento"

    /**
     * Com celular, a forma padrão pelo celular (WhatsApp, quando disponível; senão, SMS); só com e-mail, ou com a forma padrão por
     * e-mail, o e-mail.
     */
    private fun channel(s: AiSuggestion, capabilities: Capabilities?, whatsapp: Boolean): Channel {
        if (whatsapp) return Channel.WHATSAPP
        val byEmail = s.email != null && (capabilities?.defaultChannel ?: Channel.EMAIL) == Channel.EMAIL
        if (s.phone == null || byEmail) return Channel.EMAIL
        return listOf(Channel.WHATSAPP, Channel.SMS).firstOrNull { capabilities?.isAvailable(it) == true } ?: Channel.EMAIL
    }

    private fun samePerson(a: String?, b: String?): Boolean =
        !a.isNullOrBlank() && !b.isNullOrBlank() && ContactSuggestions.simple(a) == ContactSuggestions.simple(b)

    /** O mesmo nome com outro e-mail ou celular é outra pessoa. */
    private fun conflicts(r: DraftRecipient, s: AiSuggestion): Boolean =
        (s.email != null && r.email.isNotBlank() && !sameEmail(r, s)) || (s.phone != null && r.phone.isNotBlank() && !samePhone(r, s))

    private fun sameEmail(r: DraftRecipient, s: AiSuggestion): Boolean = s.email != null && r.email.trim().lowercase() == s.email.lowercase()

    private fun samePhone(r: DraftRecipient, s: AiSuggestion): Boolean = s.phone != null && r.normalizedPhone == PhoneNumber.normalize(PhoneNumber.editable(s.phone))
}
