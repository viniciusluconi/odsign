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

    /// Pede a lista e espera o pedido sair.
    private func asking(_ server: TestServer, _ call: String, _ load: @escaping @MainActor () async -> Void) async -> Task<Void, Never> {
        let before = server.calls.filter { $0 == call }.count
        let task = Task { await load() }
        await wait("o pedido saiu") { server.calls.filter { $0 == call }.count > before }
        return task
    }

    /// Saiu da lista e voltou antes da primeira resposta: ela continua carregando, e não diz que está vazia.
    func testComingBackBeforeTheFirstAnswerKeepsLoading() async {
        let server = TestServer(total: 45)
        let app = await signedIn(server)
        let model = EnvelopeListModel()
        server.close("GET envelopes#2")
        let left = await asking(server, "GET envelopes") { await model.reload(app, scope: .situation(.all)) }
        left.cancel()
        let back = await asking(server, "GET envelopes") { await model.reload(app, scope: .situation(.all)) }
        await left.value
        XCTAssertTrue(model.loading)
        XCTAssertFalse(model.list.isEmpty)
        server.open("GET envelopes#2")
        await back.value
        XCTAssertFalse(model.loading)
        XCTAssertEqual(model.items.count, 20)
    }

    /// "con", "contrato" e "con" de novo: a primeira busca termina com a última ainda a caminho.
    func testGoingBackToTheSameSearchKeepsLoading() async {
        let server = TestServer(total: 45)
        let app = await signedIn(server)
        let model = EnvelopeListModel()
        server.finishesCancelled = true
        for number in 1...3 {
            server.close("GET envelopes#\(number)")
        }
        var searches: [Task<Void, Never>] = []
        for search in ["con", "contrato", "con"] {
            searches.last?.cancel()
            model.search = search
            searches.append(await asking(server, "GET envelopes") { await model.reload(app, scope: .situation(.all)) })
        }
        server.open("GET envelopes#1")
        server.open("GET envelopes#2")
        await searches[0].value
        await searches[1].value
        XCTAssertTrue(model.loading)
        XCTAssertFalse(model.list.isEmpty)
        server.open("GET envelopes#3")
        await searches[2].value
        XCTAssertEqual(model.items.count, 20)
    }

    /// O tempo de "con" acaba depois de "contrato" chegar: a lista certa fica sem o erro da outra.
    func testTheErrorOfTheOldSearchDoesNotShowOverTheNewOne() async {
        let server = TestServer(total: 45)
        let app = await signedIn(server)
        let model = EnvelopeListModel()
        server.close("GET envelopes#1")
        server.fail("GET envelopes#1", .timedOut)
        model.search = "con"
        let old = await asking(server, "GET envelopes") { await model.reload(app, scope: .situation(.all)) }
        model.search = "contrato"
        await model.reload(app, scope: .situation(.all))
        server.open("GET envelopes#1")
        await old.value
        XCTAssertEqual(model.items.count, 20)
        XCTAssertNil(model.error)
    }

    /// Notificações: Não lidas pedida antes de Todas chegar. A resposta de Todas não vira "Tudo lido por aqui", nem o erro dela
    /// aparece na outra aba.
    func testUnreadKeepsLoadingWhenTheOtherTabAnswers() async {
        for failing in [false, true] {
            let server = TestServer()
            let app = await signedIn(server)
            let model = NotificationsModel()
            server.close("GET notifications#1")
            server.close("GET notifications#2")
            if failing {
                server.fail("GET notifications#1", .timedOut)
            }
            let all = await asking(server, "GET notifications") { await model.load(app) }
            model.filter = .unread
            let unread = await asking(server, "GET notifications") { await model.load(app) }
            server.open("GET notifications#1")
            await all.value
            XCTAssertTrue(model.loading)
            XCTAssertFalse(model.list.isEmpty)
            XCTAssertNil(model.error)
            server.open("GET notifications#2")
            await unread.value
            XCTAssertFalse(model.loading)
            XCTAssertFalse(model.items.isEmpty)
        }
    }

    /// Uma lista de uma página de 20 por vez, com o envelope anulado muito abaixo: a linha dele sai de Em curso ao voltar.
    func testAnEnvelopeVoidedFarDownLeavesTheList() async throws {
        let server = TestServer(total: 400)
        let app = await signedIn(server)
        let model = EnvelopeListModel()
        await model.reload(app, scope: .situation(.waiting))
        for _ in 0..<7 {
            await model.loadMore(app)
        }
        XCTAssertEqual(model.items.count, 160)
        let row = model.items[149]
        XCTAssertFalse(app.isStale(row))
        let sample = try XCTUnwrap(SampleData.detail(id: SampleData.rows()[0].id))
        app.saw(EnvelopeDetail(id: row.id, subject: nil, message: nil, status: "voided", statusLabel: "Anulado", signingOrderEnabled: false, currentRoutingOrder: nil, expireEnabled: nil, category: nil, sender: nil, voidReason: nil, finalSha256: nil, originalSha256: nil, hasFinal: false, proofs: nil, createdAt: nil, sentAt: nil, completedAt: nil, voidedAt: nil, declinedAt: nil, expiresAt: nil, updatedAt: Date().addingTimeInterval(60), documents: [], recipients: [], permissions: sample.permissions, files: []))
        await model.reload(app, scope: .situation(.waiting))
        XCTAssertFalse(model.items.contains { $0.id == row.id })
        XCTAssertEqual(model.items.count, 159)
    }

    /// A exclusão de um aviso falhou: ele volta ao lugar, porque ainda existe.
    func testANotificationThatWasNotDeletedComesBack() async {
        let server = TestServer()
        let app = await signedIn(server)
        let model = NotificationsModel()
        await model.load(app)
        let before = model.items
        server.offline = true
        await model.apply(.delete, ids: [before[1].id], app)
        XCTAssertEqual(model.items.map(\.id), before.map(\.id))
    }
}
