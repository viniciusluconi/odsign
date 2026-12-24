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
    var profile = SampleData.profile
    var pendingSetup: TwoFactorSetup?
    var contacts = SampleData.contacts
    var templates: [TemplateDetail]
    let ai: Bool

    /// `ai`: a conta com o Preencher com IA.
    public init(now: Date = Date(), ai: Bool = false) {
        self.ai = ai
        rows = SampleData.rows(now: now)
        notifications = SampleData.notifications(now: now)
        templates = SampleData.templates(now: now)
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
            return try ok(DataEnvelope(data: AuthOptions(signup: true, google: AuthOptions.Google(clientId: "000-exemplo.apps.googleusercontent.com"), apple: true, phone: AuthOptions.Phone(channels: [.whatsapp, .sms]), termsUrl: "https://odsign.com.br/termos", privacyUrl: "https://odsign.com.br/privacidade")))
        case ("POST", "auth", 3) where parts[1] == "password" && parts[2] == "code":
            return try ok(CodeSent(message: "Se o e-mail estiver cadastrado, enviamos para ele um código de 6 dígitos."))
        case ("POST", "auth", 3) where parts[1] == "phone" && parts[2] == "code":
            // Demonstração da entrada com o telefone: o código "já foi enviado"; qualquer código entra.
            return try ok(PhoneCodeSent(phone: "+55 11 •••••-4321", channel: PhoneChannel(rawValue: Self.json("channel", in: body) ?? "") ?? .whatsapp))
        case ("POST", "auth", 2) where parts[1] == "login" && Self.json("password", in: body) == "duas-etapas-whatsapp":
            // Demonstração da verificação em duas etapas pelo WhatsApp: o código "já foi enviado"; qualquer código entra.
            let challenge = #"{"message": "Enviamos um código pelo WhatsApp para +55 11 •••••-4321. Digite-o para entrar.", "code": "two_factor", "challenge": "desafio-de-exemplo", "expires_in": 600, "method": "whatsapp", "phone": "+55 11 •••••-4321", "resend_in": 60, "send_error": null}"#
            return (403, Data(challenge.utf8), ["Content-Type": "application/json"])
        case ("POST", "auth", 3) where parts[1] == "two-factor" && parts[2] == "whatsapp":
            return try ok(TwoFactorCodeSent(phone: "+55 11 •••••-4321", resendIn: 60))
        case ("POST", "auth", 2) where parts[1] == "login" && Self.json("password", in: body) == "duas-etapas":
            // Demonstração da verificação em duas etapas: a senha "duas-etapas" pede o código do app
            // autenticador; qualquer código entra.
            let challenge = #"{"message": "Digite o código da verificação em duas etapas.", "code": "two_factor", "challenge": "desafio-de-exemplo", "expires_in": 600, "method": "totp"}"#
            return (403, Data(challenge.utf8), ["Content-Type": "application/json"])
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
        case ("GET", "envelopes", 1) where (query["filter"] ?? "").hasPrefix("f"):
            let id = Int((query["filter"] ?? "").dropFirst()) ?? 0
            let list = SampleData.folderRows(id, from: rows)
            return try ok(Page(data: list, meta: PageMeta(page: 1, perPage: 20, total: list.count, lastPage: 1)))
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
        // A leitura começa em curso, e a primeira consulta já traz as sugestões.
        case ("POST", "ai-readings", 1):
            return try ok(DataEnvelope(data: AiReading(id: SampleData.aiReading.id, status: "reading")), status: 201)
        case ("GET", "ai-readings", 2):
            return try ok(DataEnvelope(data: SampleData.aiReading))
        case ("DELETE", "ai-readings", 2):
            return (204, Data(), [:])
        case ("POST", "envelopes", 1):
            let detail = createEnvelope(subject: Self.field("subject", in: body) ?? "Novo envelope", message: Self.field("message", in: body), signingOrder: Self.field("signing_order", in: body) == "1", name: Self.field("recipients[0][name]", in: body), email: Self.field("recipients[0][email]", in: body), channel: Self.field("recipients[0][channel]", in: body), authMethod: Self.field("recipients[0][auth_method]", in: body) ?? Self.field("recipients[0][auth_methods][]", in: body))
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
        case (_, "profile", _), (_, "two-factor", _):
            return try settings(method: method, parts: parts, body: body)
        case ("GET", "folders", 1):
            return try ok(DataEnvelope(data: SampleData.folders))
        case (_, "templates", _), (_, "contacts", _), ("GET", "reports", 1):
            return try library(method: method, parts: parts, query: query, body: body)
        default:
            return try fail(404, "Endpoint não encontrado.")
        }
    }

    func me() -> Me {
        Me(user: SampleData.me.user, account: SampleData.me.account, capabilities: SampleData.me.capabilities, notifications: summary(), links: SampleData.me.links, features: ai ? SampleData.featuresWithAi : SampleData.me.features, signRoles: SampleData.me.signRoles)
    }

    /// Envelope novo e enviado (Preparar, o Aceite via WhatsApp e o Usar modelo), no topo da lista.
    func createEnvelope(subject: String, message: String?, signingOrder: Bool, name: String?, email: String?, channel: String?, authMethod: String?) -> EnvelopeDetail {
        created += 1
        let id = String(format: "9f000000-0000-4000-8000-%012d", created)
        let row = EnvelopeRow(id: id, subject: subject, status: "sent", statusLabel: "Em curso", recipients: name ?? "Destinatário", progress: 0, waitingFor: name, sender: SampleData.me.user.name, senderId: SampleData.me.user.id, updatedAt: Date(), expiresAt: Date().addingTimeInterval(30 * 86_400))
        rows.insert(row, at: 0)
        let template = details[SampleData.seeds[1].id]!
        let detail = EnvelopeDetail(id: id, subject: subject, message: message, status: "sent", statusLabel: "Em curso", signingOrderEnabled: signingOrder, currentRoutingOrder: 1, expireEnabled: true, category: nil, sender: Person(name: SampleData.me.user.name, email: SampleData.me.user.email), voidReason: nil, finalSha256: nil, originalSha256: template.originalSha256, hasFinal: false, proofs: Proofs(timestamp: nil, seal: nil, package: false), createdAt: Date(), sentAt: Date(), completedAt: nil, voidedAt: nil, declinedAt: nil, expiresAt: row.expiresAt, updatedAt: Date(), documents: [DocumentInfo(id: 990 + created, name: "documento.pdf", order: 1, pages: 1, size: SampleData.pdf.count)], recipients: [Recipient(id: 990, type: "signer", typeLabel: "Assina", name: name, email: email, routingOrder: 1, status: "sent", statusLabel: "Enviado", phone: nil, channel: channel ?? "email", authMethod: authMethod, authLabel: nil, requireTaxId: true, taxId: nil, sentAt: Date(), deliveredAt: nil, signedAt: nil, declinedAt: nil, declineReason: nil)], permissions: Permissions(manage: true, send: false, resend: true, void: true, sign: false, audit: true), files: ["original"])
        details[id] = detail
        return detail
    }

    /// Erro de validação (422) no formato do Laravel.
    static func invalid(_ field: String, _ message: String) throws -> (Int, Data, [String: String]) {
        let body = try JSONSerialization.data(withJSONObject: ["message": message, "errors": [field: [message]]])
        return (422, body, ["Content-Type": "application/json"])
    }

    /// Meu perfil e Segurança: o nome, o e-mail pelo código, a senha e a verificação em duas etapas (qualquer código de 6
    /// dígitos vale; "000000" é o código errado).
    func settings(method: String, parts: [String], body: Data?) throws -> (Int, Data, [String: String]) {
        let encoder = JSONCoding.encoder()
        func ok<T: Encodable>(_ value: T) throws -> (Int, Data, [String: String]) {
            (200, try encoder.encode(value), ["Content-Type": "application/json"])
        }
        func result(_ message: String?, setup: TwoFactorSetup? = nil, codes: [String] = []) throws -> (Int, Data, [String: String]) {
            try ok(ProfileResult(message: message, profile: profile, setup: setup, recoveryCodes: codes))
        }
        let code = Self.json("code", in: body)
        let wrongCode = code == "000000"
        let route = parts.joined(separator: "/")
        switch (method, route) {
        case ("GET", "profile"):
            return try ok(DataEnvelope(data: profile))
        case ("PUT", "profile"):
            let name = (Self.json("name", in: body) ?? "").trimmingCharacters(in: .whitespaces)
            guard !name.isEmpty else { return try Self.invalid("name", "O campo nome é obrigatório.") }
            profile = profile.with(name: name)
            return try result("Perfil atualizado.")
        case ("POST", "profile/email"):
            let email = (Self.json("email", in: body) ?? "").lowercased()
            guard EmailAddress.isValid(email) else { return try Self.invalid("email", "Informe um e-mail válido.") }
            guard !(Self.json("current_password", in: body) ?? "").isEmpty else { return try Self.invalid("current_password", "Confirme com a sua senha atual.") }
            profile = profile.with(emailChange: .some(email))
            return try result("Enviamos um código para \(email).")
        case ("POST", "profile/email/confirm"):
            guard !wrongCode else { return try Self.invalid("code", "Código incorreto. Confira o e-mail e tente de novo.") }
            profile = profile.with(email: profile.emailChange ?? profile.email, emailChange: .some(nil))
            return try result("E-mail de login trocado. Use o novo endereço para entrar.")
        case ("DELETE", "profile/email"):
            profile = profile.with(emailChange: .some(nil))
            return try result("Troca de e-mail cancelada.")
        case ("PUT", "profile/password"):
            guard !(Self.json("current_password", in: body) ?? "").isEmpty else { return try Self.invalid("current_password", "Digite a senha atual.") }
            guard Self.json("password", in: body) == Self.json("password_confirmation", in: body) else { return try Self.invalid("password", "As senhas não conferem.") }
            return try ok(MessageResponse(message: "Senha alterada."))
        case ("POST", "profile/password/link"):
            return try ok(MessageResponse(message: "Enviamos para \(profile.email) um link para criar uma nova senha. Ele vale por 7 dias."))
        case ("POST", "two-factor/totp"), ("POST", "two-factor/whatsapp"):
            if profile.twoFactor.enabled && (code ?? "").isEmpty {
                return try Self.invalid("code", "Digite o código da verificação em duas etapas.")
            }
            guard !wrongCode else { return try Self.invalid("code", "Código inválido. Tente de novo.") }
            let setup = route.hasSuffix("whatsapp") ? TwoFactorSetup(method: TwoFactorSetup.whatsapp, phone: profile.twoFactor.phone, resendIn: 60) : SampleData.totpSetup
            pendingSetup = setup
            return try result(setup.isWhatsApp ? "Enviamos um código pelo WhatsApp para \(profile.twoFactor.phone ?? "o seu celular")." : nil, setup: setup)
        case ("POST", "two-factor/code"):
            return try ok(MessageResponse(message: "Enviamos um código pelo WhatsApp para \(profile.twoFactor.phone ?? "o seu celular")."))
        case ("POST", "two-factor/confirm"):
            guard let setup = pendingSetup else { return try Self.invalid("code", "Comece a ativação de novo.") }
            guard !wrongCode, (code ?? "").count >= 6 else { return try Self.invalid("code", "Código inválido. Tente de novo.") }
            let first = !profile.twoFactor.enabled
            let state = profile.twoFactor
            profile = profile.with(twoFactor: TwoFactorState(enabled: true, method: setup.method, phone: state.phone, whatsappAvailable: state.whatsappAvailable, required: state.required, codesLeft: first ? SampleData.recoveryCodes.count : state.codesLeft))
            pendingSetup = nil
            return try result(first ? "Verificação em duas etapas ativada. Guarde os códigos de recuperação." : "Forma da verificação em duas etapas alterada. Os códigos de recuperação continuam os mesmos.", codes: first ? SampleData.recoveryCodes : [])
        case ("DELETE", "two-factor/setup"):
            pendingSetup = nil
            return try result(nil)
        case ("POST", "two-factor/recovery-codes"), ("DELETE", "two-factor"):
            guard profile.twoFactor.enabled else { return try Self.invalid("code", "A verificação em duas etapas não está ativa.") }
            guard !(code ?? "").isEmpty else { return try Self.invalid("code", "Digite o código da verificação em duas etapas.") }
            guard !wrongCode else { return try Self.invalid("code", "Código inválido. Tente de novo.") }
            let state = profile.twoFactor
            if method == "DELETE" {
                profile = profile.with(twoFactor: TwoFactorState(enabled: false, method: nil, phone: state.phone, whatsappAvailable: state.whatsappAvailable, required: state.required, codesLeft: 0))
                return try result("Verificação em duas etapas desativada.")
            }
            profile = profile.with(twoFactor: TwoFactorState(enabled: true, method: state.method, phone: state.phone, whatsappAvailable: state.whatsappAvailable, required: state.required, codesLeft: SampleData.recoveryCodes.count))
            return try result("Códigos de recuperação novos gerados. Os anteriores deixaram de valer.", codes: SampleData.recoveryCodes.reversed())
        default:
            return (404, try encoder.encode(MessageResponse(message: "Endpoint não encontrado.")), ["Content-Type": "application/json"])
        }
    }

    /// Modelos (lista, modelo e Usar modelo), contatos (lista, adicionar, editar e excluir) e relatórios.
    func library(method: String, parts: [String], query: [String: String], body: Data?) throws -> (Int, Data, [String: String]) {
        let encoder = JSONCoding.encoder()
        func ok<T: Encodable>(_ value: T, status: Int = 200) throws -> (Int, Data, [String: String]) {
            (status, try encoder.encode(value), ["Content-Type": "application/json"])
        }
        func notFound(_ message: String) throws -> (Int, Data, [String: String]) {
            (404, try encoder.encode(MessageResponse(message: message)), ["Content-Type": "application/json"])
        }
        let search = (query["q"] ?? "").lowercased()
        switch (method, parts.first ?? "", parts.count) {
        case ("GET", "templates", 1):
            let list = templates.filter { search.isEmpty || $0.name.lowercased().contains(search) || ($0.description ?? "").lowercased().contains(search) }.map(\.row)
            return try ok(Page(data: list, meta: PageMeta(page: 1, perPage: 20, total: list.count, lastPage: 1)))
        case ("GET", "templates", 2):
            guard let template = templates.first(where: { $0.id == parts[1] }) else { return try notFound("Modelo não encontrado.") }
            return try ok(DataEnvelope(data: template))
        case ("POST", "templates", 3) where parts[2] == "use":
            guard let template = templates.first(where: { $0.id == parts[1] }) else { return try notFound("Modelo não encontrado.") }
            let use = try JSONCoding.decoder().decode(TemplateUse.self, from: body ?? Data())
            guard use.recipients.count == template.recipients.count else { return try Self.invalid("recipients", "Preencha todos os papéis do modelo.") }
            let first = use.recipients.first
            let detail = createEnvelope(subject: use.subject ?? template.subject ?? template.name, message: use.message ?? template.message, signingOrder: template.signingOrder, name: first?.name, email: first?.email, channel: first?.channel, authMethod: template.recipients.first?.authMethod)
            return try ok(DataEnvelope(data: detail), status: 201)
        case ("GET", "contacts", 1):
            let list = contacts.filter { search.isEmpty || $0.name.lowercased().contains(search) || ($0.email ?? "").lowercased().contains(search) || ($0.company ?? "").lowercased().contains(search) }
            return try ok(Page(data: list, meta: PageMeta(page: 1, perPage: 30, total: list.count, lastPage: 1)))
        case ("POST", "contacts", 1), ("PUT", "contacts", 2):
            let input = try JSONCoding.decoder().decode(ContactBody.self, from: body ?? Data())
            guard !input.name.trimmingCharacters(in: .whitespaces).isEmpty else { return try Self.invalid("name", "O campo nome é obrigatório.") }
            let id = parts.count == 2 ? Int(parts[1]) ?? 0 : (contacts.map(\.id).max() ?? 0) + 1
            let contact = Contact(id: id, name: input.name, email: input.email?.lowercased(), phone: PhoneNumber.normalize(input.phone), taxId: input.taxId, company: input.company)
            if let index = contacts.firstIndex(where: { $0.id == id }) {
                contacts[index] = contact
                return try ok(ContactResult(message: "Contato atualizado.", data: contact))
            }
            guard parts.count == 1 else { return try notFound("Contato não encontrado.") }
            contacts.append(contact)
            contacts.sort { $0.name.localizedCaseInsensitiveCompare($1.name) == .orderedAscending }
            return try ok(ContactResult(message: "Contato adicionado.", data: contact), status: 201)
        case ("DELETE", "contacts", 2):
            guard let id = Int(parts[1]), contacts.contains(where: { $0.id == id }) else { return try notFound("Contato não encontrado.") }
            contacts.removeAll { $0.id == id }
            return try ok(MessageResponse(message: "Contato excluído."))
        case ("GET", "reports", 1):
            let days = Int(query["days"] ?? "") ?? 30
            return try ok(DataEnvelope(data: SampleData.report(days: Report.periods.contains(days) ? days : 30)))
        default:
            return try notFound("Endpoint não encontrado.")
        }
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
