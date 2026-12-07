import Foundation

// Painel Super Administrador do app (`/api/app/superadmin/*`, só para o Superadmin com todos os módulos; docs/modulos/app-ios.md).
// Sem valores em dinheiro, plano, cobrança nem exclusão: o que mexe nisso fica no Superadmin do site. Os modelos lêem só
// os campos que as telas usam; os opcionais toleram o servidor antigo e campos que faltem.

// MARK: - Resumo e saúde do servidor

/// Resumo (`GET superadmin/summary`): indicadores do painel Hoje sem os de dinheiro, o que precisa de atenção e totais.
public struct SuperadminSummary: Codable, Hashable, Sendable {
    public let kpis: [SuperadminKPI]
    public let attention: [SuperadminAttention]
    public let totals: SuperadminTotals

    public init(kpis: [SuperadminKPI], attention: [SuperadminAttention], totals: SuperadminTotals) {
        self.kpis = kpis
        self.attention = attention
        self.totals = totals
    }
}

public struct SuperadminKPI: Codable, Hashable, Identifiable, Sendable {
    public let key: String
    public let label: String
    public let value: Int
    public let detail: String?

    public init(key: String, label: String, value: Int, detail: String?) {
        self.key = key
        self.label = label
        self.value = value
        self.detail = detail
    }

    public var id: String { key }
}

public struct SuperadminAttention: Codable, Hashable, Identifiable, Sendable {
    public let key: String
    public let label: String
    public let count: Int
    public let detail: String?
    public let tone: String?

    public init(key: String, label: String, count: Int, detail: String?, tone: String?) {
        self.key = key
        self.label = label
        self.count = count
        self.detail = detail
        self.tone = tone
    }

    public var id: String { key }
    public var attentionTone: Tone { Tone.from(tone) }
}

public struct SuperadminTotals: Codable, Hashable, Sendable {
    public let accounts: Int
    public let accountsSuspended: Int
    public let users: Int
    public let envelopesToday: Int
    public let envelopesMonth: Int
    public let signupsToday: Int

    public init(accounts: Int, accountsSuspended: Int, users: Int, envelopesToday: Int, envelopesMonth: Int, signupsToday: Int) {
        self.accounts = accounts
        self.accountsSuspended = accountsSuspended
        self.users = users
        self.envelopesToday = envelopesToday
        self.envelopesMonth = envelopesMonth
        self.signupsToday = signupsToday
    }

    enum CodingKeys: String, CodingKey {
        case accounts, accountsSuspended, users, envelopesToday, envelopesMonth, signupsToday
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: CodingKeys.self)
        accounts = c.flexibleInt(forKey: .accounts) ?? 0
        accountsSuspended = c.flexibleInt(forKey: .accountsSuspended) ?? 0
        users = c.flexibleInt(forKey: .users) ?? 0
        envelopesToday = c.flexibleInt(forKey: .envelopesToday) ?? 0
        envelopesMonth = c.flexibleInt(forKey: .envelopesMonth) ?? 0
        signupsToday = c.flexibleInt(forKey: .signupsToday) ?? 0
    }
}

/// Uso do servidor (`GET superadmin/health`): CPU, memória, disco e tarefas da fila que falharam.
public struct ServerHealth: Codable, Hashable, Sendable {
    public let cpu: ServerResource?
    public let memory: ServerResource?
    public let disk: ServerResource?
    public let failedJobs: Int

    public init(cpu: ServerResource?, memory: ServerResource?, disk: ServerResource?, failedJobs: Int) {
        self.cpu = cpu
        self.memory = memory
        self.disk = disk
        self.failedJobs = failedJobs
    }

    enum CodingKeys: String, CodingKey {
        case cpu, memory, disk, failedJobs
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: CodingKeys.self)
        cpu = try? c.decodeIfPresent(ServerResource.self, forKey: .cpu)
        memory = try? c.decodeIfPresent(ServerResource.self, forKey: .memory)
        disk = try? c.decodeIfPresent(ServerResource.self, forKey: .disk)
        failedJobs = c.flexibleInt(forKey: .failedJobs) ?? 0
    }
}

/// Um recurso do servidor: a porcentagem e os números de cada um (núcleos da CPU, MB da memória, GB do disco).
public struct ServerResource: Codable, Hashable, Sendable {
    public let percent: Double?
    public let cores: Int?
    public let usedMb: Double?
    public let totalMb: Double?
    public let usedGb: Double?
    public let totalGb: Double?

    public init(percent: Double?, cores: Int? = nil, usedMb: Double? = nil, totalMb: Double? = nil, usedGb: Double? = nil, totalGb: Double? = nil) {
        self.percent = percent
        self.cores = cores
        self.usedMb = usedMb
        self.totalMb = totalMb
        self.usedGb = usedGb
        self.totalGb = totalGb
    }

    enum CodingKeys: String, CodingKey {
        case percent, cores, usedMb, totalMb, usedGb, totalGb
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: CodingKeys.self)
        percent = c.flexibleDouble(forKey: .percent)
        cores = c.flexibleInt(forKey: .cores)
        usedMb = c.flexibleDouble(forKey: .usedMb)
        totalMb = c.flexibleDouble(forKey: .totalMb)
        usedGb = c.flexibleDouble(forKey: .usedGb)
        totalGb = c.flexibleDouble(forKey: .totalGb)
    }

    /// Fração usada, de 0 a 1 (nil sem a leitura).
    public var ratio: Double? { percent.map { min(1, max(0, $0 / 100)) } }

    /// "43,9%" ou "—".
    public var percentText: String {
        guard let percent else { return "—" }
        return "\(Formatting.decimal(percent))%"
    }

    /// Tom pela ocupação: âmbar a partir de 80%, vermelho a partir de 90%.
    public var tone: Tone {
        guard let percent else { return .neutral }
        return percent >= 90 ? .danger : (percent >= 80 ? .warning : .accent)
    }

    /// "4 núcleos", "6,9 de 15,6 GB", "39,6 de 192,7 GB" (nil sem os números).
    public var detail: String? {
        if let cores {
            return cores == 1 ? "1 núcleo" : "\(cores) núcleos"
        }
        if let usedMb, let totalMb, totalMb > 0 {
            return "\(Formatting.decimal(usedMb / 1024)) de \(Formatting.decimal(totalMb / 1024)) GB"
        }
        if let usedGb, let totalGb, totalGb > 0 {
            return "\(Formatting.decimal(usedGb)) de \(Formatting.decimal(totalGb)) GB"
        }
        return nil
    }
}

// MARK: - Contas e usuários

/// Situação da conta calculada pelo servidor (Ativa, Suspensa, Em atraso...), com o tom da pílula.
public struct SuperadminSituation: Codable, Hashable, Sendable {
    public let label: String
    public let tone: String?
    public let reason: String?

    public init(label: String, tone: String?, reason: String?) {
        self.label = label
        self.tone = tone
        self.reason = reason
    }

    public var situationTone: Tone { Tone.from(tone) }
}

/// Conta na lista e no detalhe (o detalhe traz também os totais, os usuários e o endereço no site).
public struct SuperadminAccount: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let name: String
    public let email: String?
    public let document: String?
    public let status: String
    public let usersCount: Int?
    public let envelopesMonth: Int?
    public let situation: SuperadminSituation?
    public let createdAt: Date?
    public let envelopesTotal: Int?
    public let lastActivityAt: Date?
    public let suspendedAt: Date?
    public let users: [SuperadminUser]?
    public let webUrl: String?

    public init(id: Int, name: String, email: String?, document: String?, status: String, usersCount: Int?, envelopesMonth: Int?, situation: SuperadminSituation?, createdAt: Date?, envelopesTotal: Int? = nil, lastActivityAt: Date? = nil, suspendedAt: Date? = nil, users: [SuperadminUser]? = nil, webUrl: String? = nil) {
        self.id = id
        self.name = name
        self.email = email
        self.document = document
        self.status = status
        self.usersCount = usersCount
        self.envelopesMonth = envelopesMonth
        self.situation = situation
        self.createdAt = createdAt
        self.envelopesTotal = envelopesTotal
        self.lastActivityAt = lastActivityAt
        self.suspendedAt = suspendedAt
        self.users = users
        self.webUrl = webUrl
    }

    public var isSuspended: Bool { status == "suspended" }
    /// Situação para a pílula (a do servidor ou, sem ela, Ativa/Suspensa).
    public var situationLabel: String { situation?.label ?? (isSuspended ? "Suspensa" : "Ativa") }
    public var situationTone: Tone { situation.map(\.situationTone) ?? (isSuspended ? .danger : .success) }
    public var webURL: URL? { webUrl.flatMap(URL.init(string:)) }
}

public struct SuperadminAccountRef: Codable, Hashable, Sendable {
    public let id: Int
    public let name: String?

    public init(id: Int, name: String?) {
        self.id = id
        self.name = name
    }
}

/// Usuário (só clientes) na lista e no detalhe (o detalhe traz celular, envelopes enviados, aparelhos e o endereço no site).
public struct SuperadminUser: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let name: String
    public let email: String
    public let role: String?
    public let roleLabel: String?
    public let status: String
    public let account: SuperadminAccountRef?
    public let lastLoginAt: Date?
    public let createdAt: Date?
    public let phone: String?
    public let envelopesSent: Int?
    public let devices: Int?
    public let webUrl: String?

    public init(id: Int, name: String, email: String, role: String?, roleLabel: String?, status: String, account: SuperadminAccountRef?, lastLoginAt: Date?, createdAt: Date?, phone: String? = nil, envelopesSent: Int? = nil, devices: Int? = nil, webUrl: String? = nil) {
        self.id = id
        self.name = name
        self.email = email
        self.role = role
        self.roleLabel = roleLabel
        self.status = status
        self.account = account
        self.lastLoginAt = lastLoginAt
        self.createdAt = createdAt
        self.phone = phone
        self.envelopesSent = envelopesSent
        self.devices = devices
        self.webUrl = webUrl
    }

    public var isBlocked: Bool { status == "blocked" }
    public var statusLabel: String {
        switch status {
        case "active": return "Ativo"
        case "blocked": return "Bloqueado"
        case "invited", "pending": return "Convidado"
        default: return status.capitalized
        }
    }
    public var statusTone: Tone {
        switch status {
        case "active": return .success
        case "blocked": return .danger
        default: return .neutral
        }
    }
    public var webURL: URL? { webUrl.flatMap(URL.init(string:)) }
}

/// Página das listas do painel (`meta` com current_page, last_page e total, como o paginador do Laravel).
public struct SuperadminPage<Item: Codable & Hashable & Sendable>: Codable, Hashable, Sendable {
    public let data: [Item]
    public let meta: SuperadminPageMeta

    public init(data: [Item], meta: SuperadminPageMeta) {
        self.data = data
        self.meta = meta
    }
}

public struct SuperadminPageMeta: Codable, Hashable, Sendable {
    public let currentPage: Int
    public let lastPage: Int
    public let total: Int

    public init(currentPage: Int, lastPage: Int, total: Int) {
        self.currentPage = currentPage
        self.lastPage = lastPage
        self.total = total
    }

    public var hasMore: Bool { currentPage < lastPage }
}

/// Resposta de uma ação (suspender, bloquear, encerrar sessões): o registro atualizado e a mensagem para a pessoa.
public struct SuperadminUpdate<Item: Codable & Hashable & Sendable>: Codable, Hashable, Sendable {
    public let data: Item
    public let message: String?

    public init(data: Item, message: String?) {
        self.data = data
        self.message = message
    }
}

public enum SuperadminAccountFilter: String, CaseIterable, Identifiable, Sendable {
    case all
    case active
    case suspended

    public var id: String { rawValue }
    public var label: String {
        switch self {
        case .all: return "Todas"
        case .active: return "Ativas"
        case .suspended: return "Suspensas"
        }
    }
}

public enum SuperadminUserFilter: String, CaseIterable, Identifiable, Sendable {
    case all
    case active
    case blocked

    public var id: String { rawValue }
    public var label: String {
        switch self {
        case .all: return "Todos"
        case .active: return "Ativos"
        case .blocked: return "Bloqueados"
        }
    }
}

extension Tone {
    /// Tom pelo nome que o servidor manda (success, danger, warning...); desconhecido fica neutro.
    public static func from(_ name: String?) -> Tone {
        guard let name else { return .neutral }
        switch name {
        case "primary", "accent": return .accent
        case "error", "destructive": return .danger
        default: return Tone(rawValue: name) ?? .neutral
        }
    }
}
