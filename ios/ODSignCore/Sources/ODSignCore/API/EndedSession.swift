import Foundation

/// Uma sessão que já saiu deste aparelho e ainda precisa ser encerrada no servidor (a pessoa saiu sem rede, por exemplo).
public struct EndedSession: Codable, Hashable, Sendable {
    public let token: String
    public let firebase: FirebaseSession?

    public init(token: String, firebase: FirebaseSession? = nil) {
        self.token = token
        self.firebase = firebase
    }
}
