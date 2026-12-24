package br.com.odsign.core.mock

import br.com.odsign.core.domain.AuthMethod
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.domain.RecipientStatus
import br.com.odsign.core.models.AiMention
import br.com.odsign.core.models.AiReading
import br.com.odsign.core.models.AiSuggestion
import br.com.odsign.core.models.AppLinks
import br.com.odsign.core.models.AppNotification
import br.com.odsign.core.models.AuditEvent
import br.com.odsign.core.models.Capabilities
import br.com.odsign.core.models.CapabilityOption
import br.com.odsign.core.models.DocumentInfo
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.HomeData
import br.com.odsign.core.models.HomeOverview
import br.com.odsign.core.models.HomeUsage
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.ReportDay
import br.com.odsign.core.models.ReportTotals
import br.com.odsign.core.models.Report
import br.com.odsign.core.models.TwoFactorState
import br.com.odsign.core.models.Profile
import br.com.odsign.core.models.Contact
import br.com.odsign.core.models.TemplateRole
import br.com.odsign.core.models.TemplateDocument
import br.com.odsign.core.models.TemplateDetail
import br.com.odsign.core.models.Folder
import br.com.odsign.core.models.WhatsAppFeature
import br.com.odsign.core.models.FeatureItem
import br.com.odsign.core.models.AppFeatures
import br.com.odsign.core.models.MeAccount
import br.com.odsign.core.models.MeUser
import br.com.odsign.core.models.NotificationSummary
import br.com.odsign.core.models.Permissions
import br.com.odsign.core.models.Person
import br.com.odsign.core.models.ProofInfo
import br.com.odsign.core.models.Proofs
import br.com.odsign.core.models.RecentRecipient
import br.com.odsign.core.models.Recipient
import br.com.odsign.core.models.SignRole
import java.time.Instant

/** Dados fictícios do app (prévias, testes de interface e capturas da Play Store). Nenhuma pessoa ou empresa real. */
object SampleData {
    fun date(days: Double, now: Instant = Instant.now()): Instant = now.plusMillis((days * 86_400_000).toLong())

    val me = Me(
        user = MeUser(7, "Carla Dias", "carla@estudioaurora.com.br", "admin", "Administrador", isAdmin = true, canSend = true),
        account = MeAccount(3, "Estúdio Aurora Arquitetura"),
        capabilities = Capabilities(
            authMethods = AuthMethod.entries.map { CapabilityOption(it.raw, it.label, true, null) },
            channels = Channel.entries.map { CapabilityOption(it.raw, it.label, true, null) },
            fileTypes = listOf("pdf", "jpg", "jpeg", "png", "doc", "docx"),
            maxFiles = 10,
            maxFileMb = 25,
            maxTotalMb = 30,
        ),
        notifications = NotificationSummary(unseen = 2, unread = 3),
        links = AppLinks(
            "https://app.odsign.com.br", "https://ajuda.odsign.com.br", "https://odsign.com.br/termos-de-uso", "https://odsign.com.br/privacidade",
            plan = "https://app.odsign.com.br/configuracoes/plano",
        ),
        features = AppFeatures(
            templates = FeatureItem(available = true),
            contacts = FeatureItem(available = true),
            reports = FeatureItem(available = true),
            folders = FeatureItem(available = true),
            whatsappSigning = WhatsAppFeature(available = true),
        ),
        signRoles = listOf(
            SignRole("party", "Parte"), SignRole("contractor", "Contratante"), SignRole("contractee", "Contratada"), SignRole("witness", "Testemunha"),
            SignRole("surety", "Fiador"), SignRole("lessor", "Locador"), SignRole("lessee", "Locatário"), SignRole("legal_representative", "Representante legal"),
            SignRole("other", "Outro"),
        ),
    )

    /** A conta com o Preencher com IA ligado: a pergunta aparece a cada documento adicionado. */
    val meWithAi: Me = me.copy(features = me.features.copy(aiRecipients = FeatureItem(available = true)))

    /** A leitura de exemplo: quem está na agenda, quem falta conferir, uma testemunha sem nome e um citado. */
    val aiReading = AiReading(
        id = 1, status = "done", documentType = "Contrato de prestação de serviços",
        recipients = listOf(
            AiSuggestion(
                name = "Ana Souza", taxIdFormatted = "529.982.247-25", email = "ana.souza@grupovertice.com.br", phone = "5511987654311", roles = listOf("contractor", "legal_representative"),
                represents = "Grupo Vértice", reason = "Contratante na qualificação (pág. 1) e assina na pág. 6", page = 1, excerpt = "representada por ANA SOUZA, brasileira, CPF 529.982.247-25",
            ),
            AiSuggestion(name = "Marcos Teixeira", roles = listOf("surety"), reason = "Fiador na cláusula 9ª (pág. 4) e assina na pág. 6", page = 4, excerpt = "figura como fiador MARCOS TEIXEIRA", check = listOf("name", "tax_id")),
            AiSuggestion(roles = listOf("witness"), reason = "Testemunha 1 sem nome no documento", page = 6),
        ),
        mentioned = listOf(AiMention("Dr. Carlos Lima", "Advogado da contratada, não assina")),
    )

    /** Pastas, modelos, contatos, perfil e relatórios do servidor falso (16/12/2026). */
    val folders = listOf(Folder(1, "f1", "Clientes", 2), Folder(2, "f2", "Fornecedores", 1))

    val templates = listOf(
        TemplateDetail(
            "7a1b2c3d-0000-4000-8000-000000000001", "Contrato de prestação de serviços", "Modelo padrão para novos clientes", "Carla Dias",
            listOf("Cliente", "Testemunha"), 1, 12, "Contrato de prestação de serviços", "Segue o contrato para a sua assinatura.", true,
            listOf(TemplateDocument(1, "Contrato de prestação de serviços.pdf", 6)),
            listOf(TemplateRole(11, "Cliente", channel = "email", authMethod = "link", routingOrder = 1), TemplateRole(12, "Testemunha", channel = "email", authMethod = "link", routingOrder = 2)),
        ),
        TemplateDetail(
            "7a1b2c3d-0000-4000-8000-000000000002", "Termo de confidencialidade", null, "Carla Dias", listOf("Parte"), 1, 4,
            "Termo de confidencialidade", null, false, listOf(TemplateDocument(2, "Termo de confidencialidade.pdf", 3)),
            listOf(TemplateRole(21, "Parte", channel = "email", authMethod = "signature", routingOrder = 1)),
        ),
    )

    val contacts = listOf(
        Contact(1, "Ana Souza", "ana.souza@grupovertice.com.br", "5511987654311", null, "Grupo Vértice"),
        Contact(2, "Bruno Lima", "bruno@grupovertice.com.br", null, null, "Grupo Vértice"),
        Contact(3, "Marcos Teixeira", "marcos@cafebrasilia.com.br", "5561991234567", null, "Café Brasília"),
    )

    val profile = Profile(
        name = "Carla Dias", email = "carla@estudioaurora.com.br", phone = "+55 11 98765-4300", phoneVerified = true,
        twoFactor = TwoFactorState(enabled = false, whatsappAvailable = true, phone = "+55 11 •••••-4300"),
    )

    fun report(days: Int): Report = Report(
        days,
        ReportTotals(sent = 18, completed = 12, inProgress = 4, declined = 1, voided = 1, expired = 0, drafts = 2, completionRate = 67.0, avgHours = 26.5),
        (0 until days).map { ReportDay("d$it", sent = (it * 7 + 3) % 4, completed = (it * 5 + 1) % 3) },
    )

    data class SeedPerson(val name: String, val email: String, val status: RecipientStatus, val channel: Channel, val auth: AuthMethod)

    data class Seed(
        val id: String,
        val subject: String,
        val status: EnvelopeStatus,
        val people: List<SeedPerson>,
        val updated: Double,
        val expires: Double?,
        val sender: String,
    )

    val seeds: List<Seed> = listOf(
        Seed(
            "0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01", "Aditivo contratual nº 2 — Obra Vila Madalena", EnvelopeStatus.DELIVERED,
            listOf(
                SeedPerson("Carla Dias", "carla@estudioaurora.com.br", RecipientStatus.DELIVERED, Channel.EMAIL, AuthMethod.SIGNATURE),
                SeedPerson("Rafael Nunes", "rafael@construtoravertice.com.br", RecipientStatus.CREATED, Channel.WHATSAPP, AuthMethod.SMS),
            ),
            -0.02, 6.0, "Marina Costa",
        ),
        Seed(
            "1c2d3e4f-5a6b-4c7d-8e9f-0a1b2c3d4e02", "Contrato de prestação de serviços — Grupo Vértice", EnvelopeStatus.SENT,
            listOf(
                SeedPerson("Bruno Lima", "bruno@grupovertice.com.br", RecipientStatus.SIGNED, Channel.EMAIL, AuthMethod.EMAIL),
                SeedPerson("Ana Souza", "ana.souza@grupovertice.com.br", RecipientStatus.DELIVERED, Channel.WHATSAPP, AuthMethod.SELFIE),
            ),
            -0.1, 3.0, "Carla Dias",
        ),
        Seed(
            "2d3e4f5a-6b7c-4d8e-9f0a-1b2c3d4e5f03", "Termo de confidencialidade — Projeto Atlas", EnvelopeStatus.COMPLETED,
            listOf(
                SeedPerson("Diego Alves", "diego@atlasengenharia.com.br", RecipientStatus.SIGNED, Channel.EMAIL, AuthMethod.LINK),
                SeedPerson("Júlia Prado", "julia@atlasengenharia.com.br", RecipientStatus.SIGNED, Channel.EMAIL, AuthMethod.DOCUMENT),
            ),
            -0.4, null, "Carla Dias",
        ),
        Seed(
            "3e4f5a6b-7c8d-4e9f-0a1b-2c3d4e5f6a04", "Proposta comercial 2026 — Café Brasília", EnvelopeStatus.SENT,
            listOf(SeedPerson("Marcos Teixeira", "marcos@cafebrasilia.com.br", RecipientStatus.SENT, Channel.SMS, AuthMethod.SMS)),
            -1.2, 12.0, "Carla Dias",
        ),
        Seed(
            "4f5a6b7c-8d9e-4f0a-1b2c-3d4e5f6a7b05", "Contrato de locação — Sala 304", EnvelopeStatus.COMPLETED,
            listOf(
                SeedPerson("Helena Rocha", "helena.rocha@imobiliariaatrio.com.br", RecipientStatus.SIGNED, Channel.EMAIL, AuthMethod.SIGNATURE),
                SeedPerson("Carla Dias", "carla@estudioaurora.com.br", RecipientStatus.SIGNED, Channel.EMAIL, AuthMethod.LINK),
            ),
            -2.5, null, "Carla Dias",
        ),
        Seed(
            "5a6b7c8d-9e0f-4a1b-2c3d-4e5f6a7b8c06", "Procuração para registro em cartório", EnvelopeStatus.DECLINED,
            listOf(SeedPerson("Otávio Ramos", "otavio@exemplo.com.br", RecipientStatus.DECLINED, Channel.EMAIL, AuthMethod.EMAIL)),
            -3.1, null, "Carla Dias",
        ),
        Seed(
            "6b7c8d9e-0f1a-4b2c-3d4e-5f6a7b8c9d07", "Autorização de uso de imagem — Ensaio fachada", EnvelopeStatus.VOIDED,
            listOf(SeedPerson("Lívia Martins", "livia@exemplo.com.br", RecipientStatus.SENT, Channel.WHATSAPP, AuthMethod.LINK)),
            -5.0, null, "Carla Dias",
        ),
        Seed(
            "7c8d9e0f-1a2b-4c3d-4e5f-6a7b8c9d0e08", "Contrato de trabalho — Estágio em projetos", EnvelopeStatus.EXPIRED,
            listOf(SeedPerson("Pedro Henrique", "pedro.h@exemplo.com.br", RecipientStatus.DELIVERED, Channel.EMAIL, AuthMethod.LINK)),
            -9.0, -1.0, "Carla Dias",
        ),
        Seed(
            "8d9e0f1a-2b3c-4d4e-5f6a-7b8c9d0e1f09", "Acordo de parceria — Programa de indicação", EnvelopeStatus.CREATED,
            listOf(SeedPerson("Sofia Almeida", "sofia@parceiros.com.br", RecipientStatus.CREATED, Channel.EMAIL, AuthMethod.LINK)),
            -12.0, null, "Carla Dias",
        ),
    )

    fun rows(now: Instant = Instant.now()): List<EnvelopeRow> = seeds.map { row(it, now) }

    fun row(seed: Seed, now: Instant): EnvelopeRow {
        val done = seed.people.count { it.status.isDone }
        val waiting = if (seed.status.isInProgress) seed.people.firstOrNull { !it.status.isDone } else null
        return EnvelopeRow(
            id = seed.id,
            subject = seed.subject,
            status = seed.status.raw,
            statusLabel = seed.status.label,
            recipients = seed.people.joinToString(", ") { it.name },
            progress = if (seed.people.isEmpty()) 0.0 else done.toDouble() / seed.people.size * 100,
            waitingFor = waiting?.let { if (it.email == me.user.email) "me" else it.name },
            sender = seed.sender,
            senderId = if (seed.sender == me.user.name) me.user.id else 11,
            updatedAt = date(seed.updated, now),
            expiresAt = seed.expires?.let { date(it, now) },
        )
    }

    fun detail(id: String, now: Instant = Instant.now()): EnvelopeDetail? {
        val seed = seeds.firstOrNull { it.id == id } ?: return null
        val row = row(seed, now)
        val mine = seed.sender == me.user.name
        val recipients = seed.people.mapIndexed { index, person ->
            Recipient(
                id = 100 + index, type = "signer", typeLabel = "Assina", name = person.name, email = person.email, routingOrder = index + 1,
                status = person.status.raw, statusLabel = person.status.label,
                phone = if (person.channel == Channel.EMAIL) null else "55119876543$index$index", channel = person.channel.raw,
                authMethod = person.auth.raw, authLabel = person.auth.label, requireTaxId = true,
                taxId = if (person.status.isDone) "123.456.789-09" else null,
                sentAt = if (seed.status == EnvelopeStatus.CREATED) null else date(seed.updated - 1, now),
                deliveredAt = if (person.status in setOf(RecipientStatus.DELIVERED, RecipientStatus.SIGNED, RecipientStatus.DECLINED)) date(seed.updated - 0.5, now) else null,
                signedAt = if (person.status.isDone) date(seed.updated, now) else null,
                declinedAt = if (person.status == RecipientStatus.DECLINED) date(seed.updated, now) else null,
                declineReason = if (person.status == RecipientStatus.DECLINED) "Os dados do outorgado estão incorretos." else null,
            )
        }
        val pending = recipients.firstOrNull { it.email == me.user.email && !it.recipientStatus.isDone && seed.status.isInProgress }
        val completed = seed.status == EnvelopeStatus.COMPLETED
        return EnvelopeDetail(
            id = seed.id, subject = seed.subject, message = "Olá! Segue o documento para assinatura. Qualquer dúvida, estou à disposição.",
            status = seed.status.raw, statusLabel = seed.status.label, signingOrderEnabled = true, currentRoutingOrder = 1,
            expireEnabled = seed.expires != null, category = null,
            sender = Person(seed.sender, if (mine) me.user.email else "marina@estudioaurora.com.br"),
            voidReason = if (seed.status == EnvelopeStatus.VOIDED) "Documento enviado com o endereço errado." else null,
            finalSha256 = if (completed) "9f2c4e1b7a6d5c3e8f0a1b2c3d4e5f60718293a4b5c6d7e8f9012a3b4c5d6e7f" else null,
            originalSha256 = "3b1f0c9e8d7a6b5c4d3e2f1a0b9c8d7e6f5a4b3c2d1e0f9a8b7c6d5e4f3a2b1c",
            hasFinal = completed,
            proofs = if (completed) Proofs(ProofInfo("issued", true, date(seed.updated, now), "FreeTSA", false), null, true) else Proofs(null, null, false),
            createdAt = date(seed.updated - 1.1, now),
            sentAt = if (seed.status == EnvelopeStatus.CREATED) null else date(seed.updated - 1, now),
            completedAt = if (completed) date(seed.updated, now) else null,
            voidedAt = if (seed.status == EnvelopeStatus.VOIDED) date(seed.updated, now) else null,
            declinedAt = if (seed.status == EnvelopeStatus.DECLINED) date(seed.updated, now) else null,
            expiresAt = row.expiresAt, updatedAt = row.updatedAt,
            documents = listOf(DocumentInfo(900, "${seed.subject}.pdf", 1, 4, 286_720)),
            recipients = recipients,
            permissions = Permissions(
                manage = mine, send = mine && seed.status == EnvelopeStatus.CREATED, resend = mine && seed.status.isInProgress,
                void = mine && seed.status.isInProgress, sign = pending != null, audit = mine,
            ),
            files = if (completed) listOf("signed", "original", "package") else listOf("original"),
        )
    }

    fun home(now: Instant = Instant.now()): HomeData {
        val all = rows(now)
        return HomeData(
            overview = HomeOverview(
                action = all.count { it.isWaitingForMe },
                waiting = all.count { it.envelopeStatus.isInProgress && it.sender == me.user.name },
                expiring = 1,
                completed = all.count { it.envelopeStatus == EnvelopeStatus.COMPLETED },
                drafts = all.count { it.envelopeStatus == EnvelopeStatus.CREATED },
            ),
            tasks = all.filter { it.isWaitingForMe },
            recent = all.filter { it.envelopeStatus != EnvelopeStatus.CREATED }.take(5),
            usage = HomeUsage(used = 3, limit = 10),
        )
    }

    fun notifications(now: Instant = Instant.now()): List<AppNotification> = listOf(
        AppNotification(6, "envelope.signed", "envelopes", "Envelopes", "PenLine", "accent", "Bruno Lima", "Bruno Lima assinou “Contrato de prestação de serviços — Grupo Vértice”", "Aguardando Ana Souza.", "/envelopes/${seeds[1].id}", read = false, seen = false, createdAt = date(-0.1, now), envelopeId = seeds[1].id),
        AppNotification(5, "envelope.action_required", "action", "Para você", "FilePen", "accent", "Marina Costa", "Marina Costa enviou “Aditivo contratual nº 2 — Obra Vila Madalena” para você assinar", "Disponível até ${Formatting.date(date(6.0, now))}.", "/envelopes/${seeds[0].id}", read = false, seen = false, createdAt = date(-0.02, now), envelopeId = seeds[0].id),
        AppNotification(4, "envelope.completed", "envelopes", "Envelopes", "FileCheck", "success", null, "“Termo de confidencialidade — Projeto Atlas” foi concluído", "Todos assinaram. O documento assinado já pode ser baixado.", "/envelopes/${seeds[2].id}", read = false, seen = true, createdAt = date(-0.4, now), envelopeId = seeds[2].id),
        AppNotification(3, "envelope.viewed", "envelopes", "Envelopes", "Eye", "neutral", "Ana Souza", "Ana Souza abriu “Contrato de prestação de serviços — Grupo Vértice”", null, "/envelopes/${seeds[1].id}", read = true, seen = true, createdAt = date(-0.6, now), envelopeId = seeds[1].id),
        AppNotification(2, "envelope.declined", "envelopes", "Envelopes", "CircleX", "danger", "Otávio Ramos", "Otávio Ramos recusou “Procuração para registro em cartório”", "Motivo: Os dados do outorgado estão incorretos. O envelope foi encerrado.", "/envelopes/${seeds[5].id}", read = true, seen = true, createdAt = date(-3.1, now), envelopeId = seeds[5].id),
        AppNotification(1, "envelope.expiring", "envelopes", "Envelopes", "AlarmClock", "warning", null, "“Contrato de prestação de serviços — Grupo Vértice” expira em ${Formatting.date(date(3.0, now))}", "Aguardando Ana Souza.", "/envelopes/${seeds[1].id}", read = true, seen = true, createdAt = date(-4.0, now), envelopeId = seeds[1].id),
    )

    fun audit(id: String, now: Instant = Instant.now()): List<AuditEvent> {
        val detail = detail(id, now) ?: return emptyList()
        val events = mutableListOf(
            AuditEvent(1, "created", "Registrado", "O envelope foi criado por ${detail.sender?.name ?: "Carla Dias"}", detail.sender?.name, detail.sender?.email, "app", "177.12.34.56", "created", null, detail.createdAt),
            AuditEvent(2, "sent", "Convite enviado", "O envelope foi enviado", detail.sender?.name, detail.sender?.email, "app", "177.12.34.56", "sent", detail.originalSha256, detail.sentAt),
        )
        detail.recipients.forEachIndexed { index, recipient ->
            recipient.deliveredAt?.let {
                events += AuditEvent(10 + index, "viewed", "Visualizado", "${recipient.displayName} abriu o envelope", recipient.name, recipient.email, "web", "189.40.10.${20 + index}", detail.status, null, it)
            }
            recipient.signedAt?.let {
                events += AuditEvent(20 + index, "signed", "Assinado", "${recipient.displayName} assinou (${recipient.authLabel ?: "link pessoal"})", recipient.name, recipient.email, "web", "189.40.10.${20 + index}", detail.status, null, it)
            }
        }
        return events.sortedBy { it.createdAt ?: Instant.MIN }
    }

    val recentRecipients: List<RecentRecipient> = listOf(
        RecentRecipient("Bruno Lima", "bruno@grupovertice.com.br", null, "email", "email"),
        RecentRecipient("Ana Souza", "ana.souza@grupovertice.com.br", "5511987654300", "whatsapp", "selfie"),
        RecentRecipient("Helena Rocha", "helena.rocha@imobiliariaatrio.com.br", null, "email", "signature"),
        RecentRecipient("Marcos Teixeira", null, "5561998765432", "sms", "sms"),
    )

    /** PDF mínimo de uma página ("Documento de exemplo"), para a prévia sem servidor. */
    val pdf: ByteArray by lazy {
        val content = "BT /F1 18 Tf 72 720 Td (Documento de exemplo - ODSign) Tj ET"
        val body = StringBuilder("%PDF-1.4\n")
        val offsets = mutableListOf<Int>()
        val objects = listOf(
            "<< /Type /Catalog /Pages 2 0 R >>",
            "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
            "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>",
            "<< /Length ${content.length} >>\nstream\n$content\nendstream",
            "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
        )
        objects.forEachIndexed { index, obj ->
            offsets += body.length
            body.append("${index + 1} 0 obj\n$obj\nendobj\n")
        }
        val xref = body.length
        body.append("xref\n0 ${objects.size + 1}\n0000000000 65535 f \n")
        offsets.forEach { body.append(it.toString().padStart(10, '0')).append(" 00000 n \n") }
        body.append("trailer\n<< /Size ${objects.size + 1} /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n")
        body.toString().toByteArray(Charsets.US_ASCII)
    }
}
