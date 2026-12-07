import Foundation

/// O que a tela de login mostra (`GET /api/app/auth/options`, docs/modulos/app-login.md).
public struct AuthOptions: Codable, Hashable, Sendable {
    public struct Google: Codable, Hashable, Sendable {
        public let clientId: String

        public init(clientId: String) {
            self.clientId = clientId
        }
    }

    public let signup: Bool
    public let passwordReset: Bool
    public let google: Google?
    public let apple: Bool
    public let termsUrl: String?
    public let privacyUrl: String?
    public let passwordMin: Int

    public init(signup: Bool, passwordReset: Bool = true, google: Google? = nil, apple: Bool = false, termsUrl: String? = nil, privacyUrl: String? = nil, passwordMin: Int = 6) {
        self.signup = signup
        self.passwordReset = passwordReset
        self.google = google
        self.apple = apple
        self.termsUrl = termsUrl
        self.privacyUrl = privacyUrl
        self.passwordMin = passwordMin
    }

    /// Sem resposta do servidor: só e-mail e senha.
    public static let fallback = AuthOptions(signup: false)
}

/// Resposta das formas de entrar: entrou, pede a senha da conta para ligar o Google ou a Apple, leva ao cadastro ou
/// pede o código da verificação em duas etapas (o `403` com `code: two_factor`, que o `APIClient` traz para cá).
public enum AuthResult: Decodable, Hashable, Sendable {
    case signedIn(SessionResponse)
    case confirm(email: String, message: String)
    case signup(SignupIdentity)
    case twoFactor(TwoFactorChallenge)

    private enum Keys: String, CodingKey {
        case status, token, data, email, message, identity, firstName, lastName
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: Keys.self)
        switch try c.decode(String.self, forKey: .status) {
        case "signed_in":
            self = .signedIn(SessionResponse(token: try c.decode(String.self, forKey: .token), data: try c.decode(Me.self, forKey: .data)))
        case "confirm":
            self = .confirm(email: try c.decode(String.self, forKey: .email), message: try c.decode(String.self, forKey: .message))
        case "signup":
            self = .signup(SignupIdentity(
                identity: try c.decode(String.self, forKey: .identity),
                email: try c.decode(String.self, forKey: .email),
                firstName: try c.decodeIfPresent(String.self, forKey: .firstName) ?? "",
                lastName: try c.decodeIfPresent(String.self, forKey: .lastName) ?? ""
            ))
        case let other:
            throw DecodingError.dataCorruptedError(forKey: .status, in: c, debugDescription: "status desconhecido: \(other)")
        }
    }

    public var session: SessionResponse? {
        if case .signedIn(let session) = self { return session }
        return nil
    }
}

/// Desafio da verificação em duas etapas (`403` com `code: two_factor` no login com senha, Google, Apple ou nova senha;
/// docs/modulos/app-login.md › Verificação em duas etapas). O código do app autenticador (ou um de recuperação) volta por
/// `APIClient.verifyTwoFactor`.
public struct TwoFactorChallenge: Decodable, Hashable, Sendable {
    public let message: String
    public let challenge: String
    public let expiresIn: Int

    public init(message: String = "", challenge: String, expiresIn: Int = 600) {
        self.message = message
        self.challenge = challenge
        self.expiresIn = expiresIn
    }

    private enum Keys: String, CodingKey {
        case message, challenge, expiresIn
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: Keys.self)
        message = try c.decodeIfPresent(String.self, forKey: .message) ?? ""
        challenge = try c.decode(String.self, forKey: .challenge)
        expiresIn = try c.decodeIfPresent(Int.self, forKey: .expiresIn) ?? 600
    }
}

/// Quem o Google ou a Apple confirmou, sem conta no ODSign: o cadastro começa com o e-mail travado e sem senha.
public struct SignupIdentity: Hashable, Sendable {
    public let identity: String
    public let email: String
    public let firstName: String
    public let lastName: String

    public init(identity: String, email: String, firstName: String, lastName: String) {
        self.identity = identity
        self.email = email
        self.firstName = firstName
        self.lastName = lastName
    }
}

/// Etapa 1 do cadastro.
public struct SignupStarted: Codable, Hashable, Sendable {
    public let signup: String
    public let email: String
    public let identity: Bool

    public init(signup: String, email: String, identity: Bool) {
        self.signup = signup
        self.email = email
        self.identity = identity
    }
}

/// Código enviado por e-mail (cadastro, com o endereço em `masked`, ou nova senha).
public struct CodeSent: Codable, Hashable, Sendable {
    public let message: String
    public let masked: String?
    public let ttl: Int
    public let resendIn: Int

    public init(message: String, masked: String? = nil, ttl: Int = 10, resendIn: Int = 60) {
        self.message = message
        self.masked = masked
        self.ttl = ttl
        self.resendIn = resendIn
    }
}

/// Resposta da etapa 2 do cadastro: falta o código enviado ao e-mail ou, pelo Google ou pela Apple (e-mail já
/// confirmado), a conta foi criada e a pessoa entrou (`status: signed_in`).
public enum SignupProgress: Decodable, Hashable, Sendable {
    case code(CodeSent)
    case signedIn(SessionResponse)

    private enum Keys: String, CodingKey {
        case status, token, data
    }

    public init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: Keys.self)
        switch try c.decodeIfPresent(String.self, forKey: .status) {
        case nil:
            self = .code(try CodeSent(from: decoder))
        case "signed_in":
            self = .signedIn(SessionResponse(token: try c.decode(String.self, forKey: .token), data: try c.decode(Me.self, forKey: .data)))
        case let other?:
            throw DecodingError.dataCorruptedError(forKey: .status, in: c, debugDescription: "status desconhecido: \(other)")
        }
    }
}

/// Dados da etapa 2 do cadastro.
public struct SignupDetails: Codable, Hashable, Sendable {
    public var firstName: String
    public var lastName: String
    public var company: String?
    public var password: String?

    public init(firstName: String, lastName: String, company: String?, password: String?) {
        self.firstName = firstName
        self.lastName = lastName
        self.company = company
        self.password = password
    }
}
