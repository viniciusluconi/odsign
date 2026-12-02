import Foundation

/// Endereços do login do app (o servidor está em App\Services\Auth\AppLogins).
public enum AppLogin {
    /// Esquema da volta ao app (callbackURLScheme do ASWebAuthenticationSession, que entrega a volta só a quem abriu o
    /// login: não precisa estar no Info.plist).
    public static let callbackScheme = "odsign"

    /// Onde o login começa: /app/entrar com o desafio PKCE e o nome do aparelho.
    public static func startURL(base: URL, pkce: PKCE, deviceName: String) -> URL {
        var components = URLComponents(url: base.appendingPathComponent("app/entrar"), resolvingAgainstBaseURL: false) ?? URLComponents()
        components.queryItems = [
            URLQueryItem(name: "challenge", value: pkce.challenge),
            URLQueryItem(name: "method", value: "S256"),
            URLQueryItem(name: "aparelho", value: String(deviceName.prefix(100))),
        ]
        return components.url ?? base
    }

    /// O que voltou do navegador em odsign://entrar.
    public enum Callback: Equatable, Sendable {
        case code(String)
        case refused(reason: String)
        case invalid
    }

    public static func parse(_ url: URL) -> Callback {
        guard url.scheme == callbackScheme, let components = URLComponents(url: url, resolvingAgainstBaseURL: false) else {
            return .invalid
        }
        let items = components.queryItems ?? []
        if let code = items.first(where: { $0.name == "code" })?.value, code.count == 48, code.allSatisfy({ $0.isLetter || $0.isNumber }) {
            return .code(code)
        }
        if let reason = items.first(where: { $0.name == "erro" })?.value {
            return .refused(reason: reason)
        }
        return .invalid
    }

    /// Texto da recusa (o mesmo de MobileApp::refusalMessage no servidor), sem caminho de contratação.
    public static func refusalMessage(_ reason: String) -> String {
        switch reason {
        case "conta": return "O app é para os usuários das contas do ODSign. Entre com o e-mail de um usuário da sua conta."
        case "bloqueado": return "Este usuário está bloqueado. Fale com o administrador da conta."
        case "celular": return "Confirme o seu celular antes de usar o app: entre no ODSign pelo navegador e siga o pedido de confirmação."
        default: return "O acesso a esta conta está suspenso no momento. Fale com o administrador da conta."
        }
    }
}

/// Para onde um link, um push ou um arquivo aberto leva dentro do app.
public enum DeepLink: Equatable, Sendable {
    case envelope(String)
    case notifications
    case home
    /// Conversa do Atendimento (push `platform.whatsapp_support`, só para o Superadmin completo).
    case supportConversation(Int)

    /// Tipo do push de mensagem nova no Atendimento.
    public static let supportPushType = "platform.whatsapp_support"

    /// Universal Link do app.odsign.com.br (os mesmos caminhos do apple-app-site-association).
    public static func from(url: URL) -> DeepLink? {
        let parts = url.path.split(separator: "/").map(String.init)
        if parts.count >= 2, parts[0] == "envelopes", isEnvelopeId(parts[1]) {
            if parts.count >= 3, ["baixar", "documentos"].contains(parts[2]) {
                return nil
            }
            return .envelope(parts[1].lowercased())
        }
        if parts.first == "notificacoes" {
            return .notifications
        }
        return nil
    }

    /// Dados do push (`envelope_id` e `type` do PushNotifications no servidor).
    public static func from(push userInfo: [AnyHashable: Any]) -> DeepLink {
        if userInfo["type"] as? String == supportPushType, let id = intValue(userInfo["conversation_id"]) {
            return .supportConversation(id)
        }
        if let id = userInfo["envelope_id"] as? String, isEnvelopeId(id) {
            return .envelope(id.lowercased())
        }
        return .notifications
    }

    /// Número do payload (o JSON do APNs chega como NSNumber; aceita também o texto).
    static func intValue(_ value: Any?) -> Int? {
        if let number = value as? Int { return number }
        if let number = value as? NSNumber { return number.intValue }
        if let text = value as? String { return Int(text) }
        return nil
    }

    static func isEnvelopeId(_ text: String) -> Bool {
        text.count == 36 && text.allSatisfy { $0.isHexDigit || $0 == "-" }
    }
}
