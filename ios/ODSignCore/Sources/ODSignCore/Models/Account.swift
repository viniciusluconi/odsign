import Foundation

/// Quem está no app e o que pode fazer (`GET /api/app/me`). Sem plano nem preço: o app é igual para todos.
public struct Me: Codable, Hashable, Sendable {
    public let user: MeUser
    public let account: MeAccount
    public let capabilities: Capabilities
    public let notifications: NotificationSummary
    public let links: AppLinks
    /// Sessão do Firebase do aparelho (Fase 3): active, available (o app liga) ou off; ausente nas respostas antigas.
    public let firebaseSession: String?
    /// Itens do menu lateral do site na gaveta (16/12/2026); ausente nas respostas antigas (a gaveta fica só com o básico).
    public let features: AppFeatures?
    /// Os papéis de quem assina, com os nomes do site; ausente no servidor que ainda não os manda, e a escolha não aparece.
    public let signRoles: [SignRole]?

    public init(user: MeUser, account: MeAccount, capabilities: Capabilities, notifications: NotificationSummary, links: AppLinks, firebaseSession: String? = nil, features: AppFeatures? = nil, signRoles: [SignRole]? = nil) {
        self.user = user
        self.account = account
        self.capabilities = capabilities
        self.notifications = notifications
        self.links = links
        self.firebaseSession = firebaseSession
        self.features = features
        self.signRoles = signRoles
    }

    /// A pessoa pode enviar e a conta tem o Aceite via WhatsApp no menu (disponível, com o cadeado ou
    /// indisponível com um motivo para a página; desligado ou não ativado na plataforma, o item some), como no site.
    public var showsWhatsAppSigning: Bool {
        guard user.canSend, let item = features?.whatsappSigning else { return false }
        return item.available || item.locked != nil || !(item.code == nil || item.code == "off" || item.code == "not_ready")
    }
}

/// Itens do menu lateral do site que dependem da conta (`me.features`): disponível ou, quando a conta não tem,
/// com o cadeado.
public struct AppFeatures: Codable, Hashable, Sendable {
    public let templates: FeatureState
    public let contacts: FeatureState
    public let reports: FeatureState
    public let folders: FeatureState
    public let whatsappSigning: FeatureState
    /// Preencher com IA: sem leituras no mês, indisponível com o motivo; desligada, sem motivo, e nada aparece. Ausente no servidor antigo.
    public let aiRecipients: FeatureState?

    public init(templates: FeatureState, contacts: FeatureState, reports: FeatureState, folders: FeatureState, whatsappSigning: FeatureState, aiRecipients: FeatureState? = nil) {
        self.templates = templates
        self.contacts = contacts
        self.reports = reports
        self.folders = folders
        self.whatsappSigning = whatsappSigning
        self.aiRecipients = aiRecipients
    }
}

/// Situação de um item do menu: `available`; `locked`, preenchido quando a conta não tem (o servidor manda o nome do plano que
/// tem, que o iPhone não mostra, pela regra 3.1.3 da App Store); no Aceite via WhatsApp, o `code` (off, not_ready, plan, quota…) e o motivo (`reason`, que completa "O aceite via WhatsApp …").
public struct FeatureState: Codable, Hashable, Sendable {
    public let available: Bool
    public let locked: String?
    public let code: String?
    public let reason: String?

    public init(available: Bool, locked: String? = nil, code: String? = nil, reason: String? = nil) {
        self.available = available
        self.locked = locked
        self.code = code
        self.reason = reason
    }

    /// O item aparece no menu: disponível ou com o cadeado.
    public var isListed: Bool { available || locked != nil }
    public var isLocked: Bool { !available && locked != nil }
}

public struct MeUser: Codable, Hashable, Sendable {
    public let id: Int
    public let name: String
    public let email: String
    public let role: String
    public let roleLabel: String
    public let isAdmin: Bool
    public let canSend: Bool
    public init(id: Int, name: String, email: String, role: String, roleLabel: String, isAdmin: Bool, canSend: Bool) {
        self.id = id
        self.name = name
        self.email = email
        self.role = role
        self.roleLabel = roleLabel
        self.isAdmin = isAdmin
        self.canSend = canSend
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
    /// Todos os documentos juntos, num envio só (nulo no servidor que ainda não informa: `totalMb`).
    public let maxTotalMb: Int?

    public init(authMethods: [CapabilityOption], channels: [CapabilityOption], fileTypes: [String], maxFiles: Int, maxFileMb: Int, maxTotalMb: Int? = nil) {
        self.authMethods = authMethods
        self.channels = channels
        self.fileTypes = fileTypes
        self.maxFiles = maxFiles
        self.maxFileMb = maxFileMb
        self.maxTotalMb = maxTotalMb
    }

    public func option(method: AuthMethod) -> CapabilityOption? {
        authMethods.first { $0.key == method.rawValue }
    }

    public func option(channel: Channel) -> CapabilityOption? {
        channels.first { $0.key == channel.rawValue }
    }

    public func isAvailable(method: AuthMethod) -> Bool { option(method: method)?.available ?? (method == .link) }
    public func isAvailable(channel: Channel) -> Bool { option(channel: channel)?.available ?? (channel == .email) }

    /// Forma de envio de um destinatário novo: WhatsApp, quando disponível para a conta; senão, e-mail (como no site).
    public var defaultChannel: Channel { isAvailable(channel: .whatsapp) ? .whatsapp : .email }

    /// Formas de autenticação que aparecem para o destinatário: só as disponíveis (o código por e-mail, só com o envio por
    /// e-mail) e a já escolhida, para dar para trocar.
    public func visibleMethods(channel: Channel, selected: AuthMethod) -> [AuthMethod] {
        AuthMethod.allCases.filter { $0 == selected || (isAvailable(method: $0) && ($0 != .email || channel == .email)) }
    }

    public var maxFileBytes: Int { maxFileMb * 1024 * 1024 }
    /// 28 no servidor que ainda não informa, que para um pouco antes dos 30.
    public var totalMb: Int { maxTotalMb ?? 28 }
    public var maxTotalBytes: Int { totalMb * 1024 * 1024 }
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

    /// Ver todos no cartão Aguardando você: o Início traz só os primeiros, e a lista da situação tem os outros.
    public var offersAllTasks: Bool { tasks.count >= 5 }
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
