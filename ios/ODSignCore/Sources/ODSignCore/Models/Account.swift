import Foundation

/// Quem está no app e o que pode fazer (`GET /api/app/me`). Sem plano nem preço: o app é igual para todos.
public struct Me: Codable, Hashable, Sendable {
    public let user: MeUser
    public let account: MeAccount
    public let capabilities: Capabilities
    public let notifications: NotificationSummary
    public let links: AppLinks

    public init(user: MeUser, account: MeAccount, capabilities: Capabilities, notifications: NotificationSummary, links: AppLinks) {
        self.user = user
        self.account = account
        self.capabilities = capabilities
        self.notifications = notifications
        self.links = links
    }
}

public struct MeUser: Codable, Hashable, Sendable {
    public let id: Int
    public let name: String
    public let email: String
    public let role: String
    public let roleLabel: String
    public let isAdmin: Bool
    public let canSend: Bool
    /// Superadmin com todos os módulos: abre o painel Super Administrador em Configurações (desde 02/12/2026; o servidor
    /// antigo não manda o campo e vale false).
    public let superadmin: Bool

    public init(id: Int, name: String, email: String, role: String, roleLabel: String, isAdmin: Bool, canSend: Bool, superadmin: Bool = false) {
        self.id = id
        self.name = name
        self.email = email
        self.role = role
        self.roleLabel = roleLabel
        self.isAdmin = isAdmin
        self.canSend = canSend
        self.superadmin = superadmin
    }

    enum CodingKeys: String, CodingKey {
        case id, name, email, role, roleLabel, isAdmin, canSend, superadmin
    }

    public init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        name = try container.decode(String.self, forKey: .name)
        email = try container.decode(String.self, forKey: .email)
        role = try container.decode(String.self, forKey: .role)
        roleLabel = try container.decode(String.self, forKey: .roleLabel)
        isAdmin = try container.decode(Bool.self, forKey: .isAdmin)
        canSend = try container.decode(Bool.self, forKey: .canSend)
        superadmin = container.flexibleBool(forKey: .superadmin) ?? false
    }

    /// Até duas iniciais, para o avatar.
    public var initials: String {
        let parts = name.split(separator: " ").filter { !$0.isEmpty }
        let letters = [parts.first, parts.count > 1 ? parts.last : nil].compactMap { $0?.first }
        return letters.map { String($0).uppercased() }.joined()
    }
}

public struct MeAccount: Codable, Hashable, Sendable {
    public let id: Int?
    public let name: String?

    public init(id: Int?, name: String?) {
        self.id = id
        self.name = name
    }
}

public struct Capabilities: Codable, Hashable, Sendable {
    public let authMethods: [CapabilityOption]
    public let channels: [CapabilityOption]
    public let fileTypes: [String]
    public let maxFiles: Int
    public let maxFileMb: Int

    public init(authMethods: [CapabilityOption], channels: [CapabilityOption], fileTypes: [String], maxFiles: Int, maxFileMb: Int) {
        self.authMethods = authMethods
        self.channels = channels
        self.fileTypes = fileTypes
        self.maxFiles = maxFiles
        self.maxFileMb = maxFileMb
    }

    public func option(method: AuthMethod) -> CapabilityOption? {
        authMethods.first { $0.key == method.rawValue }
    }

    public func option(channel: Channel) -> CapabilityOption? {
        channels.first { $0.key == channel.rawValue }
    }

    public func isAvailable(method: AuthMethod) -> Bool { option(method: method)?.available ?? (method == .link) }
    public func isAvailable(channel: Channel) -> Bool { option(channel: channel)?.available ?? (channel == .email) }

    public var maxFileBytes: Int { maxFileMb * 1024 * 1024 }
}

public struct CapabilityOption: Codable, Hashable, Identifiable, Sendable {
    public let key: String
    public let label: String
    public let available: Bool
    public let reason: String?

    public init(key: String, label: String, available: Bool, reason: String?) {
        self.key = key
        self.label = label
        self.available = available
        self.reason = reason
    }

    public var id: String { key }
}

public struct AppLinks: Codable, Hashable, Sendable {
    public let web: String
    public let help: String
    public let terms: String
    public let privacy: String

    public init(web: String, help: String, terms: String, privacy: String) {
        self.web = web
        self.help = help
        self.terms = terms
        self.privacy = privacy
    }
}

/// Início (`GET /api/app/home`).
public struct HomeData: Codable, Hashable, Sendable {
    public let overview: HomeOverview
    public let tasks: [EnvelopeRow]
    /// Últimos envelopes (desde 02/12/2026): os 5 mais recentes que a pessoa enviou ou assinou.
    public let recent: [EnvelopeRow]
    /// Uso do mês do administrador de conta com limite, sem plano nem preço (regra das lojas); nil para os demais.
    public let usage: HomeUsage?

    public init(overview: HomeOverview, tasks: [EnvelopeRow], recent: [EnvelopeRow], usage: HomeUsage? = nil) {
        self.overview = overview
        self.tasks = tasks
        self.recent = recent
        self.usage = usage
    }
}

/// Envelopes enviados no mês e o limite da conta.
public struct HomeUsage: Codable, Hashable, Sendable {
    public let used: Int
    public let limit: Int

    public init(used: Int, limit: Int) {
        self.used = used
        self.limit = limit
    }

    /// Fração usada, de 0 a 1.
    public var ratio: Double { limit <= 0 ? 0 : min(1, max(0, Double(used) / Double(limit))) }
    /// No limite (ou acima dele).
    public var isFull: Bool { limit > 0 && used >= limit }
    /// A partir de 80%, antes do limite.
    public var isNear: Bool { !isFull && ratio >= 0.8 }
}

public struct HomeOverview: Codable, Hashable, Sendable {
    public let action: Int
    public let waiting: Int
    public let expiring: Int
    public let completed: Int
    public let drafts: Int

    public init(action: Int, waiting: Int, expiring: Int, completed: Int, drafts: Int) {
        self.action = action
        self.waiting = waiting
        self.expiring = expiring
        self.completed = completed
        self.drafts = drafts
    }
}

/// Destinatário dos últimos envelopes, para preencher com um toque (`GET /api/app/recipients`).
public struct RecentRecipient: Codable, Hashable, Identifiable, Sendable {
    public let name: String
    public let email: String?
    public let phone: String?
    public let channel: String?
    public let authMethod: String?

    public init(name: String, email: String?, phone: String?, channel: String?, authMethod: String?) {
        self.name = name
        self.email = email
        self.phone = phone
        self.channel = channel
        self.authMethod = authMethod
    }

    public var id: String { (email ?? phone ?? name).lowercased() }
    public var subtitle: String { email ?? PhoneNumber.format(phone) }
}

/// Resposta do login do app: o token do aparelho (mostrado uma única vez) e quem entrou.
public struct SessionResponse: Codable, Hashable, Sendable {
    public let token: String
    public let data: Me

    public init(token: String, data: Me) {
        self.token = token
        self.data = data
    }
}

public struct DeviceState: Codable, Hashable, Sendable {
    public let pushEnabled: Bool
    public let pushRegistered: Bool

    public init(pushEnabled: Bool, pushRegistered: Bool) {
        self.pushEnabled = pushEnabled
        self.pushRegistered = pushRegistered
    }
}

/// Dados do aparelho e do push enviados ao servidor (`PUT /api/app/device`); o que for nil não muda.
public struct DeviceUpdate: Codable, Hashable, Sendable {
    public var pushToken: String?
    public var pushEnvironment: String?
    public var pushEnabled: Bool?
    public var name: String?
    public var model: String?
    public var osVersion: String?
    public var appVersion: String?

    public init(pushToken: String? = nil, pushEnvironment: String? = nil, pushEnabled: Bool? = nil, name: String? = nil, model: String? = nil, osVersion: String? = nil, appVersion: String? = nil) {
        self.pushToken = pushToken
        self.pushEnvironment = pushEnvironment
        self.pushEnabled = pushEnabled
        self.name = name
        self.model = model
        self.osVersion = osVersion
        self.appVersion = appVersion
    }
}

public struct MessageResponse: Codable, Hashable, Sendable {
    public let message: String

    public init(message: String) {
        self.message = message
    }
}
