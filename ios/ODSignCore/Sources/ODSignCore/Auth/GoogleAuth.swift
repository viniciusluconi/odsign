import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif

/// Continuar com o Google no iPhone sem o SDK do Google (docs/modulos/app-login.md): OAuth 2.0 com PKCE no
/// ASWebAuthenticationSession, com o Client ID do tipo iOS e a volta pelo esquema invertido dele
/// (`com.googleusercontent.apps.…:/oauth2redirect`). O código é trocado no Google pelo `id_token` (cliente iOS não tem
/// secret), que o app manda ao ODSign em `POST /api/app/auth/google`.
public struct GoogleAuth: Sendable {
    public static let authURL = URL(string: "https://accounts.google.com/o/oauth2/v2/auth")!
    public static let tokenURL = URL(string: "https://oauth2.googleapis.com/token")!

    public let clientId: String

    public init(clientId: String) {
        self.clientId = clientId
    }

    /// Esquema da volta: o Client ID invertido (000-abc.apps.googleusercontent.com → com.googleusercontent.apps.000-abc).
    public var callbackScheme: String {
        let suffix = ".apps.googleusercontent.com"
        let id = clientId.hasSuffix(suffix) ? String(clientId.dropLast(suffix.count)) : clientId
        return "com.googleusercontent.apps.\(id)"
    }

    public var redirectURI: String { "\(callbackScheme):/oauth2redirect" }

    public func authorizationURL(pkce: PKCE, state: String) -> URL {
        var components = URLComponents(url: Self.authURL, resolvingAgainstBaseURL: false) ?? URLComponents()
        components.queryItems = [
            URLQueryItem(name: "client_id", value: clientId),
            URLQueryItem(name: "redirect_uri", value: redirectURI),
            URLQueryItem(name: "response_type", value: "code"),
            URLQueryItem(name: "scope", value: "openid email profile"),
            URLQueryItem(name: "code_challenge", value: pkce.challenge),
            URLQueryItem(name: "code_challenge_method", value: "S256"),
            URLQueryItem(name: "state", value: state),
            URLQueryItem(name: "prompt", value: "select_account"),
        ]
        return components.url ?? Self.authURL
    }

    /// O código da volta, se o `state` confere e a pessoa não recusou.
    public func code(from callback: URL, state: String) -> String? {
        guard callback.scheme == callbackScheme, let items = URLComponents(url: callback, resolvingAgainstBaseURL: false)?.queryItems else {
            return nil
        }
        guard items.first(where: { $0.name == "state" })?.value == state, let code = items.first(where: { $0.name == "code" })?.value, !code.isEmpty else {
            return nil
        }
        return code
    }

    public func tokenRequest(code: String, verifier: String) -> URLRequest {
        var request = URLRequest(url: Self.tokenURL)
        request.httpMethod = "POST"
        request.setValue("application/x-www-form-urlencoded", forHTTPHeaderField: "Content-Type")
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        var form = URLComponents()
        form.queryItems = [
            URLQueryItem(name: "client_id", value: clientId),
            URLQueryItem(name: "code", value: code),
            URLQueryItem(name: "code_verifier", value: verifier),
            URLQueryItem(name: "redirect_uri", value: redirectURI),
            URLQueryItem(name: "grant_type", value: "authorization_code"),
        ]
        let encoded = (form.percentEncodedQuery ?? "").replacingOccurrences(of: "+", with: "%2B")
        request.httpBody = Data(encoded.utf8)
        request.timeoutInterval = 20
        return request
    }

    /// Troca o código pelo id_token no Google.
    public func idToken(code: String, verifier: String, transport: HTTPTransport = URLSessionTransport()) async throws -> String {
        let (data, response): (Data, HTTPURLResponse)
        do {
            (data, response) = try await transport.send(tokenRequest(code: code, verifier: verifier))
        } catch {
            throw APIError.offline
        }
        guard (200..<300).contains(response.statusCode), let token = Self.idToken(from: data) else {
            throw APIError.server(response.statusCode, "O Google não confirmou a entrada. Tente de novo.")
        }
        return token
    }

    static func idToken(from data: Data) -> String? {
        struct Body: Decodable { let id_token: String? }
        return (try? JSONDecoder().decode(Body.self, from: data))?.id_token
    }

    /// Estado aleatório da ida e volta (barra a volta de outro pedido).
    public static func randomState() -> String {
        let chars = Array("abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789")
        return String((0..<32).map { _ in chars[Int.random(in: 0..<chars.count)] })
    }
}
