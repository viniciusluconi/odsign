import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif

/// Servidor falso em memória, com os dados de SampleData: o app roda sem rede nas prévias, nos testes de interface e
/// nas capturas da App Store (argumento de inicialização `-ODSignMock`). Responde no formato da API do app.
public actor MockStore {
    var rows: [EnvelopeRow]
    var details: [String: EnvelopeDetail] = [:]
    var notifications: [AppNotification]
    var created = 0
    // Painel Super Administrador (só com `superadmin`; as capturas da loja usam a conta comum).
    let superadmin: Bool
    var saAccounts: [SuperadminAccount]
    var saUsers: [SuperadminUser]
    var supportThreads: [SupportThread]

    public init(now: Date = Date(), superadmin: Bool = false) {
        rows = SampleData.rows(now: now)
        notifications = SampleData.notifications(now: now)
        self.superadmin = superadmin
        saAccounts = SampleData.superadminAccounts(now: now)
        saUsers = SampleData.superadminUsers(now: now)
        supportThreads = SampleData.supportThreads(now: now)
        for row in rows {
            details[row.id] = SampleData.detail(id: row.id, now: now)
        }
    }

    func summary() -> NotificationSummary {
        let open = notifications.filter { !$0.read }
        return NotificationSummary(unseen: open.filter { !$0.seen }.count, unread: open.count)
    }

    func handle(method: String, path: String, query: [String: String], body: Data?) throws -> (Int, Data, [String: String]) {
        let encoder = JSONCoding.encoder()
        func ok<T: Encodable>(_ value: T, status: Int = 200) throws -> (Int, Data, [String: String]) {
            (status, try encoder.encode(value), ["Content-Type": "application/json"])
        }
        func fail(_ status: Int, _ message: String) throws -> (Int, Data, [String: String]) {
            (status, try encoder.encode(MessageResponse(message: message)), ["Content-Type": "application/json"])
        }
        let parts = path.split(separator: "/").map(String.init)

        switch (method, parts.first ?? "", parts.count) {
        case ("POST", "sessions", 1):
            return try ok(SessionResponse(token: "ods_exemplo_do_app", data: me()), status: 201)
        case ("GET", "auth", 2) where parts[1] == "options":
            return try ok(DataEnvelope(data: AuthOptions(signup: true, google: AuthOptions.Google(clientId: "000-exemplo.apps.googleusercontent.com"), apple: true, termsUrl: "https://odsign.com.br/termos", privacyUrl: "https://odsign.com.br/privacidade")))
        case ("POST", "auth", 3) where parts[1] == "password" && parts[2] == "code":
            return try ok(CodeSent(message: "Se o e-mail estiver cadastrado, enviamos para ele um código de 6 dígitos."))
        case ("POST", "auth", 2) where parts[1] == "login" && Self.json("password", in: body) == "duas-etapas":
            // Demonstração da verificação em duas etapas: a senha "duas-etapas" pede o código (app autenticador, com o
            // SMS como alternativa); qualquer código entra.
            let challenge = #"{"message": "Digite o código da verificação em duas etapas.", "code": "two_factor", "challenge": "desafio-de-exemplo", "expires_in": 600, "method": "totp", "phone": null, "sms_fallback": "+55 11 •••••-4321"}"#
            return (403, Data(challenge.utf8), ["Content-Type": "application/json"])
        case ("POST", "auth", 3) where parts[1] == "two-factor" && parts[2] == "sms":
            return try ok(TwoFactorSMSSent(phone: "+55 11 •••••-4321", resendIn: 60))
        case ("POST", "auth", _):
            return try ok(SignedIn(status: "signed_in", token: "ods_exemplo_do_app", data: me()))
        case ("POST", "signup", 1):
            return try ok(SignupStarted(signup: "cadastro-de-exemplo", email: Self.json("email", in: body) ?? "voce@empresa.com.br", identity: Self.json("identity", in: body) != nil))
        case ("POST", "signup", 2) where parts[1] == "verify":
            return try ok(SignedIn(status: "signed_in", token: "ods_exemplo_do_app", data: me()))
        case ("POST", "signup", 2) where parts[1] == "details" && Self.json("password", in: body) == nil:
            // Sem senha é o cadastro pelo Google ou pela Apple: o e-mail já está confirmado e a conta nasce aqui.
            return try ok(SignedIn(status: "signed_in", token: "ods_exemplo_do_app", data: me()))
        case ("POST", "signup", 2):
            return try ok(CodeSent(message: "Código enviado para voce@empresa.com.br.", masked: "voce@empresa.com.br"))
        case ("DELETE", "sessions", 2):
            return (204, Data(), [:])
        case ("GET", "me", 1):
            return try ok(DataEnvelope(data: me()))
        case ("PUT", "device", 1):
            return try ok(DataEnvelope(data: DeviceState(pushEnabled: true, pushRegistered: true)))
        case ("GET", "home", 1):
            let home = SampleData.home()
            return try ok(DataEnvelope(data: HomeData(overview: home.overview, tasks: rows.filter(\.isWaitingForMe), recent: Array(rows.filter { $0.envelopeStatus != .created }.prefix(5)), usage: home.usage)))
        case ("GET", "recipients", 1):
            return try ok(DataEnvelope(data: SampleData.recentRecipients))
        case ("POST", "account-deletion", 1):
            return try ok(MessageResponse(message: "Recebemos o seu pedido de exclusão da conta. A equipe do ODSign confirma pelo seu e-mail em até 15 dias. Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei."))
        case ("GET", "envelopes", 1):
            let filter = EnvelopeFilter(rawValue: query["filter"] ?? "all") ?? .all
            let search = (query["q"] ?? "").lowercased()
            let list = rows.filter { row in
                let byFilter: Bool
                switch filter {
                case .all: byFilter = true
                case .action: byFilter = row.isWaitingForMe
                case .waiting: byFilter = row.envelopeStatus.isInProgress
                case .completed: byFilter = row.envelopeStatus == .completed
                case .drafts: byFilter = row.envelopeStatus == .created
                case .ended: byFilter = [.declined, .voided, .expired].contains(row.envelopeStatus)
                }
                return byFilter && (search.isEmpty || row.subject.lowercased().contains(search) || row.recipients.lowercased().contains(search))
            }
            return try ok(Page(data: list, meta: PageMeta(page: 1, perPage: 20, total: list.count, lastPage: 1)))
        case ("POST", "envelopes", 1):
            created += 1
            let subject = Self.field("subject", in: body) ?? "Novo envelope"
            let id = String(format: "9f000000-0000-4000-8000-%012d", created)
            let row = EnvelopeRow(id: id, subject: subject, status: "sent", statusLabel: "Em curso", recipients: Self.field("recipients[0][name]", in: body) ?? "Destinatário", progress: 0, waitingFor: Self.field("recipients[0][name]", in: body), sender: SampleData.me.user.name, senderId: SampleData.me.user.id, updatedAt: Date(), expiresAt: Date().addingTimeInterval(30 * 86_400))
            rows.insert(row, at: 0)
            let template = details[SampleData.seeds[1].id]!
            let detail = EnvelopeDetail(id: id, subject: subject, message: Self.field("message", in: body), status: "sent", statusLabel: "Em curso", signingOrderEnabled: Self.field("signing_order", in: body) == "1", currentRoutingOrder: 1, expireEnabled: true, category: nil, sender: Person(name: SampleData.me.user.name, email: SampleData.me.user.email), voidReason: nil, finalSha256: nil, originalSha256: template.originalSha256, hasFinal: false, proofs: Proofs(timestamp: nil, seal: nil, package: false), createdAt: Date(), sentAt: Date(), completedAt: nil, voidedAt: nil, declinedAt: nil, expiresAt: row.expiresAt, updatedAt: Date(), documents: [DocumentInfo(id: 990 + created, name: "documento.pdf", order: 1, pages: 1, size: SampleData.pdf.count)], recipients: [Recipient(id: 990, type: "signer", typeLabel: "Assina", name: row.waitingFor, email: Self.field("recipients[0][email]", in: body), routingOrder: 1, status: "sent", statusLabel: "Enviado", phone: nil, channel: Self.field("recipients[0][channel]", in: body) ?? "email", authMethod: Self.field("recipients[0][auth_method]", in: body), authLabel: nil, requireTaxId: true, taxId: nil, sentAt: Date(), deliveredAt: nil, signedAt: nil, declinedAt: nil, declineReason: nil)], permissions: Permissions(manage: true, send: false, resend: true, void: true, sign: false, audit: true), files: ["original"])
            details[id] = detail
            return try ok(DataEnvelope(data: detail), status: 201)
        case (_, "envelopes", _) where parts.count >= 2:
            let id = parts[1]
            guard let detail = details[id] else { return try fail(404, "Envelope não encontrado.") }
            let action = parts.count >= 3 ? parts[2] : ""
            switch (method, action) {
            case ("GET", ""):
                return try ok(DataEnvelope(data: detail))
            case ("POST", "resend"):
                return try ok(DataEnvelope(data: detail))
            case ("POST", "void"):
                let voided = Self.replacing(detail, status: .voided)
                details[id] = voided
                rows = rows.map { $0.id == id ? EnvelopeRow(id: $0.id, subject: $0.subject, status: "voided", statusLabel: "Anulado", recipients: $0.recipients, progress: $0.progress, waitingFor: nil, sender: $0.sender, senderId: $0.senderId, updatedAt: Date(), expiresAt: $0.expiresAt) : $0 }
                return try ok(DataEnvelope(data: voided))
            case ("POST", "sign"):
                guard detail.permissions.sign else { return try fail(404, "Não há assinatura sua aguardando neste envelope.") }
                struct Signing: Codable { let url: String }
                return try ok(DataEnvelope(data: Signing(url: "https://app.odsign.com.br/assinar/ExemploApp1")))
            case ("GET", "audit-events"):
                return try ok(DataEnvelope(data: SampleData.audit(id: id)))
            case ("GET", "documents"), ("GET", "files"):
                let name = action == "files" && parts.last == "package" ? "provas.zip" : "\(detail.displaySubject).pdf"
                return (200, SampleData.pdf, ["Content-Type": "application/pdf", "Content-Disposition": "attachment; filename=\"\(name)\""])
            default:
                return try fail(404, "Endpoint não encontrado.")
            }
        case (_, "superadmin", _):
            return try handleSuperadmin(method: method, parts: Array(parts.dropFirst()), query: query, body: body)
        case ("GET", "notifications", 1):
            let filter = NotificationFilter(rawValue: query["filter"] ?? "all") ?? .all
            let list = filter == .unread ? notifications.filter { !$0.read } : notifications
            return try ok(NotificationPage(data: list, next: nil, summary: summary()))
        case ("GET", "notifications", 2):
            return try ok(DataEnvelope(data: summary()))
        case ("POST", "notifications", 2) where parts[1] == "seen":
            notifications = notifications.map { $0.marking(read: $0.read) }
            return try ok(DataEnvelope(data: summary()))
        case ("POST", "notifications", 2) where parts[1] == "update":
            struct Body: Decodable {
                let action: String
                let ids: [Int]?
            }
            let request = try JSONCoding.decoder().decode(Body.self, from: body ?? Data())
            // Como o servidor: sem ids, "Marcar todas como lidas" ou "Excluir lidas" (só as lidas); excluir é de vez.
            let targets = Set(request.ids ?? notifications.map(\.id))
            let changed: [Int]
            switch request.action {
            case "read", "unread":
                let read = request.action == "read"
                changed = notifications.filter { targets.contains($0.id) && $0.read != read }.map(\.id)
                notifications = notifications.map { targets.contains($0.id) ? $0.marking(read: read) : $0 }
            case "delete":
                changed = notifications.filter { targets.contains($0.id) && (request.ids != nil || $0.read) }.map(\.id)
                notifications.removeAll { changed.contains($0.id) }
            default:
                return try fail(422, "Ação desconhecida.")
            }
            return try ok(NotificationUpdate(ids: changed, data: summary()))
        default:
            return try fail(404, "Endpoint não encontrado.")
        }
    }

    func me() -> Me {
        let base = SampleData.me.user
        let user = MeUser(id: base.id, name: base.name, email: base.email, role: base.role, roleLabel: base.roleLabel, isAdmin: base.isAdmin, canSend: base.canSend, superadmin: superadmin)
        return Me(user: user, account: SampleData.me.account, capabilities: SampleData.me.capabilities, notifications: summary(), links: SampleData.me.links)
    }

    static func field(_ name: String, in body: Data?) -> String? {
        guard let body else { return nil }
        let text = String(decoding: body, as: UTF8.self)
        let marker = "name=\"\(name)\"\r\n\r\n"
        guard let start = text.range(of: marker) else { return nil }
        let rest = text[start.upperBound...]
        guard let end = rest.range(of: "\r\n") else { return nil }
        return String(rest[..<end.lowerBound])
    }

    static func replacing(_ d: EnvelopeDetail, status: EnvelopeStatus) -> EnvelopeDetail {
        EnvelopeDetail(id: d.id, subject: d.subject, message: d.message, status: status.rawValue, statusLabel: status.label, signingOrderEnabled: d.signingOrderEnabled, currentRoutingOrder: d.currentRoutingOrder, expireEnabled: d.expireEnabled, category: d.category, sender: d.sender, voidReason: status == .voided ? "Anulado pelo app." : d.voidReason, finalSha256: d.finalSha256, originalSha256: d.originalSha256, hasFinal: d.hasFinal, proofs: d.proofs, createdAt: d.createdAt, sentAt: d.sentAt, completedAt: d.completedAt, voidedAt: status == .voided ? Date() : d.voidedAt, declinedAt: d.declinedAt, expiresAt: d.expiresAt, updatedAt: Date(), documents: d.documents, recipients: d.recipients, permissions: Permissions(manage: d.permissions.manage, send: false, resend: false, void: false, sign: false, audit: d.permissions.audit), files: d.files)
    }
}

public struct MockTransport: HTTPTransport {
    let store: MockStore
    let latency: UInt64

    /// `latency` em milissegundos (as capturas usam 0; as prévias, um pouco, para ver os estados de carregamento).
    public init(store: MockStore = MockStore(), latency: UInt64 = 0) {
        self.store = store
        self.latency = latency
    }

    public func send(_ request: URLRequest) async throws -> (Data, HTTPURLResponse) {
        if latency > 0 {
            try await Task.sleep(nanoseconds: latency * 1_000_000)
        }
        guard let url = request.url, let range = url.path.range(of: "/api/app/") else {
            throw URLError(.badURL)
        }
        let path = String(url.path[range.upperBound...])
        var query: [String: String] = [:]
        for item in URLComponents(url: url, resolvingAgainstBaseURL: false)?.queryItems ?? [] {
            query[item.name] = item.value
        }
        let (status, data, headers) = try await store.handle(method: request.httpMethod ?? "GET", path: path, query: query, body: request.httpBody)
        let response = HTTPURLResponse(url: url, statusCode: status, httpVersion: "HTTP/1.1", headerFields: headers)!
        return (data, response)
    }
}

/// Resposta `signed_in` do servidor falso.
struct SignedIn: Encodable {
    let status: String
    let token: String
    let data: Me
}

extension MockStore {
    /// Campo de texto de um corpo JSON.
    static func json(_ name: String, in body: Data?) -> String? {
        guard let body, let object = try? JSONSerialization.jsonObject(with: body) as? [String: Any] else { return nil }
        return object[name] as? String
    }
}
