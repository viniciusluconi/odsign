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
        default:
            return try fail(404, "Endpoint não encontrado.")
        }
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
}

/// Erro 422 no formato do Laravel.
struct ValidationBody: Encodable {
    let message: String
    let errors: [String: [String]]
}
