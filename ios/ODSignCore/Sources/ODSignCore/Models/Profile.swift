import Foundation

/// Meu perfil e o estado da Segurança (`GET /api/app/profile`, docs/modulos/app-menu-e-configuracoes.md).
public struct Profile: Codable, Hashable, Sendable {
    public let name: String
    public let email: String
    /// Celular formatado (+55 11 98765-4321), só leitura no app: a confirmação segue no site.
    public let phone: String?
    public let phoneVerified: Bool
    /// O e-mail novo esperando o código, ou nil.
    public let emailChange: String?
    public let twoFactor: TwoFactorState

    public init(name: String, email: String, phone: String?, phoneVerified: Bool, emailChange: String?, twoFactor: TwoFactorState) {
        self.name = name
        self.email = email
        self.phone = phone
        self.phoneVerified = phoneVerified
        self.emailChange = emailChange
        self.twoFactor = twoFactor
    }

    public func with(name: String? = nil, email: String? = nil, emailChange: String?? = nil, twoFactor: TwoFactorState? = nil) -> Profile {
        Profile(name: name ?? self.name, email: email ?? self.email, phone: phone, phoneVerified: phoneVerified, emailChange: emailChange ?? self.emailChange, twoFactor: twoFactor ?? self.twoFactor)
    }
}

/// Verificação em duas etapas: ativa, a forma (`totp` ou `whatsapp`), o celular mascarado, se o WhatsApp está disponível,
/// se é obrigatória (Superadmin) e quantos códigos de recuperação restam.
public struct TwoFactorState: Codable, Hashable, Sendable {
    public let enabled: Bool
    public let method: String?
    public let phone: String?
    public let whatsappAvailable: Bool
    public let required: Bool
    public let codesLeft: Int

    public init(enabled: Bool, method: String?, phone: String?, whatsappAvailable: Bool, required: Bool, codesLeft: Int) {
        self.enabled = enabled
        self.method = method
        self.phone = phone
        self.whatsappAvailable = whatsappAvailable
        self.required = required
        self.codesLeft = codesLeft
    }

    public var usesWhatsApp: Bool { enabled && method == TwoFactorSetup.whatsapp }

    /// O nome da forma em uso.
    public var methodLabel: String {
        method == TwoFactorSetup.whatsapp ? "Código pelo WhatsApp" : "App autenticador"
    }
}

/// Ativação em andamento: a chave e o endereço `otpauth` do app autenticador, ou o celular e a espera para reenviar o
/// código pelo WhatsApp.
public struct TwoFactorSetup: Codable, Hashable, Sendable {
    public static let totp = "totp"
    public static let whatsapp = "whatsapp"

    public let method: String
    /// A chave em grupos de 4 (`65TM UFRP …`), para digitar ou copiar.
    public let secret: String?
    public let uri: String?
    public let phone: String?
    public let resendIn: Int?

    public init(method: String, secret: String? = nil, uri: String? = nil, phone: String? = nil, resendIn: Int? = nil) {
        self.method = method
        self.secret = secret
        self.uri = uri
        self.phone = phone
        self.resendIn = resendIn
    }

    public var isWhatsApp: Bool { method == Self.whatsapp }

    /// A chave sem os espaços (para copiar).
    public var plainSecret: String? { secret?.replacingOccurrences(of: " ", with: "") }
}

/// Resposta das rotas de Meu perfil e Segurança: o aviso (`message`), o perfil e, quando houver, a ativação em andamento
/// e os códigos de recuperação (mostrados uma vez só).
public struct ProfileResult: Codable, Hashable, Sendable {
    public let message: String?
    public let profile: Profile
    public let setup: TwoFactorSetup?
    public let recoveryCodes: [String]

    public init(message: String? = nil, profile: Profile, setup: TwoFactorSetup? = nil, recoveryCodes: [String] = []) {
        self.message = message
        self.profile = profile
        self.setup = setup
        self.recoveryCodes = recoveryCodes
    }

    enum CodingKeys: String, CodingKey {
        case message
        case data
    }

    enum ExtraKeys: String, CodingKey {
        case setup
        case recoveryCodes
    }

    public init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        message = try container.decodeIfPresent(String.self, forKey: .message)
        profile = try container.decode(Profile.self, forKey: .data)
        let extra = try container.nestedContainer(keyedBy: ExtraKeys.self, forKey: .data)
        setup = try extra.decodeIfPresent(TwoFactorSetup.self, forKey: .setup)
        recoveryCodes = try extra.decodeIfPresent([String].self, forKey: .recoveryCodes) ?? []
    }

    /// O formato do servidor: o perfil e os extras no mesmo `data` (para o servidor falso).
    public func encode(to encoder: Encoder) throws {
        var container = encoder.container(keyedBy: CodingKeys.self)
        try container.encodeIfPresent(message, forKey: .message)
        // O perfil e os extras no mesmo objeto, como o `super.encode(to:)` das subclasses.
        let data = container.superEncoder(forKey: .data)
        try profile.encode(to: data)
        var extra = data.container(keyedBy: ExtraKeys.self)
        try extra.encodeIfPresent(setup, forKey: .setup)
        if !recoveryCodes.isEmpty {
            try extra.encode(recoveryCodes, forKey: .recoveryCodes)
        }
    }
}
