import Foundation

// Pastas, modelos, contatos e relatórios do app (16/12/2026, os itens do menu lateral do site na gaveta;
// docs/modulos/app-menu-e-configuracoes.md).

// MARK: - Pastas e a lista de envelopes

/// Pasta da pessoa no submenu de Envelopes (`GET /api/app/folders`); a lista abre com `filter=f{id}`.
public struct Folder: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let key: String
    public let name: String
    public let count: Int

    public init(id: Int, key: String? = nil, name: String, count: Int) {
        self.id = id
        self.key = key ?? "f\(id)"
        self.name = name
        self.count = count
    }
}

/// O que a lista de Envelopes mostra: uma situação ou uma pasta.
public enum EnvelopeScope: Hashable, Sendable {
    case situation(EnvelopeFilter)
    case folder(id: Int, name: String)

    public init(folder: Folder) {
        self = .folder(id: folder.id, name: folder.name)
    }

    /// O `filter` da API do app.
    public var key: String {
        switch self {
        case .situation(let filter): return filter.rawValue
        case .folder(let id, _): return "f\(id)"
        }
    }

    public var filter: EnvelopeFilter? {
        if case .situation(let filter) = self { return filter }
        return nil
    }

    public var folderId: Int? {
        if case .folder(let id, _) = self { return id }
        return nil
    }
}

// MARK: - Modelos

/// Modelo na lista (`GET /api/app/templates`).
public struct TemplateRow: Codable, Hashable, Identifiable, Sendable {
    public let id: String
    public let name: String
    public let description: String?
    public let owner: String?
    /// Os papéis de quem assina (Cliente, Testemunha…).
    public let roles: [String]
    public let documents: Int
    public let uses: Int
    public let updatedAt: Date?

    public init(id: String, name: String, description: String?, owner: String?, roles: [String], documents: Int, uses: Int, updatedAt: Date?) {
        self.id = id
        self.name = name
        self.description = description
        self.owner = owner
        self.roles = roles
        self.documents = documents
        self.uses = uses
        self.updatedAt = updatedAt
    }
}

/// O modelo com os documentos e os papéis (`GET /api/app/templates/{id}`).
public struct TemplateDetail: Codable, Hashable, Identifiable, Sendable {
    public let id: String
    public let name: String
    public let description: String?
    public let owner: String?
    public let roles: [String]
    public let documents: Int
    public let uses: Int
    public let updatedAt: Date?
    public let subject: String?
    public let message: String?
    public let signingOrder: Bool
    public let documentsList: [TemplateDocument]
    /// Os destinatários do modelo na ordem de assinatura: o "Usar modelo" pede quem ocupa cada um.
    public let recipients: [TemplateRole]

    public init(id: String, name: String, description: String?, owner: String?, roles: [String], documents: Int, uses: Int, updatedAt: Date?, subject: String?, message: String?, signingOrder: Bool, documentsList: [TemplateDocument], recipients: [TemplateRole]) {
        self.id = id
        self.name = name
        self.description = description
        self.owner = owner
        self.roles = roles
        self.documents = documents
        self.uses = uses
        self.updatedAt = updatedAt
        self.subject = subject
        self.message = message
        self.signingOrder = signingOrder
        self.documentsList = documentsList
        self.recipients = recipients
    }

    public var row: TemplateRow {
        TemplateRow(id: id, name: name, description: description, owner: owner, roles: roles, documents: documents, uses: uses, updatedAt: updatedAt)
    }
}

public struct TemplateDocument: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let name: String
    public let pages: Int?

    public init(id: Int, name: String, pages: Int?) {
        self.id = id
        self.name = name
        self.pages = pages
    }
}

/// Um papel do modelo: o nome do papel e o que o modelo já traz (pessoa fixa, forma de envio e de autenticação).
public struct TemplateRole: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let role: String
    public let type: String
    public let name: String?
    public let email: String?
    public let phone: String?
    public let channel: String?
    public let authMethod: String?
    public let routingOrder: Int?

    public init(id: Int, role: String, type: String, name: String?, email: String?, phone: String?, channel: String?, authMethod: String?, routingOrder: Int?) {
        self.id = id
        self.role = role
        self.type = type
        self.name = name
        self.email = email
        self.phone = phone
        self.channel = channel
        self.authMethod = authMethod
        self.routingOrder = routingOrder
    }

    public var kind: RecipientKind { RecipientKind(rawValue: type) ?? .signer }
    public var authentication: AuthMethod? { authMethod.flatMap(AuthMethod.init(rawValue:)) }
}

extension TemplateDetail {
    /// O formulário do "Usar modelo": uma pessoa por papel ou, no modelo só com o documento, a primeira em branco.
    public func fills(capabilities: Capabilities?) -> [TemplateFill] {
        recipients.isEmpty ? [TemplateFill(person: 1, capabilities: capabilities)] : recipients.map { TemplateFill(role: $0, capabilities: capabilities) }
    }
}

/// Quem recebe, no "Usar modelo": a pessoa de um papel ou, no modelo só com o documento, a que for adicionada. O nome, a forma
/// de envio e o e-mail ou o celular.
public struct TemplateFill: Hashable, Identifiable, Sendable {
    /// O máximo de pessoas num envelope.
    public static let limit = 50

    /// O da linha na tela: o do papel ou o número da pessoa.
    public let id: Int
    /// O papel do modelo (`TemplateRole.id`); nulo no modelo só com o documento.
    public let roleId: Int?
    public let role: String
    public var name: String
    public var email: String
    public var phone: String
    public var channel: Channel

    public init(id: Int, roleId: Int?, role: String, name: String = "", email: String = "", phone: String = "", channel: Channel = .email) {
        self.id = id
        self.roleId = roleId
        self.role = role
        self.name = name
        self.email = email
        self.phone = phone
        self.channel = channel
    }

    /// O papel com o que o modelo já traz; a forma de envio do modelo, quando a conta tem, senão a padrão da conta.
    public init(role: TemplateRole, capabilities: Capabilities?) {
        let fromTemplate = role.channel.flatMap(Channel.init(rawValue:))
        let channel: Channel
        if let fromTemplate, capabilities?.isAvailable(channel: fromTemplate) ?? (fromTemplate == .email) {
            channel = fromTemplate
        } else {
            channel = capabilities?.defaultChannel ?? .email
        }
        self.init(id: role.id, roleId: role.id, role: role.role, name: role.name ?? "", email: role.email ?? "", phone: PhoneNumber.editable(role.phone), channel: channel)
    }

    /// Mais uma pessoa, no modelo só com o documento.
    public init(person number: Int, capabilities: Capabilities?) {
        self.init(id: number, roleId: nil, role: "Destinatário", channel: capabilities?.defaultChannel ?? .email)
    }

    public var normalizedPhone: String? { PhoneNumber.normalize(phone) }

    /// O que falta, com as regras do servidor (que confere de novo).
    public func problems(capabilities: Capabilities?) -> [String] {
        var problems: [String] = []
        let unnamed = name.trimmingCharacters(in: .whitespaces).isEmpty
        let who = unnamed ? (roleId == nil ? "quem recebe" : role) : name
        if unnamed {
            problems.append(roleId == nil ? "Informe o nome de quem recebe." : "Informe o nome de quem fica como \(role).")
        }
        if channel == .email {
            if !EmailAddress.isValid(email) {
                problems.append("Informe um e-mail válido para \(who).")
            }
        } else {
            if normalizedPhone == nil {
                problems.append("Informe um celular válido com DDD para \(who).")
            }
        }
        if let capabilities, !capabilities.isAvailable(channel: channel) {
            problems.append(capabilities.option(channel: channel)?.reason ?? "O envio por \(channel.label) não está disponível.")
        }
        return problems
    }

    /// Um item de `recipients` do `POST /templates/{id}/use`.
    public var body: TemplateUseRecipient {
        let mail = email.trimmingCharacters(in: .whitespacesAndNewlines)
        // Só o campo da forma de envio aparece na tela. O do outro vai se estiver certo: pela metade, a pessoa não teria como corrigir.
        let address = channel == .email ? mail : (EmailAddress.isValid(mail) ? mail : "")
        let number = channel == .email ? normalizedPhone.map { "+" + $0 } : PhoneNumber.sendable(phone)
        return TemplateUseRecipient(id: roleId, name: name.trimmingCharacters(in: .whitespacesAndNewlines), email: address.isEmpty ? nil : address, phone: number, channel: channel.rawValue)
    }
}

/// Corpo do "Usar modelo": os papéis na ordem do modelo (e o assunto e a mensagem, quando mudam).
public struct TemplateUse: Codable, Hashable, Sendable {
    public let recipients: [TemplateUseRecipient]
    public let subject: String?
    public let message: String?

    public init(recipients: [TemplateUseRecipient], subject: String? = nil, message: String? = nil) {
        self.recipients = recipients
        self.subject = subject
        self.message = message
    }
}

public struct TemplateUseRecipient: Codable, Hashable, Sendable {
    /// O papel do modelo (`TemplateRole.id`) que a pessoa ocupa; nulo no modelo só com o documento.
    public let id: Int?
    public let name: String
    public let email: String?
    public let phone: String?
    public let channel: String

    public init(id: Int?, name: String, email: String?, phone: String?, channel: String) {
        self.id = id
        self.name = name
        self.email = email
        self.phone = phone
        self.channel = channel
    }
}

// MARK: - Contatos

/// Contato da agenda da conta (`GET /api/app/contacts`): o celular só com os números (5511987654321) e o CPF ou CNPJ
/// formatado.
public struct Contact: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let name: String
    public let email: String?
    public let phone: String?
    public let taxId: String?
    public let company: String?

    public init(id: Int, name: String, email: String?, phone: String?, taxId: String?, company: String?) {
        self.id = id
        self.name = name
        self.email = email
        self.phone = phone
        self.taxId = taxId
        self.company = company
    }

    /// A segunda linha da lista: o e-mail, o celular ou a empresa.
    public var subtitle: String {
        [email, phone.map { PhoneNumber.format($0) }, company].compactMap { $0 }.filter { !$0.isEmpty }.joined(separator: " · ")
    }
}

/// O formulário do contato (adicionar e editar).
public struct ContactInput: Codable, Hashable, Sendable {
    public var name: String
    public var email: String
    public var phone: String
    public var taxId: String
    public var company: String

    public init(name: String = "", email: String = "", phone: String = "", taxId: String = "", company: String = "") {
        self.name = name
        self.email = email
        self.phone = phone
        self.taxId = taxId
        self.company = company
    }

    public init(contact: Contact) {
        self.init(name: contact.name, email: contact.email ?? "", phone: PhoneNumber.editable(contact.phone), taxId: contact.taxId ?? "", company: contact.company ?? "")
    }

    /// Conferência antes de salvar (o servidor confere de novo, inclusive o CPF ou CNPJ).
    public var problems: [String] {
        var problems: [String] = []
        if name.trimmingCharacters(in: .whitespaces).isEmpty {
            problems.append("Informe o nome do contato.")
        }
        if !email.trimmingCharacters(in: .whitespaces).isEmpty && !EmailAddress.isValid(email) {
            problems.append("Confira o e-mail.")
        }
        if !phone.trimmingCharacters(in: .whitespaces).isEmpty && PhoneNumber.normalize(phone) == nil {
            problems.append("Confira o celular, com o DDD.")
        }
        return problems
    }

    /// O corpo do `POST`/`PUT /contacts` (campos vazios vão como null).
    public var body: ContactBody {
        func clean(_ value: String) -> String? {
            let text = value.trimmingCharacters(in: .whitespacesAndNewlines)
            return text.isEmpty ? nil : text
        }
        return ContactBody(name: name.trimmingCharacters(in: .whitespacesAndNewlines), email: clean(email), phone: PhoneNumber.sendable(phone), taxId: clean(taxId), company: clean(company))
    }
}

public struct ContactBody: Codable, Hashable, Sendable {
    public let name: String
    public let email: String?
    public let phone: String?
    public let taxId: String?
    public let company: String?

    public init(name: String, email: String?, phone: String?, taxId: String?, company: String?) {
        self.name = name
        self.email = email
        self.phone = phone
        self.taxId = taxId
        self.company = company
    }

    /// Os nulos vão no JSON (o `PUT` limpa o campo apagado).
    public func encode(to encoder: Encoder) throws {
        var container = encoder.container(keyedBy: CodingKeys.self)
        try container.encode(name, forKey: .name)
        try container.encode(email, forKey: .email)
        try container.encode(phone, forKey: .phone)
        try container.encode(taxId, forKey: .taxId)
        try container.encode(company, forKey: .company)
    }
}

/// Resposta com o aviso e o contato salvo.
public struct ContactResult: Codable, Hashable, Sendable {
    public let message: String?
    public let data: Contact

    public init(message: String?, data: Contact) {
        self.message = message
        self.data = data
    }
}

// MARK: - Relatórios

/// Relatórios (`GET /api/app/reports?days=`): os números do período e a série de enviados e concluídos por dia.
public struct Report: Codable, Hashable, Sendable {
    public let days: Int
    public let totals: ReportTotals
    public let series: [ReportPoint]

    public init(days: Int, totals: ReportTotals, series: [ReportPoint]) {
        self.days = days
        self.totals = totals
        self.series = series
    }

    /// Os períodos das abas.
    public static let periods = [7, 30, 90, 365]

    /// De quem são os números: o administrador vê os da conta; os demais, só os dos próprios envios.
    public static func description(isAdmin: Bool) -> String {
        isAdmin ? "Os envelopes da conta criados no período." : "Os envelopes que você criou no período."
    }
}

public struct ReportTotals: Codable, Hashable, Sendable {
    public let sent: Int
    public let completed: Int
    public let inProgress: Int
    public let declined: Int
    public let voided: Int
    public let expired: Int
    public let drafts: Int
    /// Concluídos sobre enviados, em porcentagem (0 a 100; nil sem enviados no período).
    public let completionRate: Double?
    /// Tempo médio até a conclusão, em horas (nil sem concluídos).
    public let avgHours: Double?

    public init(sent: Int, completed: Int, inProgress: Int, declined: Int, voided: Int, expired: Int, drafts: Int, completionRate: Double?, avgHours: Double?) {
        self.sent = sent
        self.completed = completed
        self.inProgress = inProgress
        self.declined = declined
        self.voided = voided
        self.expired = expired
        self.drafts = drafts
        self.completionRate = completionRate
        self.avgHours = avgHours
    }

    /// "75%" ou "—".
    public var completionText: String { completionRate.map { "\(Int($0.rounded()))%" } ?? "—" }

    /// "3 h", "2,5 dias" ou "—".
    public var averageText: String {
        guard let avgHours else { return "—" }
        if avgHours < 1 { return "menos de 1 h" }
        if avgHours < 48 { return "\(Int(avgHours.rounded())) h" }
        let days = avgHours / 24
        let rounded = (days * 10).rounded() / 10
        let text = rounded == rounded.rounded() ? String(Int(rounded)) : String(format: "%.1f", rounded).replacingOccurrences(of: ".", with: ",")
        return "\(text) dias"
    }
}

/// Um dia da série: a data pura ("aaaa-mm-dd") e os números.
public struct ReportPoint: Codable, Hashable, Identifiable, Sendable {
    public let date: String
    public let sent: Int
    public let completed: Int

    public init(date: String, sent: Int, completed: Int) {
        self.date = date
        self.sent = sent
        self.completed = completed
    }

    public var id: String { date }

    /// A data no meio-dia do fuso de Brasília (para o eixo do gráfico, sem pular de dia por causa do fuso).
    public var day: Date? {
        let parts = date.split(separator: "-").compactMap { Int($0) }
        guard parts.count == 3 else { return nil }
        var calendar = Calendar(identifier: .gregorian)
        calendar.timeZone = TimeZone(identifier: "America/Sao_Paulo") ?? .current
        return calendar.date(from: DateComponents(year: parts[0], month: parts[1], day: parts[2], hour: 12))
    }
}
