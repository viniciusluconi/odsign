import Foundation

/// Aviso da central de notificações (o mesmo texto do sino do site, só os de envelopes).
public struct AppNotification: Codable, Hashable, Identifiable, Sendable {
    public let id: Int
    public let type: String
    public let category: String
    public let categoryLabel: String?
    /// Nome do ícone no site (FilePen, Eye, PenLine...); o app mostra o símbolo equivalente (`symbol`).
    public let icon: String
    /// accent, success, danger, warning ou neutral.
    public let tone: String
    public let actor: String?
    public let title: String
    public let body: String?
    public let url: String?
    public let external: Bool
    public let count: Int
    public let read: Bool
    public let seen: Bool
    public let createdAt: Date?
    public let envelopeId: String?

    public init(id: Int, type: String, category: String, categoryLabel: String?, icon: String, tone: String, actor: String?, title: String, body: String?, url: String?, external: Bool = false, count: Int = 1, read: Bool, seen: Bool, createdAt: Date?, envelopeId: String?) {
        self.id = id
        self.type = type
        self.category = category
        self.categoryLabel = categoryLabel
        self.icon = icon
        self.tone = tone
        self.actor = actor
        self.title = title
        self.body = body
        self.url = url
        self.external = external
        self.count = count
        self.read = read
        self.seen = seen
        self.createdAt = createdAt
        self.envelopeId = envelopeId
    }

    public var notificationTone: Tone { Tone(rawValue: tone) ?? .neutral }

    /// Símbolo do aviso no app (SF Symbols): o equivalente do ícone do site; um nome que o app não conhece vira o "i".
    public var symbol: String { Self.symbols[icon] ?? "info.circle" }

    /// Os ícones dos avisos de envelope (`MobileApp::NOTIFICATION_TYPES`) e o símbolo de cada um.
    static let symbols: [String: String] = [
        "FilePen": "signature",
        "Eye": "eye",
        "PenLine": "pencil.line",
        "FileCheck": "checkmark.seal",
        "CircleX": "xmark.circle",
        "AlarmClock": "alarm",
        "Clock": "clock",
        "Ban": "nosign",
        "TriangleAlert": "exclamationmark.triangle",
        "MessageCircle": "bubble.left",
        "Info": "info.circle",
    ]

    /// O mesmo aviso marcado como lido (para a lista mudar na hora, antes da resposta do servidor).
    public func marking(read: Bool? = nil) -> AppNotification {
        AppNotification(id: id, type: type, category: category, categoryLabel: categoryLabel, icon: icon, tone: tone, actor: actor, title: title, body: body, url: url, external: external, count: count, read: read ?? self.read, seen: true, createdAt: createdAt, envelopeId: envelopeId)
    }
}

/// Contadores: `unseen` acende o número no ícone e na aba; `unread` são as não lidas da lista.
public struct NotificationSummary: Codable, Hashable, Sendable {
    public let unseen: Int
    public let unread: Int

    public init(unseen: Int, unread: Int) {
        self.unseen = unseen
        self.unread = unread
    }

    public static let zero = NotificationSummary(unseen: 0, unread: 0)
}

public struct NotificationPage: Codable, Hashable, Sendable {
    public let data: [AppNotification]
    public let next: String?
    public let summary: NotificationSummary

    public init(data: [AppNotification], next: String?, summary: NotificationSummary) {
        self.data = data
        self.next = next
        self.summary = summary
    }

    public var slice: Slice<AppNotification> { Slice(items: data, next: next) }
}

/// Resposta das marcações (lida, não lida, excluída): os avisos alterados ou excluídos e os contadores novos.
public struct NotificationUpdate: Codable, Hashable, Sendable {
    public let ids: [Int]
    public let data: NotificationSummary

    public init(ids: [Int], data: NotificationSummary) {
        self.ids = ids
        self.data = data
    }
}

/// Abas da lista. A API ainda aceita `archived` (devolve a lista vazia) só pelos apps antigos das lojas.
public enum NotificationFilter: String, CaseIterable, Identifiable, Sendable {
    case all
    case unread

    public var id: String { rawValue }

    public var label: String {
        switch self {
        case .all: return "Todas"
        case .unread: return "Não lidas"
        }
    }
}

/// Ações de `POST /api/app/notifications/update`. Excluir é definitivo: sem ids, "Excluir lidas" (o servidor exclui só
/// as lidas). A API ainda aceita `archive` (= excluir) e `unarchive` (nada) só pelos apps antigos das lojas.
public enum NotificationAction: String, Sendable {
    case read
    case unread
    case delete

    /// A lista como fica logo depois da ação, antes da resposta do servidor (sem ids: todas as da lista; ao excluir,
    /// só as lidas). Lida na aba Não lidas e excluída saem da lista.
    public func applied(to items: [AppNotification], ids: [Int]?, filter: NotificationFilter) -> [AppNotification] {
        let targets = Set(ids ?? items.map(\.id))
        switch self {
        case .read:
            if filter == .unread {
                return items.filter { !targets.contains($0.id) }
            }
            return items.map { targets.contains($0.id) ? $0.marking(read: true) : $0 }
        case .unread:
            return items.map { targets.contains($0.id) ? $0.marking(read: false) : $0 }
        case .delete:
            return items.filter { !(targets.contains($0.id) && (ids != nil || $0.read)) }
        }
    }
}
