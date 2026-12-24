package br.com.odsign.core.models

import br.com.odsign.core.domain.AuthMethod
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.PhoneNumber
import kotlinx.serialization.Serializable

/** Quem está no app e o que pode fazer (`GET /api/app/me`). Sem plano nem preço: o app é igual para todos. */
@Serializable
data class Me(
    val user: MeUser,
    val account: MeAccount,
    val capabilities: Capabilities,
    val notifications: NotificationSummary,
    val links: AppLinks,
    /** Sessão do Firebase do aparelho (Fase 3): active, available (o app liga) ou off; ausente nas respostas antigas. */
    val firebaseSession: String? = null,
    /** Os itens do menu do site na gaveta (16/12/2026); ausente nas respostas antigas. */
    val features: AppFeatures = AppFeatures(),
    /** Os papéis de quem assina, com os nomes do site; vazio no servidor que ainda não os manda, e a escolha não aparece. */
    val signRoles: List<SignRole> = emptyList(),
)

@Serializable
data class MeUser(
    val id: Int,
    val name: String,
    val email: String,
    val role: String,
    val roleLabel: String,
    val isAdmin: Boolean,
    val canSend: Boolean,
) {
    /** Até duas iniciais, para o avatar. */
    val initials: String get() = Initials.of(name)
}

@Serializable
data class MeAccount(val id: Int? = null, val name: String? = null)

@Serializable
data class Capabilities(
    val authMethods: List<CapabilityOption>,
    val channels: List<CapabilityOption>,
    val fileTypes: List<String>,
    val maxFiles: Int,
    val maxFileMb: Int,
    /** Todos os documentos juntos, num envio só; 28 no servidor que ainda não informa, que para um pouco antes dos 30. */
    val maxTotalMb: Int = 28,
) {
    fun option(method: AuthMethod): CapabilityOption? = authMethods.firstOrNull { it.key == method.raw }
    fun option(channel: Channel): CapabilityOption? = channels.firstOrNull { it.key == channel.raw }
    fun isAvailable(method: AuthMethod): Boolean = option(method)?.available ?: (method == AuthMethod.LINK)
    fun isAvailable(channel: Channel): Boolean = option(channel)?.available ?: (channel == Channel.EMAIL)

    /** Forma de envio de um destinatário novo: WhatsApp, quando disponível para a conta; senão, e-mail (como no site). */
    val defaultChannel: Channel get() = if (isAvailable(Channel.WHATSAPP)) Channel.WHATSAPP else Channel.EMAIL

    /**
     * Formas de autenticação que aparecem para o destinatário: só as disponíveis (o código por e-mail, só com o envio por
     * e-mail) e a já escolhida, para dar para trocar.
     */
    fun visibleMethods(channel: Channel, selected: AuthMethod): List<AuthMethod> =
        AuthMethod.entries.filter { it == selected || (isAvailable(it) && (it != AuthMethod.EMAIL || channel == Channel.EMAIL)) }

    val maxFileBytes: Long get() = maxFileMb.toLong() * 1024 * 1024
    val maxTotalBytes: Long get() = maxTotalMb.toLong() * 1024 * 1024
}

@Serializable
data class CapabilityOption(val key: String, val label: String, val available: Boolean, val reason: String? = null)

@Serializable
data class AppLinks(
    val web: String,
    val help: String,
    val terms: String,
    val privacy: String,
    /** Plano e cobrança no site, só para o administrador (decisão do dono, 16/12/2026). */
    val plan: String? = null,
)

/** Início (`GET /api/app/home`). */
@Serializable
data class HomeData(
    val overview: HomeOverview,
    val tasks: List<EnvelopeRow>,
    /** Últimos envelopes (desde 02/12/2026): os 5 mais recentes que a pessoa enviou ou assinou. */
    val recent: List<EnvelopeRow>,
    /** Uso do mês do administrador de conta com limite, sem plano nem preço (regra das lojas); null nos demais. */
    val usage: HomeUsage? = null,
) {
    /** Ver todos no cartão Aguardando você: o Início traz só os primeiros, e a lista da situação tem os outros. */
    val offersAllTasks: Boolean get() = tasks.size >= 5
}

/** Envelopes enviados no mês e o limite da conta. */
@Serializable
data class HomeUsage(val used: Int, val limit: Int) {
    val ratio: Float get() = if (limit <= 0) 0f else (used.toFloat() / limit).coerceIn(0f, 1f)
    val full: Boolean get() = limit > 0 && used >= limit
    val near: Boolean get() = !full && ratio >= 0.8f
}

@Serializable
data class HomeOverview(val action: Int, val waiting: Int, val expiring: Int, val completed: Int, val drafts: Int)

/** Destinatário dos últimos envelopes, para preencher com um toque (`GET /api/app/recipients`). */
@Serializable
data class RecentRecipient(
    val name: String,
    val email: String? = null,
    val phone: String? = null,
    val channel: String? = null,
    val authMethod: String? = null,
) {
    val id: String get() = (email ?: phone ?: name).lowercase()
    val subtitle: String get() = email ?: PhoneNumber.format(phone)
}

/** Resposta do login do app: o token do aparelho (mostrado uma única vez) e quem entrou. */
@Serializable
data class SessionResponse(val token: String, val data: Me)

@Serializable
data class DeviceState(val pushEnabled: Boolean, val pushRegistered: Boolean)

/** Dados do aparelho e do push enviados ao servidor (`PUT /api/app/device`); o que for nulo não muda. */
@Serializable
data class DeviceUpdate(
    val platform: String? = null,
    val pushToken: String? = null,
    val pushEnvironment: String? = null,
    val pushEnabled: Boolean? = null,
    val name: String? = null,
    val model: String? = null,
    val osVersion: String? = null,
    val appVersion: String? = null,
)

/** Iniciais do avatar: a primeira letra do primeiro e do último nome. */
object Initials {
    fun of(name: String): String {
        val parts = name.split(" ").filter { it.isNotEmpty() }
        val letters = listOfNotNull(parts.firstOrNull(), if (parts.size > 1) parts.last() else null).map { it.first() }
        return letters.joinToString("") { it.uppercase() }
    }
}
