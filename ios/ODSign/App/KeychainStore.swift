import Foundation
import ODSignCore
import Security

/// Token do aparelho guardado no Keychain (só neste aparelho, disponível depois do primeiro desbloqueio).
struct KeychainStore {
    var service = "br.com.odsign.app"
    var account = "device-token"

    func read() -> String? {
        let query: [String: Any] = [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service,
            kSecAttrAccount as String: account,
            kSecReturnData as String: true,
            kSecMatchLimit as String: kSecMatchLimitOne,
        ]
        var item: CFTypeRef?
        guard SecItemCopyMatching(query as CFDictionary, &item) == errSecSuccess, let data = item as? Data else {
            return nil
        }
        return String(data: data, encoding: .utf8)
    }

    func save(_ token: String) {
        delete()
        let query: [String: Any] = [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service,
            kSecAttrAccount as String: account,
            kSecValueData as String: Data(token.utf8),
            kSecAttrAccessible as String: kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly,
        ]
        SecItemAdd(query as CFDictionary, nil)
    }

    func delete() {
        let query: [String: Any] = [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service,
            kSecAttrAccount as String: account,
        ]
        SecItemDelete(query as CFDictionary)
    }
}

/// As sessões que já saíram deste aparelho e faltam encerrar no servidor, com as mesmas regras.
struct EndedSessionsStore {
    private let keychain = KeychainStore(account: "ended-sessions")

    func load() -> [EndedSession] {
        keychain.read().flatMap { try? JSONDecoder().decode([EndedSession].self, from: Data($0.utf8)) } ?? []
    }

    func save(_ sessions: [EndedSession]) {
        if !sessions.isEmpty, let data = try? JSONEncoder().encode(sessions), let text = String(data: data, encoding: .utf8) {
            keychain.save(text)
        } else {
            keychain.delete()
        }
    }
}

/// Sessão do Firebase do aparelho (Fase 3, docs/integracoes/firebase-auth.md) no Keychain, ao lado do token do aparelho,
/// com as mesmas regras (só neste aparelho). O cliente da API lê a cada chamada: guarda em memória depois de ler.
final class FirebaseKeychainStore: FirebaseSessionStoring, @unchecked Sendable {
    private let keychain = KeychainStore(account: "firebase-session")
    private let lock = NSLock()
    private var loaded = false
    private var cached: FirebaseSession?

    func loadFirebase() -> FirebaseSession? {
        lock.lock()
        defer { lock.unlock() }
        if !loaded {
            cached = keychain.read().flatMap { try? JSONDecoder().decode(FirebaseSession.self, from: Data($0.utf8)) }
            loaded = true
        }
        return cached
    }

    func saveFirebase(_ session: FirebaseSession?) {
        lock.lock()
        defer { lock.unlock() }
        cached = session
        loaded = true
        if let session, let data = try? JSONEncoder().encode(session), let text = String(data: data, encoding: .utf8) {
            keychain.save(text)
        } else {
            keychain.delete()
        }
    }
}
