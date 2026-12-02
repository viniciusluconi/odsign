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

// MARK: - Atendimento (WhatsApp com a equipe)

/// Filas do Atendimento (`fila` da lista); `all` não filtra.
public enum SupportQueue: String, CaseIterable, Identifiable, Sendable {
    case all = ""
    case waiting = "aguardando"
    case mine = "comigo"
    case unread = "nao-lidas"

    public var id: String { rawValue.isEmpty ? "todas" : rawValue }
    public var label: String {
        switch self {
        case .all: return "Todas"
        case .waiting: return "Aguardando"
        case .mine: return "Comigo"
        case .unread: return "Não lidas"
        }
    }

    public func count(in counts: SupportCounts) -> Int? {
        switch self {
        case .all: return nil
        case .waiting: return counts.waiting
        case .mine: return counts.mine
        case .unread: return counts.unread
        }
    }
}

public struct SupportCounts: Codable, Hashable, Sendable {
    public let waiting: Int
    public let mine: Int
    public let unread: Int

    public init(waiting: Int, mine: Int, unread: Int) {
        self.waiting = waiting
        self.mine = mine
        self.unread = unread
    }

    public static let zero = SupportCounts(waiting: 0, mine: 0, unread: 0)

    enum CodingKeys: String, CodingKey {
        case waiting, mine, unread
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: CodingKeys.self)
        waiting = c.flexibleInt(forKey: .waiting) ?? 0
        mine = c.flexibleInt(forKey: .mine) ?? 0
        unread = c.flexibleInt(forKey: .unread) ?? 0
    }
}

public struct SupportPerson: Codable, Hashable, Sendable {
    public let id: Int
    public let name: String
    public let email: String?

    public init(id: Int, name: String, email: String? = nil) {
        self.id = id
        self.name = name
        self.email = email
    }
}

/// Conversa na lista e no cabeçalho da conversa aberta (`user` e `window_ends_at` só na aberta).
public struct SupportConversation: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let title: String
    public let phone: String?
    public let preview: String?
    public let direction: String?
    public let lastMessageAt: Date?
    public let unread: Int
    /// "human": a equipe atende; "ai": as respostas automáticas atendem (o valor ficou do tempo do assistente).
    public let mode: String?
    public let assignee: SupportPerson?
    /// Janela de 24 h do WhatsApp aberta: a equipe pode mandar mensagem livre.
    public let windowOpen: Bool
    public let account: String?
    public let user: SupportPerson?
    public let windowEndsAt: Date?

    public init(id: Int, title: String, phone: String?, preview: String?, direction: String?, lastMessageAt: Date?, unread: Int, mode: String?, assignee: SupportPerson?, windowOpen: Bool, account: String?, user: SupportPerson? = nil, windowEndsAt: Date? = nil) {
        self.id = id
        self.title = title
        self.phone = phone
        self.preview = preview
        self.direction = direction
        self.lastMessageAt = lastMessageAt
        self.unread = unread
        self.mode = mode
        self.assignee = assignee
        self.windowOpen = windowOpen
        self.account = account
        self.user = user
        self.windowEndsAt = windowEndsAt
    }

    enum CodingKeys: String, CodingKey {
        case id, title, phone, preview, direction, lastMessageAt, unread, mode, assignee, windowOpen, account, user, windowEndsAt
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: CodingKeys.self)
        id = try c.decode(Int.self, forKey: .id)
        title = (try? c.decodeIfPresent(String.self, forKey: .title)) ?? "Conversa"
        phone = try? c.decodeIfPresent(String.self, forKey: .phone)
        preview = try? c.decodeIfPresent(String.self, forKey: .preview)
        direction = try? c.decodeIfPresent(String.self, forKey: .direction)
        lastMessageAt = try? c.decodeIfPresent(Date.self, forKey: .lastMessageAt)
        unread = c.flexibleInt(forKey: .unread) ?? 0
        mode = try? c.decodeIfPresent(String.self, forKey: .mode)
        assignee = try? c.decodeIfPresent(SupportPerson.self, forKey: .assignee)
        windowOpen = c.flexibleBool(forKey: .windowOpen) ?? false
        account = try? c.decodeIfPresent(String.self, forKey: .account)
        user = try? c.decodeIfPresent(SupportPerson.self, forKey: .user)
        windowEndsAt = try? c.decodeIfPresent(Date.self, forKey: .windowEndsAt)
    }

    /// A equipe atende (as respostas automáticas estão paradas).
    public var isWithTeam: Bool { mode == "human" }

    /// "Aguardando a equipe", "Com Ana" ou "Respostas automáticas".
    public var modeLabel: String {
        if let assignee { return "Com \(assignee.name)" }
        return isWithTeam ? "Aguardando a equipe" : "Respostas automáticas"
    }
}

/// Lista do Atendimento (`GET superadmin/support/conversations`).
public struct SupportConversationList: Codable, Hashable, Sendable {
    public let conversations: [SupportConversation]
    public let more: Bool
    public let counts: SupportCounts

    public init(conversations: [SupportConversation], more: Bool, counts: SupportCounts) {
        self.conversations = conversations
        self.more = more
        self.counts = counts
    }

    enum CodingKeys: String, CodingKey {
        case conversations, more, counts
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: CodingKeys.self)
        conversations = try c.decode([SupportConversation].self, forKey: .conversations)
        more = c.flexibleBool(forKey: .more) ?? false
        counts = (try? c.decodeIfPresent(SupportCounts.self, forKey: .counts)) ?? .zero
    }
}

/// Conversa aberta (o GET, responder, assumir e devolver respondem igual). O `summary` do servidor (conta e cobrança) fica
/// de fora: o app não mostra valores.
public struct SupportThread: Codable, Hashable, Sendable {
    public let conversation: SupportConversation
    public let counts: SupportCounts
    public let items: [SupportItem]
    public let hasMore: Bool

    public init(conversation: SupportConversation, counts: SupportCounts, items: [SupportItem], hasMore: Bool) {
        self.conversation = conversation
        self.counts = counts
        self.items = items
        self.hasMore = hasMore
    }

    enum CodingKeys: String, CodingKey {
        case conversation, counts, items, hasMore
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: CodingKeys.self)
        conversation = try c.decode(SupportConversation.self, forKey: .conversation)
        counts = (try? c.decodeIfPresent(SupportCounts.self, forKey: .counts)) ?? .zero
        items = (try? c.decodeIfPresent([SupportItem].self, forKey: .items)) ?? []
        hasMore = c.flexibleBool(forKey: .hasMore) ?? false
    }
}

/// Item da conversa: mensagem recebida (`in`), enviada (`out`: pela equipe, automática ou aviso) ou registro (`event`).
public struct SupportItem: Codable, Hashable, Identifiable, Sendable {
    public enum Kind: String, Sendable {
        case received = "in"
        case sent = "out"
        case event
    }

    public let key: String
    public let kind: String
    public let at: Date?
    public let text: String?
    /// Enviada: team, auto, template (aviso da plataforma) ou ai (histórico).
    public let source: String?
    /// Enviada: quem mandou ("Ana Suporte") ou o nome da resposta automática.
    public let label: String?
    public let typeLabel: String?
    public let status: String?
    public let statusLabel: String?
    public let error: String?
    /// Arquivo da mensagem (imagem, vídeo, áudio, documento ou localização); nil nas mensagens só de texto.
    public let media: SupportMedia?

    public init(key: String, kind: String, at: Date?, text: String?, source: String? = nil, label: String? = nil, typeLabel: String? = nil, status: String? = nil, statusLabel: String? = nil, error: String? = nil, media: SupportMedia? = nil) {
        self.key = key
        self.kind = kind
        self.at = at
        self.text = text
        self.source = source
        self.label = label
        self.typeLabel = typeLabel
        self.status = status
        self.statusLabel = statusLabel
        self.error = error
        self.media = media
    }

    enum CodingKeys: String, CodingKey {
        case key, kind, at, text, source, label, typeLabel, status, statusLabel, error, media
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: CodingKeys.self)
        key = try c.decode(String.self, forKey: .key)
        kind = (try? c.decodeIfPresent(String.self, forKey: .kind)) ?? "event"
        at = try? c.decodeIfPresent(Date.self, forKey: .at)
        text = try? c.decodeIfPresent(String.self, forKey: .text)
        source = try? c.decodeIfPresent(String.self, forKey: .source)
        label = try? c.decodeIfPresent(String.self, forKey: .label)
        typeLabel = try? c.decodeIfPresent(String.self, forKey: .typeLabel)
        status = try? c.decodeIfPresent(String.self, forKey: .status)
        statusLabel = try? c.decodeIfPresent(String.self, forKey: .statusLabel)
        error = try? c.decodeIfPresent(String.self, forKey: .error)
        media = try? c.decodeIfPresent(SupportMedia.self, forKey: .media)
    }

    public var id: String { key }

    /// O texto da mensagem sem espaços nas pontas (a legenda, nas mensagens com arquivo); nil sem texto.
    public var caption: String? {
        let body = (text ?? "").trimmingCharacters(in: .whitespacesAndNewlines)
        return body.isEmpty ? nil : body
    }

    /// Situação do envio no formato dos checks do WhatsApp (só nas enviadas).
    public var delivery: SupportDelivery {
        switch status {
        case "read": return .read
        case "delivered": return .delivered
        case "sent": return .sent
        case "failed", "skipped": return .failed
        default: return .pending
        }
    }
    public var itemKind: Kind { Kind(rawValue: kind) ?? .event }
    public var failed: Bool { status == "failed" }

    /// O texto do balão: a mensagem ou, sem texto (foto, áudio...), o tipo entre colchetes.
    public var displayText: String {
        let body = (text ?? "").trimmingCharacters(in: .whitespacesAndNewlines)
        if !body.isEmpty { return body }
        if let typeLabel, !typeLabel.isEmpty { return "[\(typeLabel)]" }
        return "[Mensagem sem texto]"
    }
}

/// Situação do envio de uma mensagem da equipe: na fila (relógio), enviada (um check), entregue (dois checks), lida (dois
/// checks azuis) ou com falha.
public enum SupportDelivery: Sendable {
    case pending
    case sent
    case delivered
    case read
    case failed
}

/// Arquivo de uma mensagem do Atendimento. A `url` do servidor é a do site (sessão): o app baixa o arquivo pela rota do
/// app (`support/conversations/{id}/files/{key}`), com o token do aparelho; a `url` só diz se o arquivo está disponível
/// (e, na localização, é o link do mapa).
public struct SupportMedia: Codable, Hashable, Sendable {
    public enum Kind: String, Sendable {
        case image, video, audio, document, location, other
    }

    public let type: String
    public let mime: String?
    public let name: String?
    public let size: Int?
    public let voice: Bool
    public let url: String?
    public let error: String?

    public init(type: String, mime: String? = nil, name: String? = nil, size: Int? = nil, voice: Bool = false, url: String? = nil, error: String? = nil) {
        self.type = type
        self.mime = mime
        self.name = name
        self.size = size
        self.voice = voice
        self.url = url
        self.error = error
    }

    enum CodingKeys: String, CodingKey {
        case type, mime, name, size, voice, url, error
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: CodingKeys.self)
        type = (try? c.decodeIfPresent(String.self, forKey: .type)) ?? "document"
        mime = try? c.decodeIfPresent(String.self, forKey: .mime)
        name = try? c.decodeIfPresent(String.self, forKey: .name)
        size = c.flexibleInt(forKey: .size)
        voice = c.flexibleBool(forKey: .voice) ?? false
        url = try? c.decodeIfPresent(String.self, forKey: .url)
        error = try? c.decodeIfPresent(String.self, forKey: .error)
    }

    public var kind: Kind { Kind(rawValue: type) ?? .other }
    /// O arquivo pode ser baixado (sem erro e com o endereço no servidor).
    public var isAvailable: Bool { url != nil && (error ?? "").isEmpty }
    /// Link do mapa, só na localização.
    public var locationURL: URL? { kind == .location ? url.flatMap(URL.init(string:)) : nil }

    /// "Documento", "contrato.pdf"...
    public var displayName: String {
        if let name, !name.isEmpty { return name }
        switch kind {
        case .image: return "Imagem"
        case .video: return "Vídeo"
        case .audio: return voice ? "Mensagem de voz" : "Áudio"
        case .location: return "Localização"
        case .document, .other: return "Documento"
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
