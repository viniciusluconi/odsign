import Foundation

/// Linha da lista de envelopes (`Presenter::envelopeRow` no servidor).
public struct EnvelopeRow: Codable, Hashable, Identifiable, Sendable {
    public let id: String
    public let subject: String
    public let status: String
    public let statusLabel: String
    /// Nomes dos destinatários, separados por vírgula.
    public let recipients: String
    /// Andamento das assinaturas, de 0 a 100.
    public let progress: Double
    /// Quem está com a vez: "me" (a própria pessoa), o nome de alguém ou nada (fora de curso).
    public let waitingFor: String?
    public let sender: String?
    public let senderId: Int?
    public let updatedAt: Date?
    public let expiresAt: Date?
    public let deleted: Bool

    public init(id: String, subject: String, status: String, statusLabel: String, recipients: String, progress: Double, waitingFor: String?, sender: String?, senderId: Int?, updatedAt: Date?, expiresAt: Date?, deleted: Bool = false) {
        self.id = id
        self.subject = subject
        self.status = status
        self.statusLabel = statusLabel
        self.recipients = recipients
        self.progress = progress
        self.waitingFor = waitingFor
        self.sender = sender
        self.senderId = senderId
        self.updatedAt = updatedAt
        self.expiresAt = expiresAt
        self.deleted = deleted
    }

    public var isWaitingForMe: Bool { waitingFor == "me" }
    public var envelopeStatus: EnvelopeStatus { EnvelopeStatus(rawValue: status) ?? .unknown }
}

/// Envelope completo (`Presenter::envelope` mais o que a pessoa pode fazer nele).
public struct EnvelopeDetail: Codable, Hashable, Identifiable, Sendable {
    public let id: String
    public let subject: String?
    public let message: String?
    public let status: String
    public let statusLabel: String
    public let signingOrderEnabled: Bool
    public let currentRoutingOrder: Int?
    public let expireEnabled: Bool?
    public let category: String?
    public let sender: Person?
    public let voidReason: String?
    public let finalSha256: String?
    public let originalSha256: String?
    public let hasFinal: Bool
    public let proofs: Proofs?
    public let createdAt: Date?
    public let sentAt: Date?
    public let completedAt: Date?
    public let voidedAt: Date?
    public let declinedAt: Date?
    public let expiresAt: Date?
    public let updatedAt: Date?
    public let documents: [DocumentInfo]
    public let recipients: [Recipient]
    public let permissions: Permissions
    /// Arquivos que podem ser baixados: "signed", "original" e "package".
    public let files: [String]

    public init(id: String, subject: String?, message: String?, status: String, statusLabel: String, signingOrderEnabled: Bool, currentRoutingOrder: Int?, expireEnabled: Bool?, category: String?, sender: Person?, voidReason: String?, finalSha256: String?, originalSha256: String?, hasFinal: Bool, proofs: Proofs?, createdAt: Date?, sentAt: Date?, completedAt: Date?, voidedAt: Date?, declinedAt: Date?, expiresAt: Date?, updatedAt: Date?, documents: [DocumentInfo], recipients: [Recipient], permissions: Permissions, files: [String]) {
        self.id = id
        self.subject = subject
        self.message = message
        self.status = status
        self.statusLabel = statusLabel
        self.signingOrderEnabled = signingOrderEnabled
        self.currentRoutingOrder = currentRoutingOrder
        self.expireEnabled = expireEnabled
        self.category = category
        self.sender = sender
        self.voidReason = voidReason
        self.finalSha256 = finalSha256
        self.originalSha256 = originalSha256
        self.hasFinal = hasFinal
        self.proofs = proofs
        self.createdAt = createdAt
        self.sentAt = sentAt
        self.completedAt = completedAt
        self.voidedAt = voidedAt
        self.declinedAt = declinedAt
        self.expiresAt = expiresAt
        self.updatedAt = updatedAt
        self.documents = documents
        self.recipients = recipients
        self.permissions = permissions
        self.files = files
    }

    public var envelopeStatus: EnvelopeStatus { EnvelopeStatus(rawValue: status) ?? .unknown }
    public var displaySubject: String { (subject?.isEmpty == false ? subject : nil) ?? "(sem assunto)" }

    /// O rascunho que a pessoa pode enviar continua no site, em Preparar; nulo nos demais envelopes.
    public func draftAddress(web: String) -> String? {
        permissions.send ? "\(web)/envelopes/\(id)/preparar" : nil
    }

    /// Quem assina ou visualiza (cópias ficam de fora do andamento).
    public var actionableRecipients: [Recipient] { recipients.filter { $0.kind != .cc } }

    public var progress: Double {
        let actionable = actionableRecipients
        guard !actionable.isEmpty else { return 0 }
        let done = actionable.filter { $0.recipientStatus.isDone }.count
        return Double(done) / Double(actionable.count) * 100
    }
}

public struct Person: Codable, Hashable, Sendable {
    public let name: String?
    public let email: String?

    public init(name: String?, email: String?) {
        self.name = name
        self.email = email
    }
}

/// Provas da conclusão: carimbo do tempo (FreeTSA) e selo ICP-Brasil da operadora.
public struct Proofs: Codable, Hashable, Sendable {
    public let timestamp: ProofInfo?
    public let seal: ProofInfo?
    public let package: Bool

    public init(timestamp: ProofInfo?, seal: ProofInfo?, package: Bool) {
        self.timestamp = timestamp
        self.seal = seal
        self.package = package
    }
}

public struct ProofInfo: Codable, Hashable, Sendable {
    public let status: String
    public let issued: Bool
    public let issuedAt: Date?
    public let authority: String?
    public let development: Bool?

    public init(status: String, issued: Bool, issuedAt: Date?, authority: String?, development: Bool?) {
        self.status = status
        self.issued = issued
        self.issuedAt = issuedAt
        self.authority = authority
        self.development = development
    }
}

public struct DocumentInfo: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let name: String
    public let order: Int?
    public let pages: Int?
    public let size: Int?

    public init(id: Int, name: String, order: Int?, pages: Int?, size: Int?) {
        self.id = id
        self.name = name
        self.order = order
        self.pages = pages
        self.size = size
    }
}

public struct Recipient: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let type: String
    public let typeLabel: String?
    public let name: String?
    public let email: String?
    public let routingOrder: Int?
    public let status: String
    public let statusLabel: String?
    public let phone: String?
    public let channel: String?
    public let authMethod: String?
    public let authLabel: String?
    public let requireTaxId: Bool?
    public let taxId: String?
    public let sentAt: Date?
    public let deliveredAt: Date?
    public let signedAt: Date?
    public let declinedAt: Date?
    public let declineReason: String?

    public init(id: Int, type: String, typeLabel: String?, name: String?, email: String?, routingOrder: Int?, status: String, statusLabel: String?, phone: String?, channel: String?, authMethod: String?, authLabel: String?, requireTaxId: Bool?, taxId: String?, sentAt: Date?, deliveredAt: Date?, signedAt: Date?, declinedAt: Date?, declineReason: String?) {
        self.id = id
        self.type = type
        self.typeLabel = typeLabel
        self.name = name
        self.email = email
        self.routingOrder = routingOrder
        self.status = status
        self.statusLabel = statusLabel
        self.phone = phone
        self.channel = channel
        self.authMethod = authMethod
        self.authLabel = authLabel
        self.requireTaxId = requireTaxId
        self.taxId = taxId
        self.sentAt = sentAt
        self.deliveredAt = deliveredAt
        self.signedAt = signedAt
        self.declinedAt = declinedAt
        self.declineReason = declineReason
    }

    public var kind: RecipientKind { RecipientKind(rawValue: type) ?? .signer }
    public var recipientStatus: RecipientStatus { RecipientStatus(rawValue: status) ?? .created }
    public var deliveryChannel: Channel { Channel(rawValue: channel ?? "email") ?? .email }
    public var authentication: AuthMethod? { authMethod.flatMap(AuthMethod.init(rawValue:)) }
    public var displayName: String { (name?.isEmpty == false ? name : nil) ?? email ?? PhoneNumber.format(phone) }

    /// Contato pelo qual o convite foi: o e-mail ou o celular formatado.
    public var contact: String {
        switch deliveryChannel {
        case .email: return email ?? PhoneNumber.format(phone)
        case .whatsapp, .sms: return PhoneNumber.format(phone).isEmpty ? (email ?? "") : PhoneNumber.format(phone)
        }
    }
}

/// O que a pessoa pode fazer no envelope (decidido pelo servidor).
public struct Permissions: Codable, Hashable, Sendable {
    public let manage: Bool
    public let send: Bool
    public let resend: Bool
    public let void: Bool
    public let sign: Bool
    public let audit: Bool

    public init(manage: Bool, send: Bool, resend: Bool, void: Bool, sign: Bool, audit: Bool) {
        self.manage = manage
        self.send = send
        self.resend = resend
        self.void = void
        self.sign = sign
        self.audit = audit
    }
}

/// Evento da trilha de auditoria (`Presenter::audit`).
public struct AuditEvent: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let action: String
    public let actionLabel: String
    public let description: String?
    public let actorName: String?
    public let actorEmail: String?
    public let source: String?
    public let ip: String?
    public let envelopeStatus: String?
    public let documentSha256: String?
    public let createdAt: Date?

    public init(id: Int, action: String, actionLabel: String, description: String?, actorName: String?, actorEmail: String?, source: String?, ip: String?, envelopeStatus: String?, documentSha256: String?, createdAt: Date?) {
        self.id = id
        self.action = action
        self.actionLabel = actionLabel
        self.description = description
        self.actorName = actorName
        self.actorEmail = actorEmail
        self.source = source
        self.ip = ip
        self.envelopeStatus = envelopeStatus
        self.documentSha256 = documentSha256
        self.createdAt = createdAt
    }
}

public struct PageMeta: Codable, Hashable, Sendable {
    public let page: Int
    public let perPage: Int
    public let total: Int
    public let lastPage: Int

    public init(page: Int, perPage: Int, total: Int, lastPage: Int) {
        self.page = page
        self.perPage = perPage
        self.total = total
        self.lastPage = lastPage
    }

    public var hasMore: Bool { page < lastPage }
}

public struct Page<Item: Codable & Hashable & Sendable>: Codable, Hashable, Sendable {
    public let data: [Item]
    public let meta: PageMeta

    public init(data: [Item], meta: PageMeta) {
        self.data = data
        self.meta = meta
    }

    public var slice: Slice<Item> { Slice(items: data, next: meta.hasMore ? String(meta.page + 1) : nil) }
}
