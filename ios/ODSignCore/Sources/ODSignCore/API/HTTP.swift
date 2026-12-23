import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif

/// Quem faz a requisição HTTP: o URLSession no app; um falso nos testes, nas prévias e nas capturas da loja.
public protocol HTTPTransport: Sendable {
    func send(_ request: URLRequest) async throws -> (Data, HTTPURLResponse)
}

public struct URLSessionTransport: HTTPTransport {
    let session: URLSession

    /// Sem o cache do sistema, que guardaria no aparelho as respostas com os dados da conta.
    public static let withoutCache: URLSession = {
        let configuration = URLSessionConfiguration.default
        configuration.urlCache = nil
        return URLSession(configuration: configuration)
    }()

    public init(session: URLSession = URLSessionTransport.withoutCache) {
        self.session = session
    }

    public func send(_ request: URLRequest) async throws -> (Data, HTTPURLResponse) {
        try await withCheckedThrowingContinuation { continuation in
            let task = session.dataTask(with: request) { data, response, error in
                if let error {
                    continuation.resume(throwing: error)
                } else if let http = response as? HTTPURLResponse {
                    continuation.resume(returning: (data ?? Data(), http))
                } else {
                    continuation.resume(throwing: URLError(.badServerResponse))
                }
            }
            task.resume()
        }
    }
}

/// Erro da API do app, com o texto para a pessoa (as mensagens do servidor já vêm em português).
public enum APIError: Error, Equatable, Sendable {
    /// Token inválido ou revogado: o app volta para o login.
    case unauthorized
    /// Conta ou usuário parado: o aparelho continua conectado e o app mostra o aviso.
    case inactive(String)
    /// O app está abaixo da versão mínima: só atualizando na loja (o servidor manda como conta parada, com `update: true`).
    case updateRequired(String)
    case forbidden(String)
    /// `403` com `code: two_factor`: o login pede o código da verificação em duas etapas (as entradas do `APIClient`
    /// devolvem como `AuthResult.twoFactor`).
    case twoFactor(TwoFactorChallenge)
    case notFound(String)
    case validation(String, [String: [String]])
    case rateLimited(String)
    case server(Int, String)
    /// O pedido não saiu do aparelho.
    case offline
    /// O pedido saiu (ou pode ter saído) e a resposta não chegou: o servidor pode ter feito o que foi pedido.
    case noAnswer
    case decoding(String)

    public var message: String {
        switch self {
        case .unauthorized: return "Sua sessão terminou. Entre de novo."
        case .inactive(let text), .updateRequired(let text), .forbidden(let text), .notFound(let text), .rateLimited(let text): return text
        case .validation(let text, let errors): return errors.filter { $0.key != Self.codeKey }.values.first?.first ?? text
        case .server(_, let text): return text
        case .twoFactor(let challenge): return challenge.message.isEmpty ? "Digite o código da verificação em duas etapas." : challenge.message
        case .offline: return "Sem conexão com a internet. Confira a rede e tente de novo."
        case .noAnswer: return "Não recebemos a resposta do servidor. Confira a rede e tente de novo."
        case .decoding: return "Não foi possível ler a resposta do servidor. Atualize o app ou tente mais tarde."
        }
    }

    /// O texto do erro ao enviar um envelope: sem a resposta, ele pode ter saído, e enviar de novo mandaria outro igual.
    public var sendingMessage: String {
        self == .noAnswer ? "Não recebemos a resposta do servidor, e o envelope pode ter saído. Confira em Envelopes antes de enviar de novo." : message
    }

    /// 413: a recusa vem do servidor web, antes do app, muitas vezes em HTML.
    static let tooLarge = "Os documentos passam do tamanho aceito num envio. Escolha arquivos menores ou envie menos arquivos por vez."

    /// Chave em que o `code` de um 422 (ex.: "exists", "expired") viaja junto dos erros de campo.
    public static let codeKey = "_code"

    /// O `code` do servidor num erro de validação (cadastro: exists, expired, unavailable, identity_expired).
    public var code: String? {
        if case .validation(_, let errors) = self {
            return errors[Self.codeKey]?.first
        }
        return nil
    }

    /// Erros de um campo do formulário (ex.: "recipients.0.phone").
    public func errors(for field: String) -> [String] {
        if case .validation(_, let errors) = self {
            return errors[field] ?? []
        }
        return []
    }
}

extension APIError: LocalizedError {
    public var errorDescription: String? { message }
}

/// Corpo multipart/form-data, como o formulário do site (arquivos e campos com colchetes, ex.: recipients[0][name]).
public struct MultipartForm: Sendable {
    public let boundary: String
    private(set) var body = Data()

    public init(boundary: String = "ODSign-\(UUID().uuidString)") {
        self.boundary = boundary
    }

    public var contentType: String { "multipart/form-data; boundary=\(boundary)" }

    public mutating func add(_ name: String, _ value: String) {
        body.append(string: "--\(boundary)\r\n")
        body.append(string: "Content-Disposition: form-data; name=\"\(Self.escape(name))\"\r\n\r\n")
        body.append(string: PlainText.composed(value))
        body.append(string: "\r\n")
    }

    public mutating func add(_ name: String, file: Data, filename: String, mimeType: String) {
        body.append(string: "--\(boundary)\r\n")
        body.append(string: "Content-Disposition: form-data; name=\"\(Self.escape(name))\"; filename=\"\(Self.escape(PlainText.composed(filename)))\"\r\n")
        body.append(string: "Content-Type: \(mimeType)\r\n\r\n")
        body.append(file)
        body.append(string: "\r\n")
    }

    public func finished() -> Data {
        var data = body
        data.append(string: "--\(boundary)--\r\n")
        return data
    }

    static func escape(_ text: String) -> String {
        text.replacingOccurrences(of: "\"", with: "%22").replacingOccurrences(of: "\r", with: "").replacingOccurrences(of: "\n", with: "")
    }
}

extension Data {
    mutating func append(string: String) {
        append(contentsOf: Array(string.utf8))
    }
}
