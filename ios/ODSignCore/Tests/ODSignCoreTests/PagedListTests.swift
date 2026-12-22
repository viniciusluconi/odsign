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
