package br.com.odsign.core.models

import kotlinx.serialization.Serializable

/*
 * Preencher com IA (24/12/2026, docs/integracoes/anthropic.md): a leitura dos documentos do envelope em montagem, que o app manda só
 * depois da resposta da pessoa à pergunta. As regras de aplicar as sugestões estão em `domain/AiFill`.
 */

/** A leitura (`/ai-readings`): `reading`, `done` ou `failed`, com as sugestões e quem foi só citado. */
@Serializable
data class AiReading(
    val id: Int,
    val status: String,
    val documentType: String? = null,
    val recipients: List<AiSuggestion> = emptyList(),
    /** Pessoas que assinam e não couberam na resposta. */
    val omitted: Int = 0,
    val mentioned: List<AiMention> = emptyList(),
    val error: String? = null,
) {
    val isDone: Boolean get() = status == "done"
    val isReading: Boolean get() = status == "reading"
}

/** Quem assina, com o motivo; o que o documento (ou a agenda da conta) não traz vem nulo. */
@Serializable
data class AiSuggestion(
    val name: String? = null,
    val taxIdFormatted: String? = null,
    val email: String? = null,
    val phone: String? = null,
    val roles: List<String> = emptyList(),
    val roleLabel: String? = null,
    val represents: String? = null,
    val reason: String = "Assina o documento",
    val page: Int? = null,
    val excerpt: String? = null,
    /** Os campos lidos com dúvida: `name`, `email`, `phone`, `roles` e `tax_id`. */
    val check: List<String> = emptyList(),
)

/** Citado no documento que não assina, com o motivo. */
@Serializable
data class AiMention(val name: String, val reason: String)

/** Papel de quem assina (`me.sign_roles`): o código e o nome do site. */
@Serializable
data class SignRole(val key: String, val label: String)

/** O que a IA leu do documento sobre um destinatário, para a pessoa conferir. Fica só na tela: nunca vai no envio. */
data class AiNote(
    val reason: String,
    val excerpt: String? = null,
    val page: Int? = null,
    val taxId: String? = null,
    val check: List<String> = emptyList(),
    /** Como a IA preencheu: mudou o campo, o pedido de conferir some. */
    val name: String = "",
    val email: String = "",
    val phone: String = "",
    val signAs: List<String> = emptyList(),
) {
    /** O trecho lido, com a página. */
    val quote: String? get() = excerpt?.let { text -> "“$text”" + (page?.let { " (pág. $it)" } ?: "") }

    /** O CPF ou CNPJ lido, ou o aviso de que ele não confere. */
    val taxIdNotice: String?
        get() = when {
            taxId != null -> "CPF/CNPJ no documento: $taxId"
            "tax_id" in check -> "O CPF/CNPJ do documento não confere: quem assina informa o número antes de assinar."
            else -> null
        }
}
