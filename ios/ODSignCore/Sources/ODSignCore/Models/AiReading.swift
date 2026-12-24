import Foundation

// Preencher com IA (24/12/2026, docs/integracoes/anthropic.md): a leitura dos documentos do envelope em montagem, que o app manda só
// depois da resposta da pessoa à pergunta. As regras de aplicar as sugestões estão em `Domain/AiFill`.

/// A leitura (`/ai-readings`): `reading`, `done` ou `failed`, com as sugestões e quem foi só citado.
public struct AiReading: Codable, Hashable, Sendable {
    public let id: Int
    public let status: String
    public let documentType: String?
    public let recipients: [AiSuggestion]
    /// Pessoas que assinam e não couberam na resposta.
    public let omitted: Int
    public let mentioned: [AiMention]
    public let error: String?

    public init(id: Int, status: String, documentType: String? = nil, recipients: [AiSuggestion] = [], omitted: Int = 0, mentioned: [AiMention] = [], error: String? = nil) {
        self.id = id
        self.status = status
        self.documentType = documentType
        self.recipients = recipients
        self.omitted = omitted
        self.mentioned = mentioned
        self.error = error
    }

    public var isDone: Bool { status == "done" }
    public var isReading: Bool { status == "reading" }
}

/// Quem assina, com o motivo; o que o documento (ou a agenda da conta) não traz vem nulo.
public struct AiSuggestion: Codable, Hashable, Sendable {
    public var name: String?
    public var taxIdFormatted: String?
    public var email: String?
    public var phone: String?
    public var roles: [String]
    public var roleLabel: String?
    public var represents: String?
    public var reason: String
    public var page: Int?
    public var excerpt: String?
    /// Os campos lidos com dúvida: `name`, `email`, `phone`, `roles` e `tax_id`.
    public var check: [String]

    public init(name: String? = nil, taxIdFormatted: String? = nil, email: String? = nil, phone: String? = nil, roles: [String] = [], roleLabel: String? = nil, represents: String? = nil, reason: String = "Assina o documento", page: Int? = nil, excerpt: String? = nil, check: [String] = []) {
        self.name = name
        self.taxIdFormatted = taxIdFormatted
        self.email = email
        self.phone = phone
        self.roles = roles
        self.roleLabel = roleLabel
        self.represents = represents
        self.reason = reason
        self.page = page
        self.excerpt = excerpt
        self.check = check
    }
}

/// Citado no documento que não assina, com o motivo.
public struct AiMention: Codable, Hashable, Identifiable, Sendable {
    public let name: String
    public let reason: String

    public init(name: String, reason: String) {
        self.name = name
        self.reason = reason
    }

    public var id: String { name + "\n" + reason }
}

/// Papel de quem assina (`me.sign_roles`): o código e o nome do site.
public struct SignRole: Codable, Hashable, Identifiable, Sendable {
    public let key: String
    public let label: String

    public init(_ key: String, _ label: String) {
        self.key = key
        self.label = label
    }

    public var id: String { key }
}

/// O que a IA leu do documento sobre um destinatário, para a pessoa conferir. Fica só na tela: nunca vai no envio.
public struct AiNote: Hashable, Sendable {
    public var reason: String
    public var excerpt: String?
    public var page: Int?
    public var taxId: String?
    public var check: [String]
    /// Como a IA preencheu: mudou o campo, o pedido de conferir some.
    public var name = ""
    public var email = ""
    public var phone = ""
    public var signAs: [String] = []

    /// O trecho lido, com a página.
    public var quote: String? {
        excerpt.map { "“\($0)”" + (page.map { " (pág. \($0))" } ?? "") }
    }

    /// O CPF ou CNPJ lido, ou o aviso de que ele não confere.
    public var taxIdNotice: String? {
        if let taxId {
            return "CPF/CNPJ no documento: \(taxId)"
        }
        return check.contains("tax_id") ? "O CPF/CNPJ do documento não confere: quem assina informa o número antes de assinar." : nil
    }
}
