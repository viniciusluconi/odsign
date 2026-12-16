import Foundation

/// Dados fictícios de Meu perfil, Segurança, pastas, modelos, contatos e relatórios (16/12/2026), para o servidor falso.
public extension SampleData {
    static let profile = Profile(
        name: me.user.name,
        email: me.user.email,
        phone: "+55 11 98765-4321",
        phoneVerified: true,
        emailChange: nil,
        twoFactor: TwoFactorState(enabled: false, method: nil, phone: "+55 11 •••••-4321", whatsappAvailable: true, required: false, codesLeft: 0)
    )

    /// A chave e o endereço do app autenticador da demonstração (não é de ninguém).
    static let totpSetup = TwoFactorSetup(
        method: TwoFactorSetup.totp,
        secret: "JBSW Y3DP EHPK 3PXP JBSW Y3DP EHPK 3PXP",
        uri: "otpauth://totp/ODSign:carla%40estudioaurora.com.br?secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP&issuer=ODSign&algorithm=SHA1&digits=6&period=30"
    )

    static let recoveryCodes = ["7KQ2-M9XD", "P4TR-8WZN", "C6HB-2LVF", "Y3NJ-5QSK", "D8GW-7RMT", "H2XP-4KCV", "B9FL-6TQZ", "N5VD-3JWR"]

    /// Pastas da pessoa e os envelopes de exemplo em cada uma.
    static let folders = [
        Folder(id: 1, name: "Clientes", count: 2),
        Folder(id: 2, name: "Obras", count: 1),
    ]

    static func folderRows(_ id: Int, from rows: [EnvelopeRow]) -> [EnvelopeRow] {
        let ids: [String]
        switch id {
        case 1: ids = [seeds[1].id, seeds[4].id]
        case 2: ids = [seeds[0].id]
        default: ids = []
        }
        return rows.filter { ids.contains($0.id) }
    }

    static func templates(now: Date = Date()) -> [TemplateDetail] {
        [
            TemplateDetail(
                id: "0a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c01", name: "Contrato de prestação de serviços", description: "Projeto de arquitetura e acompanhamento da obra", owner: me.user.name,
                roles: ["Cliente", "Testemunha"], documents: 1, uses: 14, updatedAt: date(-2, from: now),
                subject: "Contrato de prestação de serviços — Estúdio Aurora", message: "Olá! Segue o contrato para assinatura.", signingOrder: true,
                documentsList: [TemplateDocument(id: 501, name: "Contrato de prestação de serviços.pdf", pages: 6)],
                recipients: [
                    TemplateRole(id: 601, role: "Cliente", type: "signer", name: nil, email: nil, phone: nil, channel: "email", authMethod: "signature", routingOrder: 1),
                    TemplateRole(id: 602, role: "Testemunha", type: "signer", name: nil, email: nil, phone: nil, channel: "email", authMethod: "link", routingOrder: 2),
                ]
            ),
            TemplateDetail(
                id: "0a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c02", name: "Termo de confidencialidade", description: "Para parceiros e fornecedores", owner: me.user.name,
                roles: ["Parceiro"], documents: 1, uses: 6, updatedAt: date(-9, from: now),
                subject: "Termo de confidencialidade", message: nil, signingOrder: false,
                documentsList: [TemplateDocument(id: 502, name: "Termo de confidencialidade.pdf", pages: 3)],
                recipients: [TemplateRole(id: 603, role: "Parceiro", type: "signer", name: nil, email: nil, phone: nil, channel: "whatsapp", authMethod: "link", routingOrder: 1)]
            ),
            TemplateDetail(
                id: "0a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c03", name: "Autorização de uso de imagem", description: nil, owner: "Marina Costa",
                roles: ["Autorizante"], documents: 1, uses: 3, updatedAt: date(-21, from: now),
                subject: "Autorização de uso de imagem", message: nil, signingOrder: false,
                documentsList: [TemplateDocument(id: 503, name: "Autorização de uso de imagem.pdf", pages: 1)],
                recipients: [TemplateRole(id: 604, role: "Autorizante", type: "signer", name: nil, email: nil, phone: nil, channel: "email", authMethod: "document", routingOrder: 1)]
            ),
        ]
    }

    static let contacts = [
        Contact(id: 1, name: "Ana Souza", email: "ana.souza@grupovertice.com.br", phone: "5511987654300", taxId: nil, company: "Grupo Vértice"),
        Contact(id: 2, name: "Bruno Lima", email: "bruno@grupovertice.com.br", phone: nil, taxId: "123.456.789-09", company: "Grupo Vértice"),
        Contact(id: 3, name: "Helena Rocha", email: "helena.rocha@imobiliariaatrio.com.br", phone: "5521998761234", taxId: nil, company: "Imobiliária Átrio"),
        Contact(id: 4, name: "Marcos Teixeira", email: nil, phone: "5561998765432", taxId: nil, company: "Café Brasília"),
        Contact(id: 5, name: "Sofia Almeida", email: "sofia@parceiros.com.br", phone: nil, taxId: nil, company: nil),
    ]

    /// Relatórios do período: números estáveis (sem sorteio), para as capturas saírem iguais.
    static func report(days: Int, now: Date = Date()) -> Report {
        var calendar = Calendar(identifier: .gregorian)
        calendar.timeZone = Formatting.timeZone
        let formatter = DateFormatter()
        formatter.calendar = calendar
        formatter.timeZone = Formatting.timeZone
        formatter.locale = Locale(identifier: "en_US_POSIX")
        formatter.dateFormat = "yyyy-MM-dd"
        // Até 30 pontos (no período longo, o servidor agrupa; aqui, um a cada tantos dias).
        let points = min(days, 30)
        let step = max(1, days / points)
        let series: [ReportPoint] = (0..<points).reversed().map { index in
            let day = calendar.date(byAdding: .day, value: -index * step, to: now) ?? now
            let wave = [2, 4, 3, 6, 5, 1, 0, 3, 7, 4][index % 10] * step
            let done = [1, 3, 2, 4, 5, 1, 0, 2, 5, 3][index % 10] * step
            return ReportPoint(date: formatter.string(from: day), sent: wave, completed: min(wave, done))
        }
        let sent = series.reduce(0) { $0 + $1.sent }
        let completed = series.reduce(0) { $0 + $1.completed }
        return Report(
            days: days,
            totals: ReportTotals(sent: sent, completed: completed, inProgress: max(0, sent - completed - 2), declined: 1, voided: 1, expired: 0, drafts: 1, completionRate: sent == 0 ? 0 : Double(completed) / Double(sent) * 100, avgHours: 31),
            series: series
        )
    }
}
