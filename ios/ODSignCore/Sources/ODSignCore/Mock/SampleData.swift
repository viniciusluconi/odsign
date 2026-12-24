import Foundation

/// Dados fictícios do app (prévias, testes de interface e capturas da App Store). Nenhuma pessoa ou empresa real.
public enum SampleData {
    public static func date(_ days: Double, hours: Double = 0, from now: Date = Date()) -> Date {
        now.addingTimeInterval(days * 86_400 + hours * 3600)
    }

    public static let me = Me(
        user: MeUser(id: 7, name: "Carla Dias", email: "carla@estudioaurora.com.br", role: "admin", roleLabel: "Administrador", isAdmin: true, canSend: true),
        account: MeAccount(id: 3, name: "Estúdio Aurora Arquitetura"),
        capabilities: Capabilities(
            authMethods: AuthMethod.allCases.map { CapabilityOption(key: $0.rawValue, label: $0.label, available: true, reason: nil) },
            channels: Channel.allCases.map { CapabilityOption(key: $0.rawValue, label: $0.label, available: true, reason: nil) },
            fileTypes: ["pdf", "jpg", "jpeg", "png", "doc", "docx"],
            maxFiles: 10,
            maxFileMb: 25,
            maxTotalMb: 30
        ),
        notifications: NotificationSummary(unseen: 2, unread: 3),
        links: AppLinks(web: "https://app.odsign.com.br", help: "https://ajuda.odsign.com.br", terms: "https://odsign.com.br/termos-de-uso", privacy: "https://odsign.com.br/privacidade"),
        features: AppFeatures(
            templates: FeatureState(available: true),
            contacts: FeatureState(available: true),
            reports: FeatureState(available: true),
            folders: FeatureState(available: true),
            whatsappSigning: FeatureState(available: true, code: nil, reason: nil)
        ),
        signRoles: [
            SignRole("party", "Parte"), SignRole("contractor", "Contratante"), SignRole("contractee", "Contratada"), SignRole("witness", "Testemunha"),
            SignRole("surety", "Fiador"), SignRole("lessor", "Locador"), SignRole("lessee", "Locatário"), SignRole("legal_representative", "Representante legal"),
            SignRole("other", "Outro"),
        ]
    )

    /// Os itens da conta com o Preencher com IA ligado: a pergunta aparece a cada documento adicionado.
    public static let featuresWithAi = AppFeatures(
        templates: FeatureState(available: true),
        contacts: FeatureState(available: true),
        reports: FeatureState(available: true),
        folders: FeatureState(available: true),
        whatsappSigning: FeatureState(available: true, code: nil, reason: nil),
        aiRecipients: FeatureState(available: true)
    )

    /// A leitura de exemplo: quem está na agenda, quem falta conferir, uma testemunha sem nome e um citado.
    public static let aiReading = AiReading(
        id: 1, status: "done", documentType: "Contrato de prestação de serviços",
        recipients: [
            AiSuggestion(
                name: "Ana Souza", taxIdFormatted: "529.982.247-25", email: "ana.souza@grupovertice.com.br", phone: "5511987654311", roles: ["contractor", "legal_representative"],
                represents: "Grupo Vértice", reason: "Contratante na qualificação (pág. 1) e assina na pág. 6", page: 1, excerpt: "representada por ANA SOUZA, brasileira, CPF 529.982.247-25"
            ),
            AiSuggestion(name: "Marcos Teixeira", roles: ["surety"], reason: "Fiador na cláusula 9ª (pág. 4) e assina na pág. 6", page: 4, excerpt: "figura como fiador MARCOS TEIXEIRA", check: ["name", "tax_id"]),
            AiSuggestion(roles: ["witness"], reason: "Testemunha 1 sem nome no documento", page: 6),
        ],
        mentioned: [AiMention(name: "Dr. Carlos Lima", reason: "Advogado da contratada, não assina")]
    )

    struct Seed {
        let id: String
        let subject: String
        let status: EnvelopeStatus
        let people: [(String, String, RecipientStatus, Channel, AuthMethod)]
        let updated: Double
        let expires: Double?
        let sender: String
    }

    static let seeds: [Seed] = [
        Seed(id: "0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01", subject: "Aditivo contratual nº 2 — Obra Vila Madalena", status: .delivered,
             people: [("Carla Dias", "carla@estudioaurora.com.br", .delivered, .email, .signature), ("Rafael Nunes", "rafael@construtoravertice.com.br", .created, .whatsapp, .sms)],
             updated: -0.02, expires: 6, sender: "Marina Costa"),
        Seed(id: "1c2d3e4f-5a6b-4c7d-8e9f-0a1b2c3d4e02", subject: "Contrato de prestação de serviços — Grupo Vértice", status: .sent,
             people: [("Bruno Lima", "bruno@grupovertice.com.br", .signed, .email, .email), ("Ana Souza", "ana.souza@grupovertice.com.br", .delivered, .whatsapp, .selfie)],
             updated: -0.1, expires: 3, sender: "Carla Dias"),
        Seed(id: "2d3e4f5a-6b7c-4d8e-9f0a-1b2c3d4e5f03", subject: "Termo de confidencialidade — Projeto Atlas", status: .completed,
             people: [("Diego Alves", "diego@atlasengenharia.com.br", .signed, .email, .link), ("Júlia Prado", "julia@atlasengenharia.com.br", .signed, .email, .document)],
             updated: -0.4, expires: nil, sender: "Carla Dias"),
        Seed(id: "3e4f5a6b-7c8d-4e9f-0a1b-2c3d4e5f6a04", subject: "Proposta comercial 2026 — Café Brasília", status: .sent,
             people: [("Marcos Teixeira", "marcos@cafebrasilia.com.br", .sent, .sms, .sms)],
             updated: -1.2, expires: 12, sender: "Carla Dias"),
        Seed(id: "4f5a6b7c-8d9e-4f0a-1b2c-3d4e5f6a7b05", subject: "Contrato de locação — Sala 304", status: .completed,
             people: [("Helena Rocha", "helena.rocha@imobiliariaatrio.com.br", .signed, .email, .signature), ("Carla Dias", "carla@estudioaurora.com.br", .signed, .email, .link)],
             updated: -2.5, expires: nil, sender: "Carla Dias"),
        Seed(id: "5a6b7c8d-9e0f-4a1b-2c3d-4e5f6a7b8c06", subject: "Procuração para registro em cartório", status: .declined,
             people: [("Otávio Ramos", "otavio@exemplo.com.br", .declined, .email, .email)],
             updated: -3.1, expires: nil, sender: "Carla Dias"),
        Seed(id: "6b7c8d9e-0f1a-4b2c-3d4e-5f6a7b8c9d07", subject: "Autorização de uso de imagem — Ensaio fachada", status: .voided,
             people: [("Lívia Martins", "livia@exemplo.com.br", .sent, .whatsapp, .link)],
             updated: -5, expires: nil, sender: "Carla Dias"),
        Seed(id: "7c8d9e0f-1a2b-4c3d-4e5f-6a7b8c9d0e08", subject: "Contrato de trabalho — Estágio em projetos", status: .expired,
             people: [("Pedro Henrique", "pedro.h@exemplo.com.br", .delivered, .email, .link)],
             updated: -9, expires: -1, sender: "Carla Dias"),
        Seed(id: "8d9e0f1a-2b3c-4d4e-5f6a-7b8c9d0e1f09", subject: "Acordo de parceria — Programa de indicação", status: .created,
             people: [("Sofia Almeida", "sofia@parceiros.com.br", .created, .email, .link)],
             updated: -12, expires: nil, sender: "Carla Dias"),
    ]

    public static func rows(now: Date = Date()) -> [EnvelopeRow] {
        seeds.map { row(for: $0, now: now) }
    }

    static func row(for seed: Seed, now: Date) -> EnvelopeRow {
        let actionable = seed.people
        let done = actionable.filter { $0.2.isDone }.count
        let waiting = seed.status.isInProgress ? actionable.first(where: { !$0.2.isDone }) : nil
        return EnvelopeRow(
            id: seed.id,
            subject: seed.subject,
            status: seed.status.rawValue,
            statusLabel: seed.status.label,
            recipients: seed.people.map(\.0).joined(separator: ", "),
            progress: actionable.isEmpty ? 0 : Double(done) / Double(actionable.count) * 100,
            waitingFor: waiting.map { $0.1 == me.user.email ? "me" : $0.0 },
            sender: seed.sender,
            senderId: seed.sender == me.user.name ? me.user.id : 11,
            updatedAt: date(seed.updated, from: now),
            expiresAt: seed.expires.map { date($0, from: now) }
        )
    }

    public static func detail(id: String, now: Date = Date()) -> EnvelopeDetail? {
        guard let seed = seeds.first(where: { $0.id == id }) else { return nil }
        let row = row(for: seed, now: now)
        let mine = seed.sender == me.user.name
        let recipients = seed.people.enumerated().map { index, person in
            Recipient(
                id: 100 + index, type: "signer", typeLabel: "Assina", name: person.0, email: person.1, routingOrder: index + 1,
                status: person.2.rawValue, statusLabel: person.2.label,
                phone: person.3 == .email ? nil : "55119876543\(index)\(index)", channel: person.3.rawValue,
                authMethod: person.4.rawValue, authLabel: person.4.label, requireTaxId: true, taxId: person.2.isDone ? "123.456.789-09" : nil,
                sentAt: seed.status == .created ? nil : date(seed.updated - 1, from: now),
                deliveredAt: [.delivered, .signed, .declined].contains(person.2) ? date(seed.updated - 0.5, from: now) : nil,
                signedAt: person.2.isDone ? date(seed.updated, from: now) : nil,
                declinedAt: person.2 == .declined ? date(seed.updated, from: now) : nil,
                declineReason: person.2 == .declined ? "Os dados do outorgado estão incorretos." : nil
            )
        }
        let pending = recipients.first { $0.email == me.user.email && !$0.recipientStatus.isDone && seed.status.isInProgress }
        return EnvelopeDetail(
            id: seed.id, subject: seed.subject, message: "Olá! Segue o documento para assinatura. Qualquer dúvida, estou à disposição.",
            status: seed.status.rawValue, statusLabel: seed.status.label, signingOrderEnabled: true, currentRoutingOrder: 1, expireEnabled: seed.expires != nil,
            category: nil, sender: Person(name: seed.sender, email: mine ? me.user.email : "marina@estudioaurora.com.br"),
            voidReason: seed.status == .voided ? "Documento enviado com o endereço errado." : nil,
            finalSha256: seed.status == .completed ? "9f2c4e1b7a6d5c3e8f0a1b2c3d4e5f60718293a4b5c6d7e8f9012a3b4c5d6e7f" : nil,
            originalSha256: "3b1f0c9e8d7a6b5c4d3e2f1a0b9c8d7e6f5a4b3c2d1e0f9a8b7c6d5e4f3a2b1c",
            hasFinal: seed.status == .completed,
            proofs: seed.status == .completed ? Proofs(timestamp: ProofInfo(status: "issued", issued: true, issuedAt: date(seed.updated, from: now), authority: "FreeTSA", development: false), seal: nil, package: true) : Proofs(timestamp: nil, seal: nil, package: false),
            createdAt: date(seed.updated - 1.1, from: now), sentAt: seed.status == .created ? nil : date(seed.updated - 1, from: now),
            completedAt: seed.status == .completed ? date(seed.updated, from: now) : nil, voidedAt: seed.status == .voided ? date(seed.updated, from: now) : nil,
            declinedAt: seed.status == .declined ? date(seed.updated, from: now) : nil, expiresAt: row.expiresAt, updatedAt: row.updatedAt,
            documents: [DocumentInfo(id: 900, name: "\(seed.subject).pdf", order: 1, pages: 4, size: 286_720)],
            recipients: recipients,
            permissions: Permissions(manage: mine, send: mine && seed.status == .created, resend: mine && seed.status.isInProgress, void: mine && seed.status.isInProgress, sign: pending != nil, audit: mine),
            files: seed.status == .completed ? ["signed", "original", "package"] : ["original"]
        )
    }

    public static func home(now: Date = Date()) -> HomeData {
        let all = rows(now: now)
        return HomeData(
            overview: HomeOverview(action: all.filter(\.isWaitingForMe).count, waiting: all.filter { $0.envelopeStatus.isInProgress && $0.sender == me.user.name }.count, expiring: 1, completed: all.filter { $0.envelopeStatus == .completed }.count, drafts: all.filter { $0.envelopeStatus == .created }.count),
            tasks: all.filter(\.isWaitingForMe),
            recent: Array(all.filter { $0.envelopeStatus != .created }.prefix(5)),
            usage: HomeUsage(used: 3, limit: 10)
        )
    }

    public static func notifications(now: Date = Date()) -> [AppNotification] {
        [
            AppNotification(id: 6, type: "envelope.signed", category: "envelopes", categoryLabel: "Envelopes", icon: "PenLine", tone: "accent", actor: "Bruno Lima", title: "Bruno Lima assinou “Contrato de prestação de serviços — Grupo Vértice”", body: "Aguardando Ana Souza.", url: "/envelopes/\(seeds[1].id)", read: false, seen: false, createdAt: date(-0.1, from: now), envelopeId: seeds[1].id),
            AppNotification(id: 5, type: "envelope.action_required", category: "action", categoryLabel: "Para você", icon: "FilePen", tone: "accent", actor: "Marina Costa", title: "Marina Costa enviou “Aditivo contratual nº 2 — Obra Vila Madalena” para você assinar", body: "Disponível até \(Formatting.date(date(6, from: now))).", url: "/envelopes/\(seeds[0].id)", read: false, seen: false, createdAt: date(-0.02, from: now), envelopeId: seeds[0].id),
            AppNotification(id: 4, type: "envelope.completed", category: "envelopes", categoryLabel: "Envelopes", icon: "FileCheck", tone: "success", actor: nil, title: "“Termo de confidencialidade — Projeto Atlas” foi concluído", body: "Todos assinaram. O documento assinado já pode ser baixado.", url: "/envelopes/\(seeds[2].id)", read: false, seen: true, createdAt: date(-0.4, from: now), envelopeId: seeds[2].id),
            AppNotification(id: 3, type: "envelope.viewed", category: "envelopes", categoryLabel: "Envelopes", icon: "Eye", tone: "neutral", actor: "Ana Souza", title: "Ana Souza abriu “Contrato de prestação de serviços — Grupo Vértice”", body: nil, url: "/envelopes/\(seeds[1].id)", read: true, seen: true, createdAt: date(-0.6, from: now), envelopeId: seeds[1].id),
            AppNotification(id: 2, type: "envelope.declined", category: "envelopes", categoryLabel: "Envelopes", icon: "CircleX", tone: "danger", actor: "Otávio Ramos", title: "Otávio Ramos recusou “Procuração para registro em cartório”", body: "Motivo: Os dados do outorgado estão incorretos. O envelope foi encerrado.", url: "/envelopes/\(seeds[5].id)", read: true, seen: true, createdAt: date(-3.1, from: now), envelopeId: seeds[5].id),
            AppNotification(id: 1, type: "envelope.expiring", category: "envelopes", categoryLabel: "Envelopes", icon: "AlarmClock", tone: "warning", actor: nil, title: "“Contrato de prestação de serviços — Grupo Vértice” expira em \(Formatting.date(date(3, from: now)))", body: "Aguardando Ana Souza.", url: "/envelopes/\(seeds[1].id)", read: true, seen: true, createdAt: date(-4, from: now), envelopeId: seeds[1].id),
        ]
    }

    public static func audit(id: String, now: Date = Date()) -> [AuditEvent] {
        guard let detail = detail(id: id, now: now) else { return [] }
        var events = [
            AuditEvent(id: 1, action: "created", actionLabel: "Registrado", description: "O envelope foi criado por \(detail.sender?.name ?? "Carla Dias")", actorName: detail.sender?.name, actorEmail: detail.sender?.email, source: "app", ip: "177.12.34.56", envelopeStatus: "created", documentSha256: nil, createdAt: detail.createdAt),
            AuditEvent(id: 2, action: "sent", actionLabel: "Convite enviado", description: "O envelope foi enviado", actorName: detail.sender?.name, actorEmail: detail.sender?.email, source: "app", ip: "177.12.34.56", envelopeStatus: "sent", documentSha256: detail.originalSha256, createdAt: detail.sentAt),
        ]
        for (index, recipient) in detail.recipients.enumerated() {
            if let viewed = recipient.deliveredAt {
                events.append(AuditEvent(id: 10 + index, action: "viewed", actionLabel: "Visualizado", description: "\(recipient.displayName) abriu o envelope", actorName: recipient.name, actorEmail: recipient.email, source: "web", ip: "189.40.10.\(20 + index)", envelopeStatus: detail.status, documentSha256: nil, createdAt: viewed))
            }
            if let signed = recipient.signedAt {
                events.append(AuditEvent(id: 20 + index, action: "signed", actionLabel: "Assinado", description: "\(recipient.displayName) assinou (\(recipient.authLabel ?? "link pessoal"))", actorName: recipient.name, actorEmail: recipient.email, source: "web", ip: "189.40.10.\(20 + index)", envelopeStatus: detail.status, documentSha256: nil, createdAt: signed))
            }
        }
        return events.sorted { ($0.createdAt ?? .distantPast) < ($1.createdAt ?? .distantPast) }
    }

    public static let recentRecipients: [RecentRecipient] = [
        RecentRecipient(name: "Bruno Lima", email: "bruno@grupovertice.com.br", phone: nil, channel: "email", authMethod: "email"),
        RecentRecipient(name: "Ana Souza", email: "ana.souza@grupovertice.com.br", phone: "5511987654300", channel: "whatsapp", authMethod: "selfie"),
        RecentRecipient(name: "Helena Rocha", email: "helena.rocha@imobiliariaatrio.com.br", phone: nil, channel: "email", authMethod: "signature"),
        RecentRecipient(name: "Marcos Teixeira", email: nil, phone: "5561998765432", channel: "sms", authMethod: "sms"),
    ]

    /// PDF mínimo de uma página ("Documento de exemplo"), para a prévia sem servidor.
    public static let pdf: Data = {
        let content = "BT /F1 18 Tf 72 720 Td (Documento de exemplo - ODSign) Tj ET"
        var body = "%PDF-1.4\n"
        var offsets: [Int] = []
        let objects = [
            "<< /Type /Catalog /Pages 2 0 R >>",
            "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
            "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>",
            "<< /Length \(content.utf8.count) >>\nstream\n\(content)\nendstream",
            "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
        ]
        for (index, object) in objects.enumerated() {
            offsets.append(body.utf8.count)
            body += "\(index + 1) 0 obj\n\(object)\nendobj\n"
        }
        let xref = body.utf8.count
        body += "xref\n0 \(objects.count + 1)\n0000000000 65535 f \n"
        for offset in offsets {
            let text = String(offset)
            body += String(repeating: "0", count: 10 - text.count) + text + " 00000 n \n"
        }
        body += "trailer\n<< /Size \(objects.count + 1) /Root 1 0 R >>\nstartxref\n\(xref)\n%%EOF\n"
        return Data(body.utf8)
    }()
}
