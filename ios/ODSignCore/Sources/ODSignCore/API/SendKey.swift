import Foundation

/// A chave de um envio (`Idempotency-Key`): a mesma enquanto a pessoa tenta enviar o mesmo envelope, para o servidor
/// reconhecer a nova tentativa em vez de mandar outro igual. Mudou qualquer coisa no envelope, é outro envio.
public struct SendKey<Content: Equatable> {
    private var last: (content: Content, key: String)?

    public init() {}

    public mutating func key(for content: Content) -> String {
        if let last, last.content == content {
            return last.key
        }
        let key = UUID().uuidString.lowercased()
        last = (content, key)
        return key
    }
}
