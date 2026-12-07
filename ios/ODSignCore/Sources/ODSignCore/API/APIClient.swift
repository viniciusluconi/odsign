import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif

/// Cliente da API do app (`/api/app/*` no servidor, docs/modulos/app-ios.md). Cada chamada lê o token do aparelho na
/// hora; sem token, as rotas protegidas respondem 401 e o app volta ao login.
public final class APIClient: Sendable {
    public let baseURL: URL
    let transport: HTTPTransport
    let token: @Sendable () -> String?
    let userAgent: String

    public init(baseURL: URL, transport: HTTPTransport = URLSessionTransport(), userAgent: String = "ODSign-iOS", token: @escaping @Sendable () -> String?) {
        self.baseURL = baseURL
        self.transport = transport
        self.userAgent = userAgent
        self.token = token
    }

    // MARK: - Sessão e conta

    /// Troca o código do login (com o verificador PKCE) pelo token do aparelho.
    public func exchange(code: String, verifier: String, device: DeviceUpdate) async throws -> SessionResponse {
        struct Body: Encodable {
            let code: String
            let codeVerifier: String
            let device: DeviceUpdate
        }
        return try await send("POST", "sessions", json: Body(code: code, codeVerifier: verifier, device: device))
    }

    // MARK: - Login, cadastro e nova senha nas telas do app (docs/modulos/app-login.md)

    public func authOptions(platform: String = "ios") async throws -> AuthOptions {
        try await send("GET", "auth/options", query: [URLQueryItem(name: "platform", value: platform)], as: DataEnvelope<AuthOptions>.self).data
    }

    public func login(email: String, password: String, device: DeviceUpdate) async throws -> AuthResult {
        struct Body: Encodable {
            let email: String
            let password: String
            let device: DeviceUpdate
        }
        return try await authenticate { try await send("POST", "auth/login", json: Body(email: email, password: password, device: device)) }
    }

    /// id_token do Google; com `password`, confirma a ligação a uma conta que já existe.
    public func google(idToken: String, password: String? = nil, device: DeviceUpdate) async throws -> AuthResult {
        struct Body: Encodable {
            let idToken: String
            let password: String?
            let device: DeviceUpdate
        }
        return try await authenticate { try await send("POST", "auth/google", json: Body(idToken: idToken, password: password, device: device)) }
    }

    /// identityToken e authorizationCode da Apple (o nome vem só na primeira vez).
    public func apple(identityToken: String, authorizationCode: String?, firstName: String?, lastName: String?, password: String? = nil, device: DeviceUpdate) async throws -> AuthResult {
        struct Body: Encodable {
            let identityToken: String
            let authorizationCode: String?
            let firstName: String?
            let lastName: String?
            let password: String?
            let device: DeviceUpdate
        }
        return try await authenticate { try await send("POST", "auth/apple", json: Body(identityToken: identityToken, authorizationCode: authorizationCode, firstName: firstName, lastName: lastName, password: password, device: device)) }
    }

    /// Código da verificação em duas etapas (app autenticador, SMS ou um código de recuperação) → `signed_in`. Código
    /// errado: `422` com `errors.code`; desafio vencido ou já usado: `403` (volte ao login).
    public func verifyTwoFactor(challenge: String, code: String, device: DeviceUpdate) async throws -> AuthResult {
        struct Body: Encodable {
            let challenge: String
            let code: String
            let device: DeviceUpdate
        }
        return try await send("POST", "auth/two-factor", json: Body(challenge: challenge, code: code, device: device))
    }

    /// Pede (ou reenvia, depois do `resend_in`) o código por SMS da verificação em duas etapas.
    public func sendTwoFactorSMS(challenge: String) async throws -> TwoFactorSMSSent {
        struct Body: Encodable { let challenge: String }
        return try await send("POST", "auth/two-factor/sms", json: Body(challenge: challenge))
    }

    /// As entradas que podem pedir a verificação em duas etapas devolvem o desafio como resultado, não como erro.
    func authenticate(_ request: () async throws -> AuthResult) async throws -> AuthResult {
        do {
            return try await request()
        } catch APIError.twoFactor(let challenge) {
            return .twoFactor(challenge)
        }
    }

    public func requestPasswordCode(email: String) async throws -> CodeSent {
        struct Body: Encodable { let email: String }
        return try await send("POST", "auth/password/code", json: Body(email: email))
    }

    public func resetPassword(email: String, code: String, password: String, device: DeviceUpdate) async throws -> AuthResult {
        struct Body: Encodable {
            let email: String
            let code: String
            let password: String
            let device: DeviceUpdate
        }
        return try await authenticate { try await send("POST", "auth/password/reset", json: Body(email: email, code: code, password: password, device: device)) }
    }

    public func startSignup(email: String, marketing: Bool, identity: String? = nil) async throws -> SignupStarted {
        struct Body: Encodable {
            let email: String
            let marketing: Bool
            let identity: String?
        }
        return try await send("POST", "signup", json: Body(email: email, marketing: marketing, identity: identity))
    }

    /// Etapa 2: os dados. O servidor só cria a conta direto (Google ou Apple, sem código) para quem manda o `device` aqui.
    public func signupDetails(signup: String, details: SignupDetails, device: DeviceUpdate) async throws -> SignupProgress {
        struct Body: Encodable {
            let signup: String
            let firstName: String
            let lastName: String
            let company: String?
            let password: String?
            let device: DeviceUpdate
        }
        return try await send("POST", "signup/details", json: Body(signup: signup, firstName: details.firstName, lastName: details.lastName, company: details.company, password: details.password, device: device))
    }

    public func resendSignupCode(signup: String) async throws -> CodeSent {
        struct Body: Encodable { let signup: String }
        return try await send("POST", "signup/resend", json: Body(signup: signup))
    }

    public func verifySignup(signup: String, code: String, device: DeviceUpdate) async throws -> AuthResult {
        struct Body: Encodable {
            let signup: String
            let code: String
            let device: DeviceUpdate
        }
        return try await send("POST", "signup/verify", json: Body(signup: signup, code: code, device: device))
    }

    public func logout() async throws {
        _ = try await raw("DELETE", "sessions/current")
    }

    public func me() async throws -> Me {
        try await send("GET", "me", as: DataEnvelope<Me>.self).data
    }

    public func home() async throws -> HomeData {
        try await send("GET", "home", as: DataEnvelope<HomeData>.self).data
    }

    @discardableResult
    public func updateDevice(_ update: DeviceUpdate) async throws -> DeviceState {
        try await send("PUT", "device", json: update, as: DataEnvelope<DeviceState>.self).data
    }

    public func recentRecipients() async throws -> [RecentRecipient] {
        try await send("GET", "recipients", as: DataEnvelope<[RecentRecipient]>.self).data
    }

    public func requestAccountDeletion(reason: String?) async throws -> String {
        struct Body: Encodable { let reason: String? }
        return try await send("POST", "account-deletion", json: Body(reason: reason), as: MessageResponse.self).message
    }

    // MARK: - Envelopes

    public func envelopes(filter: EnvelopeFilter, search: String? = nil, page: Int = 1) async throws -> Page<EnvelopeRow> {
        var query = [URLQueryItem(name: "filter", value: filter.rawValue), URLQueryItem(name: "page", value: String(page))]
        if let search, !search.trimmingCharacters(in: .whitespaces).isEmpty {
            query.append(URLQueryItem(name: "q", value: search))
        }
        return try await send("GET", "envelopes", query: query, as: Page<EnvelopeRow>.self)
    }

    public func envelope(id: String) async throws -> EnvelopeDetail {
        try await send("GET", "envelopes/\(id)", as: DataEnvelope<EnvelopeDetail>.self).data
    }

    public func createEnvelope(_ draft: EnvelopeDraft) async throws -> EnvelopeDetail {
        let form = draft.multipartForm()
        return try await send("POST", "envelopes", body: form.finished(), contentType: form.contentType, as: DataEnvelope<EnvelopeDetail>.self).data
    }

    public func sendDraft(id: String) async throws -> EnvelopeDetail {
        try await send("POST", "envelopes/\(id)/send", as: DataEnvelope<EnvelopeDetail>.self).data
    }

    public func resend(id: String) async throws -> EnvelopeDetail {
        try await send("POST", "envelopes/\(id)/resend", as: DataEnvelope<EnvelopeDetail>.self).data
    }

    public func void(id: String, reason: String) async throws -> EnvelopeDetail {
        struct Body: Encodable { let reason: String }
        return try await send("POST", "envelopes/\(id)/void", json: Body(reason: reason), as: DataEnvelope<EnvelopeDetail>.self).data
    }

    /// Endereço da página de assinatura da própria pessoa ("Assinar agora").
    public func signingURL(id: String) async throws -> URL {
        struct Signing: Decodable { let url: String }
        let response = try await send("POST", "envelopes/\(id)/sign", as: DataEnvelope<Signing>.self).data
        guard let url = URL(string: response.url) else { throw APIError.decoding("url") }
        return url
    }

    public func auditEvents(id: String) async throws -> [AuditEvent] {
        try await send("GET", "envelopes/\(id)/audit-events", as: DataEnvelope<[AuditEvent]>.self).data
    }

    /// PDF de um documento do envelope.
    public func document(envelopeId: String, documentId: Int) async throws -> Data {
        try await raw("GET", "envelopes/\(envelopeId)/documents/\(documentId)").0
    }

    /// Arquivo da conclusão, com o nome que o servidor sugere.
    public func file(envelopeId: String, kind: EnvelopeFile) async throws -> (data: Data, filename: String) {
        let (data, response) = try await raw("GET", "envelopes/\(envelopeId)/files/\(kind.rawValue)")
        let disposition = response.value(forHTTPHeaderField: "Content-Disposition") ?? ""
        return (data, Self.filename(from: disposition) ?? "\(kind.rawValue).\(kind == .package ? "zip" : "pdf")")
    }

    // MARK: - Notificações

    public func notifications(filter: NotificationFilter, cursor: String? = nil) async throws -> NotificationPage {
        var query = [URLQueryItem(name: "filter", value: filter.rawValue)]
        if let cursor {
            query.append(URLQueryItem(name: "cursor", value: cursor))
        }
        return try await send("GET", "notifications", query: query, as: NotificationPage.self)
    }

    public func notificationSummary() async throws -> NotificationSummary {
        try await send("GET", "notifications/summary", as: DataEnvelope<NotificationSummary>.self).data
    }

    @discardableResult
    public func markNotificationsSeen() async throws -> NotificationSummary {
        try await send("POST", "notifications/seen", as: DataEnvelope<NotificationSummary>.self).data
    }

    @discardableResult
    public func updateNotifications(_ action: NotificationAction, ids: [Int]? = nil) async throws -> NotificationUpdate {
        struct Body: Encodable {
            let action: String
            let ids: [Int]?
            let all: Bool?
        }
        return try await send("POST", "notifications/update", json: Body(action: action.rawValue, ids: ids, all: ids == nil ? true : nil), as: NotificationUpdate.self)
    }

    // MARK: - Painel Super Administrador (só com `me.user.superadmin`; para os demais, 403)

    public func superadminSummary() async throws -> SuperadminSummary {
        try await send("GET", "superadmin/summary", as: DataEnvelope<SuperadminSummary>.self).data
    }

    public func superadminHealth() async throws -> ServerHealth {
        try await send("GET", "superadmin/health", as: DataEnvelope<ServerHealth>.self).data
    }

    public func superadminAccounts(filter: SuperadminAccountFilter = .all, search: String? = nil, page: Int = 1) async throws -> SuperadminPage<SuperadminAccount> {
        var query = [URLQueryItem(name: "view", value: filter.rawValue), URLQueryItem(name: "page", value: String(page))]
        if let q = Self.searchTerm(search) {
            query.append(URLQueryItem(name: "q", value: q))
        }
        return try await send("GET", "superadmin/accounts", query: query, as: SuperadminPage<SuperadminAccount>.self)
    }

    public func superadminAccount(id: Int) async throws -> SuperadminAccount {
        try await send("GET", "superadmin/accounts/\(id)", as: DataEnvelope<SuperadminAccount>.self).data
    }

    /// Suspender (true) ou reativar (false) a conta; 422 ao tentar suspender a própria.
    public func setSuperadminAccountSuspended(id: Int, suspended: Bool) async throws -> SuperadminUpdate<SuperadminAccount> {
        struct Body: Encodable { let status: String }
        return try await send("POST", "superadmin/accounts/\(id)/status", json: Body(status: suspended ? "suspended" : "active"), as: SuperadminUpdate<SuperadminAccount>.self)
    }

    public func superadminUsers(filter: SuperadminUserFilter = .all, search: String? = nil, accountId: Int? = nil, page: Int = 1) async throws -> SuperadminPage<SuperadminUser> {
        var query = [URLQueryItem(name: "view", value: filter.rawValue), URLQueryItem(name: "page", value: String(page))]
        if let q = Self.searchTerm(search) {
            query.append(URLQueryItem(name: "q", value: q))
        }
        if let accountId {
            query.append(URLQueryItem(name: "account", value: String(accountId)))
        }
        return try await send("GET", "superadmin/users", query: query, as: SuperadminPage<SuperadminUser>.self)
    }

    public func superadminUser(id: Int) async throws -> SuperadminUser {
        try await send("GET", "superadmin/users/\(id)", as: DataEnvelope<SuperadminUser>.self).data
    }

    /// Bloquear (true; encerra as sessões e os acessos pelos apps) ou desbloquear (false).
    public func setSuperadminUserBlocked(id: Int, blocked: Bool) async throws -> SuperadminUpdate<SuperadminUser> {
        struct Body: Encodable { let status: String }
        return try await send("POST", "superadmin/users/\(id)/status", json: Body(status: blocked ? "blocked" : "active"), as: SuperadminUpdate<SuperadminUser>.self)
    }

    /// Link de nova senha por e-mail; devolve a mensagem para a pessoa (422 se repetido em menos de 1 minuto).
    public func sendSuperadminPasswordLink(userId: Int) async throws -> String {
        try await send("POST", "superadmin/users/\(userId)/password-link", as: MessageResponse.self).message
    }

    /// Encerra as sessões do site e os acessos pelos apps.
    public func endSuperadminUserSessions(userId: Int) async throws -> SuperadminUpdate<SuperadminUser> {
        try await send("POST", "superadmin/users/\(userId)/sessions/end", as: SuperadminUpdate<SuperadminUser>.self)
    }

    // MARK: - Atendimento (WhatsApp com a equipe)

    public func supportConversations(queue: SupportQueue = .all, search: String? = nil) async throws -> SupportConversationList {
        var query: [URLQueryItem] = []
        if queue != .all {
            query.append(URLQueryItem(name: "fila", value: queue.rawValue))
        }
        if let q = Self.searchTerm(search) {
            query.append(URLQueryItem(name: "q", value: q))
        }
        return try await send("GET", "superadmin/support/conversations", query: query, as: SupportConversationList.self)
    }

    /// Abre a conversa (e marca como lida).
    public func supportConversation(id: Int) async throws -> SupportThread {
        try await send("GET", "superadmin/support/conversations/\(id)", as: SupportThread.self)
    }

    /// Responde pela equipe (422 com a mensagem, por exemplo fora da janela de 24 h do WhatsApp).
    public func sendSupportMessage(conversationId: Int, text: String) async throws -> SupportThread {
        struct Body: Encodable { let text: String }
        return try await send("POST", "superadmin/support/conversations/\(conversationId)/messages", json: Body(text: text), as: SupportThread.self)
    }

    /// Arquivo da equipe (mensagem de voz, imagem, documento) com legenda opcional; responde como o GET da conversa (422 com
    /// a mensagem, por exemplo fora da janela de 24 h).
    public func sendSupportMedia(conversationId: Int, file: Data, filename: String, mimeType: String, caption: String? = nil) async throws -> SupportThread {
        var form = MultipartForm()
        form.add("file", file: file, filename: filename, mimeType: mimeType)
        if let caption = Self.searchTerm(caption) {
            form.add("caption", caption)
        }
        return try await send("POST", "superadmin/support/conversations/\(conversationId)/media", body: form.finished(), contentType: form.contentType, as: SupportThread.self)
    }

    /// Arquivo de uma mensagem (`key` do item: in-12, out-5), com o nome que o servidor sugere.
    public func supportFile(conversationId: Int, key: String) async throws -> (data: Data, filename: String, mimeType: String?) {
        let (data, response) = try await raw("GET", "superadmin/support/conversations/\(conversationId)/files/\(key)")
        let disposition = response.value(forHTTPHeaderField: "Content-Disposition") ?? ""
        let mime = response.value(forHTTPHeaderField: "Content-Type")?.split(separator: ";").first.map { String($0).trimmingCharacters(in: .whitespaces) }
        return (data, Self.filename(from: disposition) ?? "arquivo", mime)
    }

    /// Assumir: a equipe atende e as respostas automáticas param.
    public func takeSupportConversation(id: Int) async throws -> SupportThread {
        try await send("POST", "superadmin/support/conversations/\(id)/take", as: SupportThread.self)
    }

    /// Devolver às respostas automáticas.
    public func releaseSupportConversation(id: Int) async throws -> SupportThread {
        try await send("POST", "superadmin/support/conversations/\(id)/release", as: SupportThread.self)
    }

    static func searchTerm(_ search: String?) -> String? {
        let text = (search ?? "").trimmingCharacters(in: .whitespacesAndNewlines)
        return text.isEmpty ? nil : text
    }

    // MARK: - HTTP

    func request(_ method: String, _ path: String, query: [URLQueryItem] = [], body: Data? = nil, contentType: String? = nil) -> URLRequest {
        var components = URLComponents(url: baseURL.appendingPathComponent("api/app/\(path)"), resolvingAgainstBaseURL: false) ?? URLComponents()
        if !query.isEmpty {
            components.queryItems = query
        }
        var request = URLRequest(url: components.url ?? baseURL)
        request.httpMethod = method
        request.httpBody = body
        request.timeoutInterval = body != nil && (body?.count ?? 0) > 1_000_000 ? 180 : 30
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        request.setValue("pt-BR", forHTTPHeaderField: "Accept-Language")
        request.setValue(userAgent, forHTTPHeaderField: "User-Agent")
        if let contentType {
            request.setValue(contentType, forHTTPHeaderField: "Content-Type")
        }
        if let token = token() {
            request.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization")
        }
        return request
    }

    func raw(_ method: String, _ path: String, query: [URLQueryItem] = [], body: Data? = nil, contentType: String? = nil) async throws -> (Data, HTTPURLResponse) {
        let data: Data
        let response: HTTPURLResponse
        do {
            (data, response) = try await transport.send(request(method, path, query: query, body: body, contentType: contentType))
        } catch let error as APIError {
            throw error
        } catch let error as URLError {
            switch error.code {
            case .notConnectedToInternet, .networkConnectionLost, .timedOut, .cannotFindHost, .cannotConnectToHost, .dataNotAllowed, .internationalRoamingOff:
                throw APIError.offline
            default:
                throw APIError.server(0, "Não foi possível falar com o servidor. Tente de novo.")
            }
        }
        guard (200..<300).contains(response.statusCode) else {
            throw Self.error(status: response.statusCode, data: data)
        }
        return (data, response)
    }

    func send<T: Decodable>(_ method: String, _ path: String, query: [URLQueryItem] = [], body: Data? = nil, contentType: String? = nil, as type: T.Type) async throws -> T {
        let (data, _) = try await raw(method, path, query: query, body: body, contentType: contentType)
        do {
            return try JSONCoding.decoder().decode(T.self, from: data)
        } catch {
            throw APIError.decoding(String(describing: error))
        }
    }

    func send<T: Decodable, B: Encodable>(_ method: String, _ path: String, json: B, as type: T.Type = T.self) async throws -> T {
        let body = try JSONCoding.encoder().encode(json)
        return try await send(method, path, body: body, contentType: "application/json", as: type)
    }

    /// Erro a partir do status e do corpo JSON do Laravel ({message, code, errors}).
    static func error(status: Int, data: Data) -> APIError {
        struct Body: Decodable {
            let message: String?
            let code: String?
            let errors: [String: [String]]?
        }
        let body = try? JSONDecoder().decode(Body.self, from: data)
        let message = body?.message ?? "Algo deu errado. Tente de novo."
        switch status {
        case 401: return .unauthorized
        case 403:
            if body?.code == "two_factor", let challenge = try? JSONCoding.decoder().decode(TwoFactorChallenge.self, from: data) {
                return .twoFactor(challenge)
            }
            return body?.code == "inactive" ? .inactive(message) : .forbidden(message)
        case 404: return .notFound(message)
        case 422:
            // O `code` do servidor (exists, expired, unavailable...) vai junto dos erros, em APIError.codeKey.
            var errors = body?.errors ?? [:]
            if let code = body?.code {
                errors[APIError.codeKey] = [code]
            }
            return .validation(message, errors)
        case 429: return .rateLimited(message)
        default: return .server(status, status >= 500 ? "O servidor não respondeu como esperado. Tente de novo em instantes." : message)
        }
    }

    /// Nome do arquivo no Content-Disposition: o filename* em UTF-8 (RFC 6266, com os acentos), quando houver, ou o
    /// filename (attachment; filename="contrato.pdf").
    static func filename(from disposition: String) -> String? {
        if let range = disposition.range(of: "filename*=", options: .caseInsensitive) {
            let value = disposition[range.upperBound...].split(separator: ";").first.map { $0.trimmingCharacters(in: .whitespaces) } ?? ""
            let parts = value.split(separator: "'", maxSplits: 2, omittingEmptySubsequences: false)
            if parts.count == 3, parts[0].lowercased() == "utf-8", let name = String(parts[2]).removingPercentEncoding, !name.isEmpty {
                return name
            }
        }
        guard let range = disposition.range(of: "filename=", options: .caseInsensitive) else { return nil }
        let value = disposition[range.upperBound...].split(separator: ";").first.map(String.init) ?? ""
        let name = value.trimmingCharacters(in: CharacterSet(charactersIn: "\" ")).replacingOccurrences(of: "\\", with: "")
        return name.isEmpty ? nil : name
    }
}
