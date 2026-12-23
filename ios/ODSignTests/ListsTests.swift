@testable import ODSign
import ODSignCore
import XCTest

/// As listas com páginas nas telas: a resposta de outra lista é descartada, e cada página é pedida uma vez só.
@MainActor
final class ListsTests: XCTestCase {
    private func signedIn(_ server: TestServer) async -> AppModel {
        UserDefaults.standard.set(true, forKey: AppModel.installedKey)
        KeychainStore().save("ods_teste")
        let app = AppModel(mock: false, transport: server)
        await app.start()
        KeychainStore().delete()
        return app
    }

    private func wait(_ what: String, _ condition: () -> Bool) async {
        for _ in 0..<600 where !condition() {
            try? await Task.sleep(nanoseconds: 5_000_000)
        }
        XCTAssertTrue(condition(), what)
    }

    func testEnvelopesLoadEachPageOnce() async {
        let server = TestServer(total: 45)
        let app = await signedIn(server)
        let model = EnvelopeListModel()
        await model.reload(app, scope: .situation(.all))
        XCTAssertEqual(model.items.count, 20)
        // A última linha aparece duas vezes antes de a página chegar.
        async let first: Void = model.loadMore(app)
        async let second: Void = model.loadMore(app)
        _ = await (first, second)
        XCTAssertEqual(model.items.count, 40)
        await model.loadMore(app)
        await model.loadMore(app)
        XCTAssertEqual(model.items.map(\.subject), (1...45).map { "all \($0)" })
        XCTAssertEqual(server.pages, ["all 1", "all 2", "all 3"])
    }

    /// Trocou de situação com a página seguinte a caminho: os envelopes de uma não entram na outra.
    func testNextPageOfAnotherSituationIsDiscarded() async {
        let server = TestServer(total: 45)
        let app = await signedIn(server)
        let model = EnvelopeListModel()
        await model.reload(app, scope: .situation(.all))
        server.close("GET envelopes")
        let more = Task { await model.loadMore(app) }
        await wait("a página 2 foi pedida") { server.calls.filter { $0 == "GET envelopes" }.count == 2 }
        let reload = Task { await model.reload(app, scope: .situation(.completed)) }
        await wait("a outra situação foi pedida") { server.calls.filter { $0 == "GET envelopes" }.count == 3 }
        server.open("GET envelopes")
        await more.value
        await reload.value
        XCTAssertEqual(model.items.map(\.subject), (1...20).map { "completed \($0)" })
        await model.loadMore(app)
        XCTAssertEqual(model.items.map(\.subject), (1...40).map { "completed \($0)" }, "continua da página certa")
    }

    /// Voltar de um envelope mantém o lugar na lista; puxar para atualizar recomeça do topo.
    func testComingBackFromAnEnvelopeKeepsThePlace() async {
        let server = TestServer(total: 45)
        let app = await signedIn(server)
        let model = EnvelopeListModel()
        await model.reload(app, scope: .situation(.all))
        await model.loadMore(app)
        await model.loadMore(app)
        await model.reload(app, scope: .situation(.all))
        XCTAssertEqual(model.items.count, 45)
        XCTAssertEqual(server.pages, ["all 1", "all 2", "all 3", "all 1", "all 2", "all 3"])
        await model.reload(app, scope: .situation(.all), fromTheTop: true)
        XCTAssertEqual(model.items.count, 20)
    }

    func testAnotherListThatFailsDoesNotShowTheOldRows() async {
        let server = TestServer(total: 45)
        let app = await signedIn(server)
        let model = EnvelopeListModel()
        await model.reload(app, scope: .situation(.all))
        server.offline = true
        await model.reload(app, scope: .situation(.all))
        XCTAssertEqual(model.items.count, 20, "atualizar sem rede não apaga a lista")
        XCTAssertNotNil(model.error)
        await model.reload(app, scope: .situation(.completed))
        XCTAssertTrue(model.items.isEmpty)
        server.offline = false
        await model.reload(app, scope: .situation(.completed))
        XCTAssertEqual(model.items.first?.subject, "completed 1")
        XCTAssertNil(model.error)
    }

    /// Digitou "con" e completou "contrato": a primeira busca termina, e a tela segue carregando em vez de dizer que não há nada.
    func testTheListKeepsLoadingWhenTheOldSearchEnds() async {
        let server = TestServer(total: 45)
        let app = await signedIn(server)
        let model = EnvelopeListModel()
        server.close("GET envelopes")
        model.search = "con"
        let old = Task { await model.reload(app, scope: .situation(.all)) }
        await wait("a primeira busca foi pedida") { server.calls.filter { $0 == "GET envelopes" }.count == 1 }
        old.cancel()
        model.search = "contrato"
        let new = Task { await model.reload(app, scope: .situation(.all)) }
        await wait("a segunda busca foi pedida") { server.calls.filter { $0 == "GET envelopes" }.count == 2 }
        await old.value
        XCTAssertTrue(model.loading)
        server.open("GET envelopes")
        await new.value
        XCTAssertFalse(model.loading)
        XCTAssertEqual(model.items.count, 20)
    }
}
