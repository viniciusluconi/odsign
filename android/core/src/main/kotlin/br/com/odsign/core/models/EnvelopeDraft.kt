package br.com.odsign.core.models

import br.com.odsign.core.api.MultipartForm
import br.com.odsign.core.domain.AuthMethod
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.EmailAddress
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.PlainText
import br.com.odsign.core.domain.RecipientKind
import java.util.UUID

/** Arquivo escolhido para o envelope (PDF, imagem ou Word, como no site). */
data class UploadFile(
    val id: String = UUID.randomUUID().toString(),
    val filename: String,
    val mimeType: String,
    val data: ByteArray,
    val pages: Int? = null,
) {
    val fileExtension: String get() = filename.substringAfterLast('.', "").lowercase()

    /** Nome sem a extensão, para sugerir o assunto do envelope. */
    val baseName: String get() = if (filename.contains('.')) filename.substringBeforeLast('.') else filename

    override fun equals(other: Any?): Boolean = other is UploadFile && other.id == id
    override fun hashCode(): Int = id.hashCode()

    companion object {
        fun mimeType(extension: String): String = when (extension.lowercase()) {
            "pdf" -> "application/pdf"
            "jpg", "jpeg" -> "image/jpeg"
            "png" -> "image/png"
            "doc" -> "application/msword"
            "docx" -> "application/vnd.openxmlformats-officedocument.wordprocessingml.document"
            else -> "application/octet-stream"
        }

        /** Extensão a partir do tipo, para arquivos que chegam sem nome (Compartilhar de outros apps). */
        fun extension(mimeType: String?): String? = when (mimeType?.lowercase()) {
            "application/pdf" -> "pdf"
            "image/jpeg", "image/jpg" -> "jpg"
            "image/png" -> "png"
            "application/msword" -> "doc"
            "application/vnd.openxmlformats-officedocument.wordprocessingml.document" -> "docx"
            else -> null
        }
    }
}

/** Destinatário do novo envelope. */
data class DraftRecipient(
    val id: String = UUID.randomUUID().toString(),
    val name: String = "",
    val email: String = "",
    val phone: String = "",
    val kind: RecipientKind = RecipientKind.SIGNER,
    val channel: Channel = Channel.EMAIL,
    val authMethod: AuthMethod = AuthMethod.LINK,
    val requireTaxId: Boolean = true,
    /** Aceite via WhatsApp: além da assinatura pelo WhatsApp, pede a foto do documento pessoal (16/12/2026). */
    val whatsappDocument: Boolean = false,
) {
    val normalizedPhone: String? get() = PhoneNumber.normalize(phone)

    /**
     * O contato escolhido nas sugestões troca a pessoa toda. Com celular, o convite vai pelo WhatsApp ou SMS já escolhido ou
     * pelo disponível; sem celular, ou com o código por e-mail, pelo e-mail. O contato só com o nome não muda a forma de envio.
     */
    fun filledWith(contact: Contact, capabilities: Capabilities?): DraftRecipient {
        val filled = copy(name = contact.name, email = contact.email.orEmpty(), phone = PhoneNumber.editable(contact.phone))
        if (filled.email.isEmpty() && filled.phone.isEmpty()) return filled
        val default = capabilities?.defaultChannel ?: Channel.EMAIL
        val keepsEmail = filled.email.isNotEmpty() && (authMethod == AuthMethod.EMAIL || (channel == Channel.EMAIL && default == Channel.EMAIL))
        val byPhone = if (channel != Channel.EMAIL) channel else listOf(Channel.WHATSAPP, Channel.SMS).firstOrNull { capabilities?.isAvailable(it) == true }
        val to = if (filled.phone.isEmpty() || keepsEmail) Channel.EMAIL else byPhone ?: Channel.EMAIL
        return filled.copy(channel = to, authMethod = if (to != Channel.EMAIL && authMethod == AuthMethod.EMAIL) AuthMethod.LINK else authMethod)
    }

    /** Problemas deste destinatário, com as mesmas regras do servidor (o servidor confere de novo). */
    fun problems(capabilities: Capabilities?): List<String> {
        val problems = mutableListOf<String>()
        val who = if (name.isBlank()) "o destinatário" else name
        if (name.isBlank()) {
            problems += "Informe o nome do destinatário."
        }
        if (channel == Channel.EMAIL || email.isNotBlank()) {
            if (!EmailAddress.isValid(email)) {
                problems += if (channel == Channel.EMAIL) "Informe um e-mail válido para $who." else "Confira o e-mail de $who."
            }
        }
        if (normalizedPhone == null) {
            if (channel.needsPhone || (kind.signs && (authMethod == AuthMethod.SMS || authMethod == AuthMethod.WHATSAPP))) {
                problems += "Informe um celular válido com DDD para $who."
            } else if (phone.isNotBlank()) {
                problems += "Confira o celular de $who, com o DDD."
            }
        }
        if (capabilities != null && !capabilities.isAvailable(channel)) {
            problems += capabilities.option(channel)?.reason ?: "O envio por ${channel.label} não está disponível."
        }
        if (kind.signs) {
            authMethod.problem(channel, hasPhone = normalizedPhone != null)?.let { problems += it }
            if (capabilities != null && !capabilities.isAvailable(authMethod)) {
                problems += "${authMethod.label}: ${capabilities.option(authMethod)?.reason ?: "indisponível."}"
            }
        }
        return problems
    }

    /** No Aceite via WhatsApp: o nome e o celular (o convite e a assinatura vão pelo WhatsApp). */
    fun whatsappProblems(): List<String> {
        val who = if (name.isBlank()) "o destinatário" else name
        return buildList {
            if (name.isBlank()) add("Informe o nome do destinatário.")
            if (normalizedPhone == null) add("Informe um celular válido com DDD para $who.")
        }
    }

    companion object {
        fun fromRecent(recent: RecentRecipient): DraftRecipient = DraftRecipient(
            name = recent.name,
            email = recent.email.orEmpty(),
            phone = PhoneNumber.editable(recent.phone),
            channel = Channel.from(recent.channel ?: "email") ?: Channel.EMAIL,
            authMethod = AuthMethod.from(recent.authMethod ?: "link") ?: AuthMethod.LINK,
        )
    }
}

/** Novo envelope montado no app: documentos, destinatários e mensagem (sem campos, como a tela Preparar do site). */
data class EnvelopeDraft(
    val subject: String = "",
    val message: String = "",
    val signingOrder: Boolean = false,
    val files: List<UploadFile> = emptyList(),
    val recipients: List<DraftRecipient> = emptyList(),
    /** Aceite via WhatsApp (o item do menu, 16/12/2026): um documento, cada pessoa pelo WhatsApp, com a assinatura por lá. */
    val whatsapp: Boolean = false,
) {
    /** Problemas do envelope inteiro (vazio = pronto para enviar). */
    fun problems(capabilities: Capabilities?): List<String> {
        val problems = mutableListOf<String>()
        if (files.isEmpty()) {
            problems += "Adicione pelo menos um documento."
        } else if (whatsapp && files.size > 1) {
            problems += "A assinatura pelo WhatsApp aceita um documento só."
        }
        if (capabilities != null) {
            if (files.size > capabilities.maxFiles) {
                problems += "Envie até ${capabilities.maxFiles} documentos por envelope."
            }
            for (file in files) {
                if (file.data.size > capabilities.maxFileBytes) {
                    problems += "${file.filename} passa de ${capabilities.maxFileMb} MB."
                }
            }
            if (files.sumOf { it.data.size.toLong() } > capabilities.maxTotalBytes) {
                problems += "Os documentos somam mais de ${capabilities.maxTotalMb} MB. Envie arquivos menores ou em envelopes separados."
            }
            for (file in files) {
                if (file.fileExtension !in capabilities.fileTypes) {
                    problems += "${file.filename}: formato não aceito (${capabilities.fileTypes.joinToString(", ") { it.uppercase() }})."
                }
            }
        }
        val trimmed = subject.trim()
        if (trimmed.isEmpty()) {
            problems += "Dê um assunto ao envelope."
        } else if (PlainText.count(subject) > PlainText.SUBJECT) {
            problems += "O assunto pode ter até 100 caracteres."
        }
        if (recipients.isEmpty()) {
            problems += "Adicione pelo menos um destinatário."
        } else if (recipients.none { it.kind.signs }) {
            problems += "Adicione pelo menos uma pessoa que assina."
        }
        for (recipient in recipients) {
            problems += if (whatsapp) recipient.whatsappProblems() else recipient.problems(capabilities)
        }
        return problems
    }

    /** Formulário do POST /api/app/envelopes (o envio sai junto: send=1). */
    fun multipartForm(boundary: String = "ODSign-${UUID.randomUUID()}"): MultipartForm {
        val form = MultipartForm(boundary)
        form.add("subject", subject.trim())
        val text = message.trim()
        if (text.isNotEmpty()) {
            form.add("message", text)
        }
        form.add("signing_order", if (signingOrder) "1" else "0")
        form.add("send", "1")
        if (whatsapp) {
            form.add("mode", "whatsapp")
        }
        recipients.forEachIndexed { index, recipient ->
            val prefix = "recipients[$index]"
            form.add("$prefix[name]", recipient.name.trim())
            form.add("$prefix[type]", recipient.kind.raw)
            form.add("$prefix[channel]", if (whatsapp) Channel.WHATSAPP.raw else recipient.channel.raw)
            form.add("$prefix[routing_order]", (if (signingOrder) index + 1 else 1).toString())
            val email = recipient.email.trim()
            if (email.isNotEmpty()) {
                form.add("$prefix[email]", email)
            }
            PhoneNumber.sendable(recipient.phone)?.let { form.add("$prefix[phone]", it) }
            if (whatsapp && recipient.kind.signs) {
                form.add("$prefix[auth_methods][0]", "whatsapp_sign")
                if (recipient.whatsappDocument) form.add("$prefix[auth_methods][1]", "document")
                form.add("$prefix[require_tax_id]", "1")
            } else if (recipient.kind.signs) {
                form.add("$prefix[auth_method]", recipient.authMethod.raw)
                form.add("$prefix[require_tax_id]", if (recipient.requireTaxId) "1" else "0")
            }
        }
        files.forEachIndexed { index, file ->
            form.addFile("files[$index]", file.data, file.filename, file.mimeType)
        }
        return form
    }
}
