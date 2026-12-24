package br.com.odsign.core.models

import br.com.odsign.core.domain.EmailAddress
import br.com.odsign.core.domain.PhoneNumber
import kotlinx.serialization.Serializable

/*
 * O menu do site e as Configurações da pessoa no app (16/12/2026, docs/modulos/app-menu-e-configuracoes.md): perfil,
 * senha, verificação em duas etapas, pastas, modelos, contatos e relatórios.
 */

/** Um item do menu: disponível ou, fora do plano, o nome do plano mais barato que tem (o cadeado do site). */
@Serializable
data class FeatureItem(val available: Boolean = false, val locked: String? = null, val reason: String? = null)

/** Aceite via WhatsApp: além do disponível, o código (`off` e `not_ready` escondem o item) e o motivo. */
@Serializable
data class WhatsAppFeature(val available: Boolean = false, val locked: String? = null, val code: String? = null, val reason: String? = null) {
    /** O item aparece: disponível, com cadeado ou com um motivo que a página explica (sem mensagens no mês…). */
    val shown: Boolean get() = available || locked != null || (code != null && code != "off" && code != "not_ready")
}

@Serializable
data class AppFeatures(
    val templates: FeatureItem = FeatureItem(),
    val contacts: FeatureItem = FeatureItem(),
    val reports: FeatureItem = FeatureItem(),
    val folders: FeatureItem = FeatureItem(),
    val whatsappSigning: WhatsAppFeature = WhatsAppFeature(),
    /** Preencher com IA: sem leituras no mês, indisponível com o motivo; desligada (ou no servidor antigo), sem motivo, e nada aparece. */
    val aiRecipients: FeatureItem = FeatureItem(),
)

/** Meu perfil e o estado da Segurança (`GET /profile`). */
@Serializable
data class Profile(
    val name: String,
    val email: String,
    val phone: String? = null,
    val phoneVerified: Boolean = false,
    /** O e-mail novo esperando o código (ou nulo). */
    val emailChange: String? = null,
    val twoFactor: TwoFactorState,
    /** A ativação em andamento (só nas respostas de `/two-factor/totp` e `/whatsapp`). */
    val setup: TwoFactorSetup? = null,
    /** Os códigos de recuperação, uma vez só (na ativação e ao gerar novos). */
    val recoveryCodes: List<String> = emptyList(),
)

@Serializable
data class TwoFactorState(
    val enabled: Boolean = false,
    /** `totp` (app autenticador) ou `whatsapp`; nulo desativada. */
    val method: String? = null,
    val phone: String? = null,
    val whatsappAvailable: Boolean = false,
    val required: Boolean = false,
    val codesLeft: Int = 0,
) {
    val usesWhatsApp: Boolean get() = method == "whatsapp"
}

/** A ativação: a chave e o endereço otpauth do app autenticador, ou o celular do WhatsApp. */
@Serializable
data class TwoFactorSetup(
    val method: String,
    val secret: String? = null,
    val uri: String? = null,
    val phone: String? = null,
    val resendIn: Int? = null,
)

/** Resposta com a mensagem para o aviso e o conteúdo. */
@Serializable
data class MessageData<T>(val message: String? = null, val data: T)

/** Pasta da pessoa no submenu de Envelopes (`f{id}` no filtro da lista). */
@Serializable
data class Folder(val id: Int, val key: String, val name: String, val count: Int = 0)

@Serializable
data class TemplateRow(
    val id: String,
    val name: String,
    val description: String? = null,
    val owner: String? = null,
    val roles: List<String> = emptyList(),
    val documents: Int = 0,
    val uses: Int = 0,
    val updatedAt: String? = null,
)

@Serializable
data class TemplateDocument(val id: Int, val name: String, val pages: Int? = null)

/** Um papel do modelo (quem assina, recebe a cópia ou visualiza). */
@Serializable
data class TemplateRole(
    val id: Int,
    val role: String,
    val type: String = "signer",
    val name: String? = null,
    val email: String? = null,
    val phone: String? = null,
    val channel: String? = null,
    val authMethod: String? = null,
    val routingOrder: Int? = null,
)

@Serializable
data class TemplateDetail(
    val id: String,
    val name: String,
    val description: String? = null,
    val owner: String? = null,
    val roles: List<String> = emptyList(),
    val documents: Int = 0,
    val uses: Int = 0,
    val subject: String? = null,
    val message: String? = null,
    val signingOrder: Boolean = false,
    val documentsList: List<TemplateDocument> = emptyList(),
    val recipients: List<TemplateRole> = emptyList(),
)

/** Quem recebe em Usar modelo; o `id` é o do papel que a pessoa ocupa (TemplateRole), nulo no modelo só com o documento. */
@Serializable
data class TemplateRecipient(val name: String, val email: String? = null, val phone: String? = null, val channel: String = "email", val id: Int? = null)

@Serializable
data class Contact(
    val id: Int,
    val name: String,
    val email: String? = null,
    val phone: String? = null,
    val taxId: String? = null,
    val company: String? = null,
)

/** O formulário do contato (adicionar e editar), como a pessoa digitou. */
data class ContactInput(val name: String = "", val email: String = "", val phone: String = "", val taxId: String = "", val company: String = "") {
    constructor(contact: Contact) : this(
        contact.name, contact.email.orEmpty(), PhoneNumber.editable(contact.phone), contact.taxId.orEmpty(), contact.company.orEmpty(),
    )

    /** O que corrigir antes de salvar, por campo (o servidor confere de novo, inclusive o CPF ou CNPJ). */
    val problems: Map<String, String>
        get() = buildMap {
            if (name.isBlank()) put("name", "Informe o nome do contato.")
            if (email.isNotBlank() && !EmailAddress.isValid(email)) put("email", "Informe um e-mail válido.")
            if (phone.isNotBlank() && PhoneNumber.normalize(phone) == null) put("phone", "Informe um celular válido com DDD.")
        }

    /** O corpo do `POST` e do `PUT /contacts`: o campo em branco não vai, e o servidor o limpa. */
    val body: ContactBody
        get() {
            fun clean(text: String) = text.trim().ifEmpty { null }
            return ContactBody(name.trim(), clean(email), PhoneNumber.sendable(phone), clean(taxId), clean(company))
        }
}

/** Contato a salvar (o servidor confere e guarda sem pontuação). */
@Serializable
data class ContactBody(val name: String, val email: String? = null, val phone: String? = null, val taxId: String? = null, val company: String? = null)

@Serializable
data class ReportTotals(
    val sent: Int = 0,
    val completed: Int = 0,
    val inProgress: Int = 0,
    val declined: Int = 0,
    val voided: Int = 0,
    val expired: Int = 0,
    val drafts: Int = 0,
    val completionRate: Double? = null,
    val avgHours: Double? = null,
)

@Serializable
data class ReportDay(val date: String, val sent: Int = 0, val completed: Int = 0)

@Serializable
data class Report(val days: Int, val totals: ReportTotals, val series: List<ReportDay> = emptyList())
