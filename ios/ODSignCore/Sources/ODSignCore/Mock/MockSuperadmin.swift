import Foundation

/// Painel Super Administrador no servidor falso: as mesmas rotas e formatos de `/api/app/superadmin/*`.
extension MockStore {
    func handleSuperadmin(method: String, parts: [String], query: [String: String], body: Data?) throws -> (Int, Data, [String: String]) {
        let encoder = JSONCoding.encoder()
        func ok<T: Encodable>(_ value: T) throws -> (Int, Data, [String: String]) {
            (200, try encoder.encode(value), ["Content-Type": "application/json"])
        }
        func fail(_ status: Int, _ message: String) throws -> (Int, Data, [String: String]) {
            (status, try encoder.encode(MessageResponse(message: message)), ["Content-Type": "application/json"])
        }
        guard superadmin else {
            return try fail(403, "Esta área é só do Super Administrador.")
        }
        let search = (query["q"] ?? "").lowercased()
        let section = parts.first ?? ""
        let id = parts.count >= 2 ? Int(parts[1]) : nil
        let action = parts.count >= 3 ? parts[2...].joined(separator: "/") : ""

        switch (method, section) {
        case ("GET", "summary"):
            return try ok(DataEnvelope(data: SampleData.superadminSummary))
        case ("GET", "health"):
            return try ok(DataEnvelope(data: SampleData.serverHealth))
        case (_, "accounts"):
            guard let id else {
                let view = query["view"] ?? "all"
                let list = saAccounts.filter { account in
                    (view == "all" || account.status == view) && (search.isEmpty || account.name.lowercased().contains(search) || (account.email ?? "").lowercased().contains(search))
                }
                return try ok(SuperadminPage(data: list.map(Self.row), meta: SuperadminPageMeta(currentPage: 1, lastPage: 1, total: list.count)))
            }
            guard let index = saAccounts.firstIndex(where: { $0.id == id }) else { return try fail(404, "Conta não encontrada.") }
            if method == "POST", action == "status" {
                let suspend = Self.json("status", in: body) == "suspended"
                if suspend, id == SampleData.me.account.id {
                    return (422, try encoder.encode(ValidationBody(message: "Você não pode suspender a sua própria conta.", errors: ["status": ["Você não pode suspender a sua própria conta."]])), ["Content-Type": "application/json"])
                }
                let a = saAccounts[index]
                let updated = SuperadminAccount(id: a.id, name: a.name, email: a.email, document: a.document, status: suspend ? "suspended" : "active", usersCount: a.usersCount, envelopesMonth: a.envelopesMonth, situation: suspend ? SuperadminSituation(label: "Suspensa", tone: "danger", reason: "pela equipe") : SuperadminSituation(label: "Ativa", tone: "success", reason: nil), createdAt: a.createdAt, envelopesTotal: a.envelopesTotal, lastActivityAt: a.lastActivityAt, suspendedAt: suspend ? Date() : nil, users: a.users, webUrl: a.webUrl)
                saAccounts[index] = updated
                return try ok(SuperadminUpdate(data: updated, message: suspend ? "Conta suspensa." : "Conta reativada."))
            }
            return try ok(DataEnvelope(data: saAccounts[index]))
        case (_, "users"):
            guard let id else {
                let view = query["view"] ?? "all"
                let account = query["account"].flatMap(Int.init)
                let list = saUsers.filter { user in
                    (view == "all" || user.status == view) && (account == nil || user.account?.id == account)
                        && (search.isEmpty || user.name.lowercased().contains(search) || user.email.lowercased().contains(search))
                }
                return try ok(SuperadminPage(data: list.map(Self.row), meta: SuperadminPageMeta(currentPage: 1, lastPage: 1, total: list.count)))
            }
            guard let index = saUsers.firstIndex(where: { $0.id == id }) else { return try fail(404, "Usuário não encontrado.") }
            let u = saUsers[index]
            switch (method, action) {
            case ("POST", "status"):
                let block = Self.json("status", in: body) == "blocked"
                let updated = Self.user(u, status: block ? "blocked" : "active", devices: block ? 0 : u.devices)
                saUsers[index] = updated
                return try ok(SuperadminUpdate(data: updated, message: block ? "Usuário bloqueado." : "Usuário desbloqueado."))
            case ("POST", "password-link"):
                return try ok(MessageResponse(message: "Link de redefinição enviado para \(u.email)."))
            case ("POST", "sessions/end"):
                let updated = Self.user(u, status: u.status, devices: 0)
                saUsers[index] = updated
                return try ok(SuperadminUpdate(data: updated, message: "Sessões encerradas."))
            default:
                return try ok(DataEnvelope(data: u))
            }
        case (_, "support"):
            let counts = supportCounts()
            guard let id = parts.count >= 3 ? Int(parts[2]) : nil else {
                let queue = SupportQueue(rawValue: query["fila"] ?? "") ?? .all
                let list = supportThreads.map(\.conversation).filter { c in
                    let byQueue: Bool
                    switch queue {
                    case .all: byQueue = true
                    case .waiting: byQueue = c.isWithTeam && c.assignee == nil
                    case .mine: byQueue = c.assignee?.id == SampleData.me.user.id
                    case .unread: byQueue = c.unread > 0
                    }
                    return byQueue && (search.isEmpty || c.title.lowercased().contains(search) || (c.phone ?? "").contains(search))
                }
                return try ok(SupportConversationList(conversations: list, more: false, counts: counts))
            }
            guard let index = supportThreads.firstIndex(where: { $0.conversation.id == id }) else { return try fail(404, "Conversa não encontrada.") }
            let thread = supportThreads[index]
            let c = thread.conversation
            let me = SupportPerson(id: SampleData.me.user.id, name: SampleData.me.user.name)
            var items = thread.items
            var conversation = Self.conversation(c, unread: 0)
            switch (method, parts.count >= 4 ? parts[3] : "") {
            case ("POST", "messages"):
                guard c.windowOpen else {
                    let text = "A janela de 24 horas do WhatsApp está fechada: a pessoa precisa mandar uma mensagem antes."
                    return (422, try encoder.encode(ValidationBody(message: text, errors: ["text": [text]])), ["Content-Type": "application/json"])
                }
                let text = Self.json("text", in: body) ?? ""
                items.append(SupportItem(key: "out-\(900 + items.count)", kind: "out", at: Date(), text: text, source: "team", label: me.name, status: "sent", statusLabel: "Enviada"))
            case ("POST", "media"):
                guard c.windowOpen else {
                    let text = "A janela de 24 horas do WhatsApp está fechada: a pessoa precisa mandar uma mensagem antes."
                    return (422, try encoder.encode(ValidationBody(message: text, errors: ["file": [text]])), ["Content-Type": "application/json"])
                }
                let media = SupportMedia(type: "audio", mime: "audio/mp4", name: "mensagem-de-voz.m4a", size: body?.count, voice: true, url: "https://app.odsign.com.br/arquivo")
                items.append(SupportItem(key: "out-\(900 + items.count)", kind: "out", at: Date(), text: nil, source: "team", label: me.name, typeLabel: "Áudio", status: "sent", statusLabel: "Enviada", media: media))
            case ("GET", "files"):
                // A demonstração não guarda arquivos.
                return try fail(404, "O arquivo não está disponível na demonstração.")
            case ("POST", "take"):
                conversation = Self.conversation(c, unread: 0, mode: "human", assignee: me)
                items.append(SupportItem(key: "ev-\(900 + items.count)", kind: "event", at: Date(), text: "\(me.name) assumiu a conversa"))
            case ("POST", "release"):
                conversation = Self.conversation(c, unread: 0, mode: "ai", assignee: nil, clearAssignee: true)
                items.append(SupportItem(key: "ev-\(900 + items.count)", kind: "event", at: Date(), text: "\(me.name) devolveu a conversa"))
            default:
                break
            }
            supportThreads[index] = SupportThread(conversation: conversation, counts: .zero, items: items, hasMore: false)
            return try ok(SupportThread(conversation: conversation, counts: supportCounts(), items: items, hasMore: false))
        default:
            return try fail(404, "Endpoint não encontrado.")
        }
    }

    func supportCounts() -> SupportCounts {
        let list = supportThreads.map(\.conversation)
        return SupportCounts(
            waiting: list.filter { $0.isWithTeam && $0.assignee == nil }.count,
            mine: list.filter { $0.assignee?.id == SampleData.me.user.id }.count,
            unread: list.filter { $0.unread > 0 }.count
        )
    }

    /// Linha da lista: sem os campos do detalhe.
    static func row(_ a: SuperadminAccount) -> SuperadminAccount {
        SuperadminAccount(id: a.id, name: a.name, email: a.email, document: a.document, status: a.status, usersCount: a.usersCount, envelopesMonth: a.envelopesMonth, situation: a.situation, createdAt: a.createdAt)
    }

    static func row(_ u: SuperadminUser) -> SuperadminUser {
        SuperadminUser(id: u.id, name: u.name, email: u.email, role: u.role, roleLabel: u.roleLabel, status: u.status, account: u.account, lastLoginAt: u.lastLoginAt, createdAt: u.createdAt)
    }

    static func user(_ u: SuperadminUser, status: String, devices: Int?) -> SuperadminUser {
        SuperadminUser(id: u.id, name: u.name, email: u.email, role: u.role, roleLabel: u.roleLabel, status: status, account: u.account, lastLoginAt: u.lastLoginAt, createdAt: u.createdAt, phone: u.phone, envelopesSent: u.envelopesSent, devices: devices, webUrl: u.webUrl)
    }

    static func conversation(_ c: SupportConversation, unread: Int, mode: String? = nil, assignee: SupportPerson? = nil, clearAssignee: Bool = false) -> SupportConversation {
        SupportConversation(id: c.id, title: c.title, phone: c.phone, preview: c.preview, direction: c.direction, lastMessageAt: c.lastMessageAt, unread: unread, mode: mode ?? c.mode, assignee: clearAssignee ? nil : (assignee ?? c.assignee), windowOpen: c.windowOpen, account: c.account, user: c.user, windowEndsAt: c.windowEndsAt)
    }
}

/// Erro 422 no formato do Laravel.
struct ValidationBody: Encodable {
    let message: String
    let errors: [String: [String]]
}
