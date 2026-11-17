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
        case 403: return body?.code == "inactive" ? .inactive(message) : .forbidden(message)
        case 404: return .notFound(message)
        case 422: return .validation(message, body?.errors ?? [:])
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
