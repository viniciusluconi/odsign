package br.com.odsign.core.models

import br.com.odsign.core.domain.AuthMethod
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.RecipientKind
import br.com.odsign.core.domain.RecipientStatus
import br.com.odsign.core.domain.Slice
import kotlinx.serialization.Serializable

/** Linha da lista de envelopes (`Presenter::envelopeRow` no servidor). */
@Serializable
data class EnvelopeRow(
    val id: String,
    val subject: String,
    val status: String,
    val statusLabel: String,
    /** Nomes dos destinatários, separados por vírgula. */
    val recipients: String,
    /** Andamento das assinaturas, de 0 a 100. */
    val progress: Double,
    /** Quem está com a vez: "me" (a própria pessoa), o nome de alguém ou nada (fora de curso). */
    val waitingFor: String? = null,
    val sender: String? = null,
    val senderId: Int? = null,
    val updatedAt: Date? = null,
    val expiresAt: Date? = null,
    val deleted: Boolean = false,
) {
    val isWaitingForMe: Boolean get() = waitingFor == "me"
    val envelopeStatus: EnvelopeStatus get() = EnvelopeStatus.from(status)
}

/** Envelope completo (`Presenter::envelope` mais o que a pessoa pode fazer nele). */
@Serializable
data class EnvelopeDetail(
    val id: String,
    val subject: String? = null,
    val message: String? = null,
    val status: String,
    val statusLabel: String,
    val signingOrderEnabled: Boolean,
    val currentRoutingOrder: Int? = null,
    val expireEnabled: Boolean? = null,
    val category: String? = null,
    val sender: Person? = null,
    val voidReason: String? = null,
    val finalSha256: String? = null,
    val originalSha256: String? = null,
    val hasFinal: Boolean,
    val proofs: Proofs? = null,
    val createdAt: Date? = null,
    val sentAt: Date? = null,
    val completedAt: Date? = null,
    val voidedAt: Date? = null,
    val declinedAt: Date? = null,
    val expiresAt: Date? = null,
    val updatedAt: Date? = null,
    val documents: List<DocumentInfo>,
    val recipients: List<Recipient>,
    val permissions: Permissions,
    /** Arquivos que podem ser baixados: "signed", "original" e "package". */
    val files: List<String>,
) {
    val envelopeStatus: EnvelopeStatus get() = EnvelopeStatus.from(status)
    val displaySubject: String get() = subject?.takeIf { it.isNotEmpty() } ?: "(sem assunto)"

    /** O rascunho que a pessoa pode enviar continua no site, em Preparar; nulo nos demais envelopes. */
    fun draftAddress(web: String): String? = if (permissions.send) "$web/envelopes/$id/preparar" else null

    /** Quem assina ou visualiza (cópias ficam de fora do andamento). */
    val actionableRecipients: List<Recipient> get() = recipients.filter { it.kind != RecipientKind.CC }

    val progress: Double
        get() {
            val actionable = actionableRecipients
            if (actionable.isEmpty()) return 0.0
            val done = actionable.count { it.recipientStatus.isDone }
            return done.toDouble() / actionable.size * 100
        }
}

@Serializable
data class Person(val name: String? = null, val email: String? = null)

/** Provas da conclusão: carimbo do tempo (FreeTSA) e selo ICP-Brasil da operadora. */
@Serializable
data class Proofs(val timestamp: ProofInfo? = null, val seal: ProofInfo? = null, val `package`: Boolean)

@Serializable
data class ProofInfo(
    val status: String,
    val issued: Boolean,
    val issuedAt: Date? = null,
    val authority: String? = null,
    val development: Boolean? = null,
)

@Serializable
data class DocumentInfo(val id: Int, val name: String, val order: Int? = null, val pages: Int? = null, val size: Long? = null)

@Serializable
data class Recipient(
    val id: Int,
    val type: String,
    val typeLabel: String? = null,
    val name: String? = null,
    val email: String? = null,
    val routingOrder: Int? = null,
    val status: String,
    val statusLabel: String? = null,
    val phone: String? = null,
    val channel: String? = null,
    val authMethod: String? = null,
    val authLabel: String? = null,
    val requireTaxId: Boolean? = null,
    val taxId: String? = null,
    val sentAt: Date? = null,
    val deliveredAt: Date? = null,
    val signedAt: Date? = null,
    val declinedAt: Date? = null,
    val declineReason: String? = null,
) {
    val kind: RecipientKind get() = RecipientKind.from(type) ?: RecipientKind.SIGNER
    val recipientStatus: RecipientStatus get() = RecipientStatus.from(status) ?: RecipientStatus.CREATED
    val deliveryChannel: Channel get() = Channel.from(channel ?: "email") ?: Channel.EMAIL
    val authentication: AuthMethod? get() = authMethod?.let { AuthMethod.from(it) }
    val displayName: String get() = name?.takeIf { it.isNotEmpty() } ?: email ?: PhoneNumber.format(phone)

    /** Contato pelo qual o convite foi: o e-mail ou o celular formatado. */
    val contact: String
        get() = when (deliveryChannel) {
            Channel.EMAIL -> email ?: PhoneNumber.format(phone)
            Channel.WHATSAPP, Channel.SMS -> PhoneNumber.format(phone).ifEmpty { email ?: "" }
        }
}

/** O que a pessoa pode fazer no envelope (decidido pelo servidor). */
@Serializable
data class Permissions(
    val manage: Boolean,
    val send: Boolean,
    val resend: Boolean,
    val void: Boolean,
    val sign: Boolean,
    val audit: Boolean,
)

/** Evento da trilha de auditoria (`Presenter::audit`). */
@Serializable
data class AuditEvent(
    val id: Int,
    val action: String,
    val actionLabel: String,
    val description: String? = null,
    val actorName: String? = null,
    val actorEmail: String? = null,
    val source: String? = null,
    val ip: String? = null,
    val envelopeStatus: String? = null,
    val documentSha256: String? = null,
    val createdAt: Date? = null,
)

@Serializable
data class PageMeta(val page: Int, val perPage: Int, val total: Int, val lastPage: Int) {
    val hasMore: Boolean get() = page < lastPage
}

@Serializable
data class Page<T>(val data: List<T>, val meta: PageMeta) {
    val slice: Slice<T> get() = Slice(data, if (meta.hasMore) (meta.page + 1).toString() else null)
}
