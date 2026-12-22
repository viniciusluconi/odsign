import Foundation

/// Um pedaço de uma lista e de onde ela continua; `next` nulo no fim.
public struct Slice<Item: Sendable>: Sendable {
    public let items: [Item]
    public let next: String?

    public init(items: [Item], next: String?) {
        self.items = items
        self.next = next
    }
}

/// Uma lista que chega em páginas: a que a tela quer (`wanted`: a situação, a pasta, a busca) e a que os itens são
/// (`loaded`). A resposta de outra lista é descartada, e cada página é pedida uma vez só.
public struct PagedList<Item: Identifiable & Sendable, Key: Equatable & Sendable>: Sendable {
    public var items: [Item] = []
    public private(set) var wanted: Key?
    public private(set) var loaded: Key?
    private var next: String?
    private var asked: String?

    public init() {}

    /// Os itens são da lista que a tela quer: só então, sem nenhum, ela está mesmo vazia.
    public var answered: Bool { wanted != nil && loaded == wanted }
    public var loadingMore: Bool { asked != nil }

    /// A página a pedir agora; nula no fim da lista, com uma já pedida ou com outra lista a caminho.
    public var nextToAsk: String? { answered && asked == nil ? next : nil }

    public mutating func want(_ key: Key) {
        guard key != wanted else { return }
        wanted = key
        asked = nil
    }

    public mutating func first(_ key: Key, _ slice: Slice<Item>) {
        guard key == wanted else { return }
        items = slice.items
        loaded = key
        next = slice.next
        asked = nil
    }

    public mutating func ask(_ cursor: String) {
        asked = cursor
    }

    public mutating func more(_ key: Key, _ cursor: String, _ slice: Slice<Item>) {
        guard key == wanted, key == loaded, cursor == next else { return }
        var known = Set(items.map(\.id))
        items.append(contentsOf: slice.items.filter { known.insert($0.id).inserted })
        next = slice.next
        asked = nil
    }

    /// O pedido falhou: os itens da lista anterior não ficam no lugar da que não chegou.
    public mutating func fail(_ key: Key) {
        guard key == wanted else { return }
        asked = nil
        if key != loaded {
            items = []
            loaded = nil
            next = nil
        }
    }
}
