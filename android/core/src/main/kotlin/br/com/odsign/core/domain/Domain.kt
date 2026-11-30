package br.com.odsign.core.domain

/** Tom de cor de uma situação ou aviso (as cores de feedback do app: success, danger, warning, info; accent é o ultramar). */
enum class Tone(val raw: String) {
    ACCENT("accent"),
    SUCCESS("success"),
    DANGER("danger"),
    WARNING("warning"),
    INFO("info"),
    NEUTRAL("neutral");

    companion object {
        fun from(raw: String?): Tone = entries.firstOrNull { it.raw == raw } ?: NEUTRAL
    }
}

/** Situação do envelope, com os nomes da tela do site (pílula: Concluído em Selo, Rascunho/Anulado em cinza, em curso em névoa). */
enum class EnvelopeStatus(val raw: String, val label: String, val tone: Tone) {
    CREATED("created", "Rascunho", Tone.NEUTRAL),
    SENT("sent", "Em curso", Tone.ACCENT),
    DELIVERED("delivered", "Em curso", Tone.ACCENT),
    CORRECT("correct", "A corrigir", Tone.ACCENT),
    COMPLETED("completed", "Concluído", Tone.SUCCESS),
    DECLINED("declined", "Recusado", Tone.DANGER),
    VOIDED("voided", "Anulado", Tone.NEUTRAL),
    EXPIRED("expired", "Expirado", Tone.WARNING),
    UNKNOWN("unknown", "—", Tone.NEUTRAL);

    val isInProgress: Boolean get() = this == SENT || this == DELIVERED || this == CORRECT

    companion object {
        fun from(raw: String?): EnvelopeStatus = entries.firstOrNull { it.raw == raw } ?: UNKNOWN
    }
}

/** Situação de cada destinatário. */
enum class RecipientStatus(val raw: String, val label: String, val tone: Tone, val icon: String) {
    CREATED("created", "Aguardando", Tone.NEUTRAL, "Clock"),
    SENT("sent", "Enviado", Tone.NEUTRAL, "Send"),
    DELIVERED("delivered", "Visualizou", Tone.ACCENT, "Eye"),
    SIGNED("signed", "Assinou", Tone.SUCCESS, "CircleCheck"),
    COMPLETED("completed", "Concluído", Tone.SUCCESS, "CircleCheck"),
    DECLINED("declined", "Recusou", Tone.DANGER, "CircleX");

    val isDone: Boolean get() = this == SIGNED || this == COMPLETED

    companion object {
        fun from(raw: String?): RecipientStatus? = entries.firstOrNull { it.raw == raw }
    }
}

/** Papel do destinatário no envio pelo app (o site tem também a assinatura presencial, que fica fora do app). */
enum class RecipientKind(val raw: String, val label: String) {
    SIGNER("signer", "Assina"),
    VIEWER("viewer", "Só visualiza"),
    CC("cc", "Recebe uma cópia");

    val signs: Boolean get() = this == SIGNER

    companion object {
        fun from(raw: String?): RecipientKind? = entries.firstOrNull { it.raw == raw }
    }
}

/** Forma de envio do convite. */
enum class Channel(val raw: String, val label: String, val icon: String) {
    EMAIL("email", "E-mail", "Mail"),
    WHATSAPP("whatsapp", "WhatsApp", "brand-whatsapp"),
    SMS("sms", "SMS", "MessageSquareText");

    val needsPhone: Boolean get() = this != EMAIL

    companion object {
        fun from(raw: String?): Channel? = entries.firstOrNull { it.raw == raw }
    }
}

/** Forma de autenticação do signatário (`recipients.auth_method`), como na tela Preparar do site. */
enum class AuthMethod(val raw: String, val label: String, val detail: String, val icon: String) {
    LINK("link", "Link pessoal", "Abre o link pessoal e confirma a assinatura.", "Link2"),
    SIGNATURE("signature", "Assinatura manuscrita", "Desenha a assinatura na tela.", "PenLine"),
    EMAIL("email", "Código por e-mail", "Digita um código de 6 dígitos enviado por e-mail.", "Mail"),
    SMS("sms", "Código por SMS", "Digita um código de 6 dígitos enviado por SMS.", "MessageSquareText"),
    WHATSAPP("whatsapp", "Código pelo WhatsApp", "Digita um código de 6 dígitos enviado pelo WhatsApp.", "brand-whatsapp"),
    DOCUMENT("document", "Documento pessoal", "Fotografa a frente e o verso do documento.", "IdCard"),
    SELFIE("selfie", "Selfie com documento", "Tira uma selfie segurando o documento.", "ScanFace");

    /** Por que a forma não serve para este destinatário (regras do site), ou nulo. */
    fun problem(channel: Channel, hasPhone: Boolean): String? = when {
        this == EMAIL && channel != Channel.EMAIL -> "O código por e-mail só funciona com o envio por e-mail."
        (this == SMS || this == WHATSAPP) && !hasPhone -> "Informe o celular para enviar o código."
        else -> null
    }

    companion object {
        fun from(raw: String?): AuthMethod? = entries.firstOrNull { it.raw == raw }
    }
}

/** Filtros da tela Envelopes (`?filter=` da API do app). */
enum class EnvelopeFilter(val raw: String, val label: String, val emptyMessage: String) {
    ALL("all", "Todos", "Nenhum envelope por aqui ainda."),
    ACTION("action", "Para você", "Nada aguardando a sua assinatura."),
    WAITING("waiting", "Em curso", "Nenhum envelope em curso."),
    COMPLETED("completed", "Concluídos", "Nenhum envelope concluído."),
    DRAFTS("drafts", "Rascunhos", "Nenhum rascunho."),
    ENDED("ended", "Encerrados", "Nenhum envelope recusado, anulado ou expirado.");

    companion object {
        fun from(raw: String?): EnvelopeFilter? = entries.firstOrNull { it.raw == raw }
    }
}

/** Arquivos da conclusão (`GET /api/app/envelopes/{id}/files/{kind}`). */
enum class EnvelopeFile(val raw: String, val label: String, val detail: String, val icon: String) {
    SIGNED("signed", "Documento assinado", "O documento com a trilha de assinaturas.", "BadgeCheck"),
    ORIGINAL("original", "Documento original", "O documento como foi enviado.", "FileText"),
    PACKAGE("package", "Pacote com as provas (.zip)", "Trilha completa, documentos e provas de integridade.", "Archive"),
}
