import Foundation

/// Sessão do Firebase do aparelho (Fase 3, docs/integracoes/firebase-auth.md): o servidor liga o token do aparelho ao
/// Firebase e o token passa a valer só com o ID token (1 hora), renovado pelo próprio servidor com o refresh token
/// (`POST /api/app/auth/firebase/refresh`), sem o SDK do Firebase.
public struct FirebaseSession: Codable, Hashable, Sendable {
    public let idToken: String
    public let refreshToken: String
    public let expiresAt: Date

    public init(idToken: String, refreshToken: String, expiresAt: Date) {
        self.idToken = idToken
        self.refreshToken = refreshToken
        self.expiresAt = expiresAt
    }

    /// Vence em menos de um minuto: renovar antes de usar.
    public func expiring(at now: Date) -> Bool {
        expiresAt.timeIntervalSince(now) < 60
    }
}

/// A sessão como o servidor devolve (`firebase` no login, na ligação e na renovação).
struct FirebaseTokens: Decodable, Sendable {
    let idToken: String
    let refreshToken: String
    let expiresIn: Int

    private enum Keys: String, CodingKey {
        case idToken, refreshToken, expiresIn
    }

    init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: Keys.self)
        idToken = try c.decode(String.self, forKey: .idToken)
        refreshToken = try c.decode(String.self, forKey: .refreshToken)
        expiresIn = try c.decodeIfPresent(Int.self, forKey: .expiresIn) ?? 3600
    }

    func session(at now: Date) -> FirebaseSession {
        FirebaseSession(idToken: idToken, refreshToken: refreshToken, expiresAt: now.addingTimeInterval(TimeInterval(expiresIn)))
    }
}

/// Onde o app guarda a sessão do Firebase (no Keychain, ao lado do token do aparelho); `nil` apaga.
public protocol FirebaseSessionStoring: Sendable {
    func loadFirebase() -> FirebaseSession?
    func saveFirebase(_ session: FirebaseSession?)
}

/// Em memória: testes e prévias.
public final class MemoryFirebaseSessionStore: FirebaseSessionStoring, @unchecked Sendable {
    private let lock = NSLock()
    private var session: FirebaseSession?

    public init(_ session: FirebaseSession? = nil) {
        self.session = session
    }

    public func loadFirebase() -> FirebaseSession? {
        lock.lock()
        defer { lock.unlock() }
        return session
    }

    public func saveFirebase(_ session: FirebaseSession?) {
        lock.lock()
        self.session = session
        lock.unlock()
    }
}

/// Uma renovação por vez: quem chega enquanto outra está em andamento espera a mesma.
actor FirebaseRefreshGate {
    private var running: Task<Bool, Error>?

    func run(_ operation: @escaping @Sendable () async throws -> Bool) async throws -> Bool {
        if let running {
            return try await running.value
        }
        let task = Task { try await operation() }
        running = task
        defer { running = nil }
        return try await task.value
    }
}
