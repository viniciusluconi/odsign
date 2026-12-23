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
    /// A lista que a tela quer chegou, e não tem nada.
    public var isEmpty: Bool { answered && items.isEmpty }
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

    /// A mesma lista pedida de novo (`reloaded`). Se só o começo dela veio, o resto continua como estava, e ela segue de onde
    /// tinha parado; se a tela já quer outra, não vale mais.
    /// No resto, `stale` diz o que já mudou: se ainda fosse desta lista, teria vindo no começo.
    public mutating func replace(with fresh: PagedList, stale: (Item) -> Bool = { _ in false }) {
        guard fresh.wanted == wanted else { return }
        // O resto começa depois do último do começo novo que já estava aqui, sem os que subiram de lá para o começo.
        let place = Dictionary(items.enumerated().map { ($1.id, $0) }) { first, _ in first }
        guard fresh.next != nil, loaded == fresh.loaded, fresh.items.count < items.count, let last = fresh.items.reversed().lazy.compactMap({ place[$0.id] }).first else {
            self = fresh
            return
        }
        let known = Set(fresh.items.map(\.id))
        let before = items.count
        items = fresh.items + items.dropFirst(last + 1).filter { !known.contains($0.id) && !stale($0) }
        asked = nil
        // Saiu gente do começo: o que vem depois subiu para a página anterior, e ela é pedida de novo.
        if items.count < before, let page = next.flatMap(Int.init), page > 1 {
            next = String(page - 1)
        }
    }

    /// Pede a lista de novo com as páginas que ela já tinha, para a pessoa continuar onde estava ao voltar a ela. Muito abaixo,
    /// só as primeiras 5: cada página é um pedido, e o servidor aceita um tanto por minuto.
    public func reloaded(_ key: Key, fetch: (_ cursor: String?) async throws -> Slice<Item>) async throws -> PagedList {
        let shown = loaded == key ? items.count : 0
        var fresh = PagedList()
        fresh.want(key)
        fresh.first(key, try await fetch(nil))
        var pages = 1
        while fresh.items.count < shown, pages < 5, let cursor = fresh.nextToAsk {
            fresh.ask(cursor)
            fresh.more(key, cursor, try await fetch(cursor))
            pages += 1
        }
        return fresh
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

    /// O pedido falhou: os itens da lista anterior não ficam no lugar da que não chegou. Devolve se a tela ainda quer essa
    /// lista: o erro de outra não aparece.
    @discardableResult
    public mutating func fail(_ key: Key) -> Bool {
        guard key == wanted else { return false }
        asked = nil
        if key != loaded {
            items = []
            loaded = nil
            next = nil
        }
        return true
    }
}
