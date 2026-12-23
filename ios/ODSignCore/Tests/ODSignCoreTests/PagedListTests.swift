import XCTest
@testable import ODSignCore

/// As listas com páginas (envelopes, contatos, modelos, notificações e a busca).
final class PagedListTests: XCTestCase {
    private struct Row: Identifiable, Equatable, Sendable { let id: Int }

    private func slice(_ range: ClosedRange<Int>, _ next: String?) -> Slice<Row> {
        Slice(items: range.map(Row.init(id:)), next: next)
    }

    private func all() -> PagedList<Row, String> {
        var list = PagedList<Row, String>()
        list.want("todos")
        list.first("todos", slice(1...20, "2"))
        return list
    }

    func testPagesFollowOneAnotherAndAreAskedOnce() {
        var list = PagedList<Row, String>()
        list.want("todos")
        XCTAssertNil(list.nextToAsk, "nada chegou ainda")
        list = all()
        XCTAssertEqual(list.nextToAsk, "2")
        list.ask("2")
        XCTAssertTrue(list.loadingMore)
        XCTAssertNil(list.nextToAsk, "a página 2 já foi pedida")
        list.more("todos", "2", slice(20...40, "3"))
        XCTAssertEqual(list.items.map(\.id), Array(1...40), "sem repetir o item que mudou de página")
        list.ask("3")
        list.more("todos", "3", slice(41...45, nil))
        XCTAssertNil(list.nextToAsk, "acabou")
        XCTAssertFalse(list.loadingMore)
    }

    func testAnswerFromAnotherListIsDiscarded() {
        var list = all()
        list.ask("2")
        list.want("concluídos")
        XCTAssertFalse(list.answered, "ainda são os itens da lista anterior")
        XCTAssertNil(list.nextToAsk, "não continua a lista anterior")
        list.more("todos", "2", slice(21...40, "3"))
        XCTAssertEqual(list.items.count, 20, "a página 2 de Todos chegou tarde")
        list.first("concluídos", slice(100...110, nil))
        list.more("todos", "2", slice(21...40, "3"))
        list.first("todos", slice(1...20, "2"))
        XCTAssertEqual(list.items.map(\.id), Array(100...110), "nem depois de a nova chegar")
        XCTAssertTrue(list.answered)
    }

    func testFailureKeepsOnlyTheListItBelongsTo() {
        var list = all()
        list.ask("2")
        list.fail("todos")
        XCTAssertEqual(list.items.count, 20, "atualizar ou continuar que falha não apaga a lista")
        XCTAssertEqual(list.nextToAsk, "2", "e a página pode ser pedida de novo")
        list.fail("rascunhos")
        XCTAssertEqual(list.items.count, 20)
        list.want("concluídos")
        list.fail("concluídos")
        XCTAssertTrue(list.items.isEmpty, "os itens de Todos não ficam em Concluídos")
        XCTAssertFalse(list.answered, "nem parece que Concluídos está vazia")
        XCTAssertFalse(list.isEmpty)
        XCTAssertFalse(list.fail("todos"), "o erro de outra lista não é desta")
        list.first("concluídos", Slice(items: [], next: nil))
        XCTAssertTrue(list.isEmpty)
    }

    /// Voltar à lista: as páginas que já estavam nela vêm de novo e, muito abaixo, só o começo; o resto continua.
    func testComingBackKeepsThePlace() async throws {
        var list = all()
        for page in 2...8 {
            list.ask("\(page)")
            list.more("todos", "\(page)", slice((page * 20 - 19)...(page * 20), "\(page + 1)"))
        }
        XCTAssertEqual(list.items.count, 160)
        var asked: [String] = []
        // Um envelope novo no topo e o 3 excluído: tudo anda uma casa, e nada se repete nem some.
        let there = [0, 1, 2] + Array(4...400)
        let fresh = try await list.reloaded("todos") { cursor in
            let page = cursor.flatMap(Int.init) ?? 1
            asked.append("\(page)")
            return Slice(items: there[(page * 20 - 20)..<(page * 20)].map(Row.init(id:)), next: "\(page + 1)")
        }
        XCTAssertEqual(asked, ["1", "2", "3", "4", "5"])
        list.replace(with: fresh)
        XCTAssertEqual(list.items.map(\.id), [0, 1, 2] + Array(4...160))
        XCTAssertEqual(list.nextToAsk, "9", "e segue de onde tinha parado")

        var short = all()
        let ended = try await short.reloaded("todos") { _ in self.slice(1...15, nil) }
        short.replace(with: ended)
        XCTAssertEqual(short.items.count, 15, "a lista encolheu: só o que existe")
        short.want("concluídos")
        short.replace(with: fresh)
        XCTAssertEqual(short.items.count, 15, "a tela já quer outra")
    }

    /// Os envelopes de baixo que mudaram sobem para o topo, e um de cima pode ter saído: o resto da lista não some.
    func testAnItemFromFarDownThatMovedUpTakesNothingWithIt() async throws {
        for (moved, gone) in [([120], []), ([160], []), ([250], []), ([120, 145], []), ([], [3]), ([130], [3, 50])] as [([Int], [Int])] {
            var list = all()
            for page in 2...8 {
                list.ask("\(page)")
                list.more("todos", "\(page)", slice((page * 20 - 19)...(page * 20), "\(page + 1)"))
            }
            let there = moved + (1...400).filter { !moved.contains($0) && !gone.contains($0) }
            let page = { (cursor: String?) in
                let page = cursor.flatMap(Int.init) ?? 1
                let end = min(page * 20, there.count)
                return Slice(items: there[(page * 20 - 20)..<end].map(Row.init(id:)), next: end < there.count ? "\(page + 1)" : nil)
            }
            list.replace(with: try await list.reloaded("todos") { page($0) })
            let shown = list.items.map(\.id)
            XCTAssertEqual(shown, Array(there.prefix(shown.count)), "subiram \(moved), saíram \(gone)")
            XCTAssertGreaterThanOrEqual(shown.count, 158)
            while let cursor = list.nextToAsk {
                list.ask(cursor)
                list.more("todos", cursor, page(cursor))
            }
            XCTAssertEqual(list.items.map(\.id), there, "rolando até o fim: subiram \(moved), saíram \(gone)")
        }
    }

    /// O que a pessoa mudou e já não é desta lista sai do resto, em vez de ficar com a situação antiga.
    func testWhatNoLongerBelongsLeavesTheRest() {
        var list = PagedList<Row, String>()
        list.want("em curso")
        list.first("em curso", slice(1...160, "9"))
        var fresh = PagedList<Row, String>()
        fresh.want("em curso")
        fresh.first("em curso", slice(1...100, "6"))
        list.replace(with: fresh) { $0.id == 150 }
        XCTAssertEqual(list.items.map(\.id), Array(1...149) + Array(151...160))
        XCTAssertEqual(list.nextToAsk, "8", "a página anterior vem de novo")
    }

    /// Puxar para atualizar com a página seguinte a caminho: ela só entra se ainda continua a lista.
    func testRefreshWhileTheNextPageLoads() {
        var list = all()
        list.ask("2")
        list.more("todos", "2", slice(21...40, "3"))
        list.ask("3")
        list.first("todos", slice(1...20, "2"))
        list.more("todos", "3", slice(41...45, nil))
        XCTAssertEqual(list.items.count, 20)
        list.more("todos", "2", slice(21...40, "3"))
        XCTAssertEqual(list.items.map(\.id), Array(1...40))
    }
}
