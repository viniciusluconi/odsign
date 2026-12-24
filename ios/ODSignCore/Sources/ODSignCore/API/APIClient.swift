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
    /// Sessão do Firebase (Fase 3); sem ela, o app usa só o token do aparelho, como as versões anteriores.
    let firebase: FirebaseSessionStoring?
    let clock: @Sendable () -> Date
    let refreshGate = FirebaseRefreshGate()

    /// O app sabe usar a sessão do Firebase (o servidor só liga o token de quem manda).
    public static let firebaseCapableHeader = "X-ODSign-Session"
    /// ID token do Firebase do aparelho.
    public static let firebaseTokenHeader = "X-Firebase-Token"
    /// A chave do envio (`SendKey`): a mesma nas novas tentativas do mesmo envelope.
    public static let sendKeyHeader = "Idempotency-Key"
    /// Quanto esperar o envio de um envelope: os arquivos sobem e o servidor converte o Word antes de responder.
    static let sendingTimeout: TimeInterval = 180

    public init(baseURL: URL, transport: HTTPTransport = URLSessionTransport(), userAgent: String = "ODSign-iOS", firebase: FirebaseSessionStoring? = nil, clock: @escaping @Sendable () -> Date = { Date() }, token: @escaping @Sendable () -> String?) {
        self.baseURL = baseURL
        self.transport = transport
        self.userAgent = userAgent
        self.firebase = firebase
        self.clock = clock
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

    /// Código para entrar com o número de telefone, pelo WhatsApp (o padrão) ou por SMS. A resposta é a mesma com e sem conta.
    public func requestPhoneCode(phone: String, channel: PhoneChannel? = nil) async throws -> PhoneCodeSent {
        struct Body: Encodable {
            let phone: String
            let channel: PhoneChannel?
        }
        return try await send("POST", "auth/phone/code", json: Body(phone: phone, channel: channel))
    }

    /// Entra com o código recebido no telefone. Código errado ou vencido: `422` com `errors.code`.
    public func verifyPhoneCode(phone: String, code: String, device: DeviceUpdate) async throws -> AuthResult {
        struct Body: Encodable {
            let phone: String
            let code: String
            let device: DeviceUpdate
        }
        return try await authenticate { try await send("POST", "auth/phone/verify", json: Body(phone: phone, code: code, device: device)) }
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

    /// Código da verificação em duas etapas (app autenticador, WhatsApp ou um código de recuperação) → `signed_in`.
    /// Código errado: `422` com `errors.code`; desafio vencido ou já usado: `403` (volte ao login).
    public func verifyTwoFactor(challenge: String, code: String, device: DeviceUpdate) async throws -> AuthResult {
        struct Body: Encodable {
            let challenge: String
            let code: String
            let device: DeviceUpdate
        }
        return try await send("POST", "auth/two-factor", json: Body(challenge: challenge, code: code, device: device))
    }

    /// Reenvia (depois do `resend_in`) o código da verificação em duas etapas pelo WhatsApp; o primeiro sai com o desafio.
    public func resendTwoFactorWhatsApp(challenge: String) async throws -> TwoFactorCodeSent {
        struct Body: Encodable { let challenge: String }
        return try await send("POST", "auth/two-factor/whatsapp", json: Body(challenge: challenge))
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

    public func startSignup(email: String, identity: String? = nil) async throws -> SignupStarted {
        struct Body: Encodable {
            let email: String
            let identity: String?
        }
        return try await send("POST", "signup", json: Body(email: email, identity: identity))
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
        defer { firebase?.saveFirebase(nil) }
        _ = try await raw("DELETE", "sessions/current")
    }

    /// A sessão deste aparelho agora, para encerrar no servidor depois de sair (`end`).
    public var currentSession: EndedSession? {
        token().map { EndedSession(token: $0, firebase: firebase?.loadFirebase()) }
    }

    /// Encerra no servidor uma sessão que já saiu deste aparelho; falso quando vale tentar de novo depois.
    public func end(_ session: EndedSession) async -> Bool {
        let store = firebase.map { _ in MemoryFirebaseSessionStore(session.firebase) }
        let client = APIClient(baseURL: baseURL, transport: transport, userAgent: userAgent, firebase: store, clock: clock) { session.token }
        do {
            try await client.logout()
            return true
        } catch let error as APIError {
            // Só a resposta de que ela não existe mais encerra o assunto. Sem rede, com o servidor fora ou com a conta parada, a
            // sessão continua aberta lá.
            switch error {
            case .unauthorized, .notFound: return true
            default: return false
            }
        } catch {
            return false
        }
    }

    /// Conta e permissões. Com a sessão do Firebase disponível para a pessoa (`firebase_session: available`), liga a
    /// sessão do aparelho já conectado, sem pedir a senha; com `off`, esquece a sessão guardada.
    public func me() async throws -> Me {
        let me = try await send("GET", "me", as: DataEnvelope<Me>.self).data
        if let firebase {
            switch me.firebaseSession {
            case "available" where firebase.loadFirebase() == nil:
                _ = try? await raw("POST", "auth/firebase/session")
            case "off" where firebase.loadFirebase() != nil:
                firebase.saveFirebase(nil)
            default:
                break
            }
        }
        return me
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
        try await envelopes(scope: .situation(filter), search: search, page: page)
    }

    /// A lista de uma situação ou de uma pasta (`filter=f{id}`).
    public func envelopes(scope: EnvelopeScope, search: String? = nil, page: Int = 1) async throws -> Page<EnvelopeRow> {
        var query = [URLQueryItem(name: "filter", value: scope.key), URLQueryItem(name: "page", value: String(page))]
        if let search, !search.trimmingCharacters(in: .whitespaces).isEmpty {
            query.append(URLQueryItem(name: "q", value: search))
        }
        return try await send("GET", "envelopes", query: query, as: Page<EnvelopeRow>.self)
    }

    public func envelope(id: String) async throws -> EnvelopeDetail {
        try await send("GET", "envelopes/\(id)", as: DataEnvelope<EnvelopeDetail>.self).data
    }

    /// Cria e envia o envelope; com a `key` da tentativa anterior, o servidor pode reconhecer o mesmo envio.
    public func createEnvelope(_ draft: EnvelopeDraft, key: String? = nil) async throws -> EnvelopeDetail {
        let form = draft.multipartForm()
        return try await send("POST", "envelopes", body: form.finished(), contentType: form.contentType, headers: Self.sendKey(key), timeout: Self.sendingTimeout, as: DataEnvelope<EnvelopeDetail>.self).data
    }

    /// Preencher com IA: manda os documentos do envelope em montagem só para a leitura.
    public func startAiReading(_ draft: EnvelopeDraft) async throws -> AiReading {
        let form = draft.readingForm()
        return try await send("POST", "ai-readings", body: form.finished(), contentType: form.contentType, timeout: Self.sendingTimeout, as: DataEnvelope<AiReading>.self).data
    }

    public func aiReading(id: Int, timeout: TimeInterval = 30) async throws -> AiReading {
        try await send("GET", "ai-readings/\(id)", timeout: timeout, as: DataEnvelope<AiReading>.self).data
    }

    /// As sugestões já estão na tela, ou a pessoa preferiu preencher: nada da leitura fica no servidor.
    public func deleteAiReading(id: Int) async throws {
        _ = try await raw("DELETE", "ai-readings/\(id)")
    }

    public func sendDraft(id: String) async throws -> EnvelopeDetail {
        try await send("POST", "envelopes/\(id)/send", timeout: Self.sendingTimeout, as: DataEnvelope<EnvelopeDetail>.self).data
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

    // MARK: - Meu perfil e Segurança (docs/modulos/app-menu-e-configuracoes.md)

    public func profile() async throws -> Profile {
        try await send("GET", "profile", as: DataEnvelope<Profile>.self).data
    }

    public func updateProfile(name: String) async throws -> ProfileResult {
        struct Body: Encodable { let name: String }
        return try await send("PUT", "profile", json: Body(name: name))
    }

    /// Pede a troca do e-mail de login: o código vai ao e-mail novo.
    public func requestEmailChange(email: String, currentPassword: String) async throws -> ProfileResult {
        struct Body: Encodable {
            let email: String
            let currentPassword: String
        }
        return try await send("POST", "profile/email", json: Body(email: email, currentPassword: currentPassword))
    }

    public func confirmEmailChange(code: String) async throws -> ProfileResult {
        struct Body: Encodable { let code: String }
        return try await send("POST", "profile/email/confirm", json: Body(code: code))
    }

    public func cancelEmailChange() async throws -> ProfileResult {
        try await send("DELETE", "profile/email", as: ProfileResult.self)
    }

    public func changePassword(current: String, password: String, confirmation: String) async throws -> String {
        struct Body: Encodable {
            let currentPassword: String
            let password: String
            let passwordConfirmation: String
        }
        return try await send("PUT", "profile/password", json: Body(currentPassword: current, password: password, passwordConfirmation: confirmation), as: MessageResponse.self).message
    }

    /// "Não sabe a senha atual?": o link para criar uma senha nova vai ao e-mail.
    public func sendPasswordLink() async throws -> String {
        try await send("POST", "profile/password/link", as: MessageResponse.self).message
    }

    /// Ativa (ou troca para) o app autenticador ou o WhatsApp; quem já usa a verificação manda o código atual.
    public func startTwoFactor(method: String, code: String? = nil) async throws -> ProfileResult {
        struct Body: Encodable { let code: String? }
        return try await send("POST", "two-factor/\(method == TwoFactorSetup.whatsapp ? "whatsapp" : "totp")", json: Body(code: code))
    }

    /// Código pelo WhatsApp para confirmar a troca, a desativação ou os códigos novos (quem usa o WhatsApp).
    public func sendTwoFactorCode() async throws -> String {
        try await send("POST", "two-factor/code", as: MessageResponse.self).message
    }

    /// O primeiro código da forma escolhida: ativa e, na primeira ativação, devolve os códigos de recuperação.
    public func confirmTwoFactor(code: String) async throws -> ProfileResult {
        struct Body: Encodable { let code: String }
        return try await send("POST", "two-factor/confirm", json: Body(code: code))
    }

    public func cancelTwoFactorSetup() async throws -> ProfileResult {
        try await send("DELETE", "two-factor/setup", as: ProfileResult.self)
    }

    public func regenerateRecoveryCodes(code: String) async throws -> ProfileResult {
        struct Body: Encodable { let code: String }
        return try await send("POST", "two-factor/recovery-codes", json: Body(code: code))
    }

    public func disableTwoFactor(code: String) async throws -> ProfileResult {
        struct Body: Encodable { let code: String }
        return try await send("DELETE", "two-factor", json: Body(code: code))
    }

    // MARK: - Pastas, modelos, contatos e relatórios

    public func folders() async throws -> [Folder] {
        try await send("GET", "folders", as: DataEnvelope<[Folder]>.self).data
    }

    public func templates(search: String? = nil, page: Int = 1) async throws -> Page<TemplateRow> {
        try await send("GET", "templates", query: Self.listQuery(search: search, page: page), as: Page<TemplateRow>.self)
    }

    public func template(id: String) async throws -> TemplateDetail {
        try await send("GET", "templates/\(id)", as: DataEnvelope<TemplateDetail>.self).data
    }

    /// Usar modelo: cada papel preenchido, na ordem do modelo; o envelope sai enviado.
    public func useTemplate(id: String, _ use: TemplateUse, key: String? = nil) async throws -> EnvelopeDetail {
        try await send("POST", "templates/\(id)/use", json: use, headers: Self.sendKey(key), timeout: Self.sendingTimeout, as: DataEnvelope<EnvelopeDetail>.self).data
    }

    public func contacts(search: String? = nil, page: Int = 1) async throws -> Page<Contact> {
        try await send("GET", "contacts", query: Self.listQuery(search: search, page: page), as: Page<Contact>.self)
    }

    /// As sugestões do nome em Preparar: antes, os contatos que começam com o texto.
    public func suggestedContacts(for text: String) async throws -> [Contact] {
        let query = Self.listQuery(search: text, page: 1) + [URLQueryItem(name: "suggest", value: "1")]
        return ContactSuggestions.best(try await send("GET", "contacts", query: query, as: Page<Contact>.self).data, for: text)
    }

    public func createContact(_ input: ContactInput) async throws -> ContactResult {
        try await send("POST", "contacts", json: input.body)
    }

    public func updateContact(id: Int, _ input: ContactInput) async throws -> ContactResult {
        try await send("PUT", "contacts/\(id)", json: input.body)
    }

    /// Exclui de vez (o app confirma antes).
    public func deleteContact(id: Int) async throws -> String {
        try await send("DELETE", "contacts/\(id)", as: MessageResponse.self).message
    }

    public func reports(days: Int) async throws -> Report {
        try await send("GET", "reports", query: [URLQueryItem(name: "days", value: String(days))], as: DataEnvelope<Report>.self).data
    }

    static func listQuery(search: String?, page: Int) -> [URLQueryItem] {
        var query = [URLQueryItem(name: "page", value: String(page))]
        if let search, !search.trimmingCharacters(in: .whitespaces).isEmpty {
            query.append(URLQueryItem(name: "q", value: search.trimmingCharacters(in: .whitespaces)))
        }
        return query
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

    // MARK: - HTTP

    static func sendKey(_ key: String?) -> [String: String] {
        key.map { [sendKeyHeader: $0] } ?? [:]
    }

    func request(_ method: String, _ path: String, query: [URLQueryItem] = [], body: Data? = nil, contentType: String? = nil, headers: [String: String] = [:], timeout: TimeInterval = 30) -> URLRequest {
        var components = URLComponents(url: baseURL.appendingPathComponent("api/app/\(path)"), resolvingAgainstBaseURL: false) ?? URLComponents()
        if !query.isEmpty {
            components.queryItems = query
        }
        var request = URLRequest(url: components.url ?? baseURL)
        request.httpMethod = method
        request.httpBody = body
        request.timeoutInterval = timeout
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        request.setValue("pt-BR", forHTTPHeaderField: "Accept-Language")
        request.setValue(userAgent, forHTTPHeaderField: "User-Agent")
        if let contentType {
            request.setValue(contentType, forHTTPHeaderField: "Content-Type")
        }
        for (name, value) in headers {
            request.setValue(value, forHTTPHeaderField: name)
        }
        if let token = token() {
            request.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization")
        }
        if let firebase {
            request.setValue("firebase", forHTTPHeaderField: Self.firebaseCapableHeader)
            if let session = firebase.loadFirebase() {
                request.setValue(session.idToken, forHTTPHeaderField: Self.firebaseTokenHeader)
            }
        }
        return request
    }

    func raw(_ method: String, _ path: String, query: [URLQueryItem] = [], body: Data? = nil, contentType: String? = nil, headers: [String: String] = [:], timeout: TimeInterval = 30) async throws -> (Data, HTTPURLResponse) {
        // Sessão do Firebase vencendo: renova antes (as entradas, sem token do aparelho, não têm sessão).
        if let firebase, token() != nil, let session = firebase.loadFirebase(), session.expiring(at: clock()) {
            _ = try await refreshFirebase(seen: session)
        }
        // Montado a cada tentativa: a repetição já leva a sessão renovada.
        let make = { self.request(method, path, query: query, body: body, contentType: contentType, headers: headers, timeout: timeout) }
        var (data, response) = try await transmit(make())
        // O servidor pediu a sessão renovada (`code: firebase_session`): renova uma vez e repete o pedido.
        if let firebase, response.statusCode == 401, Self.code(of: data) == "firebase_session" {
            if let before = firebase.loadFirebase(), try await refreshFirebase(seen: before) {
                (data, response) = try await transmit(make())
            } else {
                firebase.saveFirebase(nil)
            }
        }
        guard (200..<300).contains(response.statusCode) else {
            throw Self.error(status: response.statusCode, data: data)
        }
        if let firebase, let tokens = Self.firebaseTokens(in: data) {
            firebase.saveFirebase(tokens.session(at: clock()))
        }
        return (data, response)
    }

    func transmit(_ request: URLRequest) async throws -> (Data, HTTPURLResponse) {
        do {
            return try await transport.send(request)
        } catch let error as APIError {
            throw error
        } catch let error as URLError {
            switch error.code {
            case .timedOut, .networkConnectionLost:
                throw APIError.noAnswer
            case .notConnectedToInternet, .cannotFindHost, .cannotConnectToHost, .dataNotAllowed, .internationalRoamingOff:
                throw APIError.offline
            default:
                throw APIError.server(0, "Não foi possível falar com o servidor. Tente de novo.")
            }
        }
    }

    /// Renova o ID token pelo servidor. `refreshed`: guarda a sessão nova; `legacy` (a sessão do Firebase foi desligada
    /// para a pessoa): esquece a sessão e segue com o token do aparelho. Recusada: esquece e devolve false (o próximo 401
    /// leva ao login). Qualquer outra falha sobe, e a sessão fica guardada.
    func refreshFirebase(seen: FirebaseSession) async throws -> Bool {
        try await refreshGate.run { [self] in
            guard let firebase, let current = firebase.loadFirebase() else { return false }
            // Outra chamada já renovou enquanto esta esperava.
            if current != seen, !current.expiring(at: clock()) { return true }
            struct Body: Encodable { let refreshToken: String }
            var refresh = self.request("POST", "auth/firebase/refresh", body: try JSONCoding.encoder().encode(Body(refreshToken: current.refreshToken)), contentType: "application/json")
            refresh.setValue(nil, forHTTPHeaderField: Self.firebaseTokenHeader)
            let (data, response) = try await transmit(refresh)
            // Só a recusa (401) termina a sessão. O limite de pedidos, o servidor fora ou uma resposta que não se entende
            // passam, e a sessão continua guardada para a próxima tentativa.
            if response.statusCode == 401 {
                firebase.saveFirebase(nil)
                return false
            }
            guard (200..<300).contains(response.statusCode) else {
                throw Self.error(status: response.statusCode, data: data)
            }
            struct Status: Decodable { let status: String? }
            let status = (try? JSONDecoder().decode(Status.self, from: data))?.status
            if status == "refreshed", let tokens = Self.firebaseTokens(in: data) {
                firebase.saveFirebase(tokens.session(at: clock()))
            } else if status == "legacy" {
                firebase.saveFirebase(nil)
            } else {
                throw APIError.decoding("auth/firebase/refresh")
            }
            return true
        }
    }

    /// O objeto `firebase` de uma resposta (login, ligação, renovação), quando houver.
    static func firebaseTokens(in data: Data) -> FirebaseTokens? {
        guard data.count < 64_000, let text = String(data: data, encoding: .utf8), text.contains("\"firebase\"") else { return nil }
        struct Holder: Decodable { let firebase: FirebaseTokens? }
        return (try? JSONCoding.decoder().decode(Holder.self, from: data))?.firebase
    }

    static func code(of data: Data) -> String? {
        struct Body: Decodable { let code: String? }
        return (try? JSONDecoder().decode(Body.self, from: data))?.code
    }

    func send<T: Decodable>(_ method: String, _ path: String, query: [URLQueryItem] = [], body: Data? = nil, contentType: String? = nil, headers: [String: String] = [:], timeout: TimeInterval = 30, as type: T.Type) async throws -> T {
        let (data, _) = try await raw(method, path, query: query, body: body, contentType: contentType, headers: headers, timeout: timeout)
        do {
            return try JSONCoding.decoder().decode(T.self, from: data)
        } catch {
            throw APIError.decoding(String(describing: error))
        }
    }

    func send<T: Decodable, B: Encodable>(_ method: String, _ path: String, json: B, headers: [String: String] = [:], timeout: TimeInterval = 30, as type: T.Type = T.self) async throws -> T {
        let body = try JSONCoding.encoder().encode(json)
        return try await send(method, path, body: body, contentType: "application/json", headers: headers, timeout: timeout, as: type)
    }

    /// Erro a partir do status e do corpo JSON do Laravel ({message, code, errors}).
    static func error(status: Int, data: Data) -> APIError {
        struct Body: Decodable {
            let message: String?
            let code: String?
            let update: Bool?
            let errors: [String: [String]]?
        }
        let body = try? JSONDecoder().decode(Body.self, from: data)
        let message = PlainText.withoutPlan(body?.message ?? "Algo deu errado. Tente de novo.")
        switch status {
        case 401: return .unauthorized
        case 403:
            if body?.code == "two_factor", let challenge = try? JSONCoding.decoder().decode(TwoFactorChallenge.self, from: data) {
                return .twoFactor(challenge)
            }
            guard body?.code == "inactive" else { return .forbidden(message) }
            return body?.update == true ? .updateRequired(message) : .inactive(message)
        case 404: return .notFound(message)
        case 413: return .server(status, APIError.tooLarge)
        case 422:
            // O `code` do servidor (exists, expired, unavailable...) vai junto dos erros, em APIError.codeKey.
            var errors = (body?.errors ?? [:]).mapValues { $0.map(PlainText.withoutPlan) }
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
