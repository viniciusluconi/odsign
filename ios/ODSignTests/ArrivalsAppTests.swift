@testable import ODSign
import ODSignCore
import UIKit
import XCTest

/// O arquivo compartilhado, o link e o aviso tocado em cada momento do app, a conta que carrega depois e a sessão que cai.
@MainActor
final class ArrivalsAppTests: XCTestCase {
    private let id = "0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01"

    override func setUp() async throws {
        UserDefaults.standard.set(true, forKey: AppModel.installedKey)
        UserDefaults.standard.removeObject(forKey: AppModel.lockKey)
        KeychainStore().save("ods_teste")
    }

    override func tearDown() async throws {
        KeychainStore().delete()
    }

    private func file(_ name: String) -> UploadFile {
        UploadFile(filename: name, mimeType: "application/pdf", data: SampleData.pdf, pages: 1)
    }

    private func names(_ app: AppModel) -> [String]? { app.newEnvelope?.files.map(\.filename) }

    private func session(person: Int = SampleData.me.user.id) throws -> SessionResponse {
        var json = try XCTUnwrap(JSONSerialization.jsonObject(with: JSONCoding.encoder().encode(SampleData.me)) as? [String: Any])
        var user = try XCTUnwrap(json["user"] as? [String: Any])
        user["id"] = person
        json["user"] = user
        let me = try JSONCoding.decoder().decode(Me.self, from: JSONSerialization.data(withJSONObject: json))
        return SessionResponse(token: "ods_outro", data: me)
    }

    private func wait(_ what: String, _ condition: () -> Bool) async {
        for _ in 0..<600 where !condition() {
            try? await Task.sleep(nanoseconds: 5_000_000)
        }
        XCTAssertTrue(condition(), what)
    }

    /// Aberto pelo Compartilhar, o app lê o arquivo antes de a conta responder.
    func testSharedFileOnColdStartOpensWhenTheAccountLoads() async {
        let server = TestServer()
        server.close("GET me")
        let app = AppModel(mock: false, transport: server)
        let start = Task { await app.start() }
        await wait("a conta foi pedida") { server.calls.contains("GET me") }
        app.received(file("Contrato do WhatsApp.pdf"))
        app.open(.envelope(id))
        XCTAssertNil(app.toast, "não pede login a quem já entrou")
        XCTAssertNil(app.newEnvelope)
        server.open("GET me")
        await start.value
        XCTAssertEqual(names(app), ["Contrato do WhatsApp.pdf"])
        XCTAssertEqual(app.path, [.envelope(id)], "o link também esperou")
    }

    func testSharedFileWithoutLoginWaitsForTheSignIn() async throws {
        KeychainStore().delete()
        let app = AppModel(mock: false, transport: TestServer())
        await app.start()
        XCTAssertEqual(app.state, .signedOut)
        app.received(file("Contrato.pdf"))
        XCTAssertEqual(app.toast?.message, "Entre na sua conta para enviar o documento.")
        await app.finishSignIn(try session())
        XCTAssertEqual(names(app), ["Contrato.pdf"])
    }

    /// Aberto sem rede: a conta carrega quando ela volta, e o que esperava por ela abre.
    func testAccountLoadsWhenTheConnectionReturns() async {
        for comeBack in [{ app in await app.loadHome() }, { app in app.scenePhaseChanged(.active) }] as [@MainActor (AppModel) async -> Void] {
            let server = TestServer()
            server.offline = true
            let app = AppModel(mock: false, transport: server)
            app.open(.envelope(id))
            await app.start()
            XCTAssertEqual(app.state, .signedIn)
            XCTAssertNil(app.me)
            XCTAssertEqual(app.path, [.envelope(id)], "a tela abre, com o erro e o Tentar de novo")
            app.startNewEnvelope()
            XCTAssertEqual(app.toast?.message.hasPrefix("Sem conexão com a internet."), true)
            app.received(file("Contrato.pdf"))
            XCTAssertEqual(app.toast?.message, "Sem conexão com a internet. O documento abre quando a conta carregar.")
            // A tentativa que o arquivo dispara falha sem rede antes de ela voltar.
            let calls = server.calls.count
            await wait("tentou carregar a conta") { server.calls.count > calls || server.calls.filter { $0 == "GET me" }.count > 1 }

            server.offline = false
            await comeBack(app)
            await wait("a conta carregou") { app.me != nil && app.newEnvelope != nil }
            XCTAssertEqual(names(app), ["Contrato.pdf"])
        }
    }

    func testReactivatedAccountOpensWhatWasWaiting() async {
        let server = TestServer()
        server.answer("GET me", 403, #"{"message":"Acesso suspenso.","code":"inactive"}"#)
        let app = AppModel(mock: false, transport: server)
        await app.start()
        XCTAssertEqual(app.state, .inactive("Acesso suspenso."))
        app.open(.envelope(id))
        app.received(file("Contrato.pdf"))
        XCTAssertTrue(app.path.isEmpty)
        server.clearAnswers()
        await app.retryInactive()
        XCTAssertEqual(app.path, [.envelope(id)])
        XCTAssertEqual(names(app), ["Contrato.pdf"])
    }

    func testSecondSharedFileEntersTheOpenEnvelope() async {
        let app = AppModel(mock: true)
        await app.start()
        app.startNewEnvelope(mode: .whatsapp)
        let open = app.newEnvelope?.model
        app.received(file("Contrato.pdf"))
        XCTAssertTrue(app.newEnvelope?.model === open, "entra no Preparar aberto, no modo dele")
        open?.upsert(DraftRecipient(name: "Ana"))
        app.received(file("Anexo.pdf"))
        XCTAssertTrue(app.newEnvelope?.model === open)
        XCTAssertEqual(names(app), ["Contrato.pdf", "Anexo.pdf"])
        XCTAssertEqual(open?.draft.recipients.count, 1)
        XCTAssertEqual(app.toast?.message, "Documento adicionado ao envelope.")
    }

    func testLinkWithAnOpenEnvelopeAsksFirst() async {
        let app = AppModel(mock: true)
        await app.start()
        app.startNewEnvelope()
        app.open(.notifications)
        XCTAssertNil(app.newEnvelope, "nada escolhido, nada a perguntar")
        app.startNewEnvelope(files: [file("Contrato.pdf")])
        app.open(.envelope(id))
        XCTAssertEqual(app.linkToConfirm, .envelope(id))
        XCTAssertEqual(names(app), ["Contrato.pdf"])
        XCTAssertEqual(app.path, [.notifications], "o envelope não abriu por baixo")
        app.discardAndOpen(.envelope(id))
        XCTAssertNil(app.newEnvelope)
        XCTAssertNil(app.linkToConfirm)
        XCTAssertEqual(app.path, [.envelope(id)])
    }

    /// O que chega no meio de um envio espera por ele, e a confirmação do envio vira um aviso.
    func testWhatArrivesWhileSendingOpensAfterIt() async {
        let server = TestServer()
        server.close("POST envelopes")
        let app = AppModel(mock: false, transport: server)
        await app.start()
        app.startNewEnvelope(files: [file("Contrato.pdf")])
        let sending = app.newEnvelope!.model
        sending.upsert(DraftRecipient(name: "Ana", email: "ana@x.test"))
        let task = Task { await sending.send(app) }
        await wait("o envio saiu") { server.calls.contains("POST envelopes") }
        app.received(file("Outro.pdf"))
        XCTAssertEqual(app.toast?.message, "O documento abre depois deste envio.")
        app.open(.envelope(id))
        XCTAssertNil(app.linkToConfirm)
        XCTAssertTrue(app.newEnvelope?.model === sending)
        server.open("POST envelopes")
        await task.value
        XCTAssertNotNil(sending.created)
        XCTAssertEqual(app.toast?.message, "Envelope enviado.")
        XCTAssertEqual(names(app), ["Outro.pdf"])
        XCTAssertEqual(app.path, [.envelope(id)])
    }

    /// O envio falhou: o que chegou no meio dele é de outro envelope, e espera este sair ou fechar.
    func testWhatArrivesWhileSendingNeverEntersTheEnvelopeThatFailed() async {
        for discards in [false, true] {
            let server = TestServer()
            server.answer("POST envelopes", 422, #"{"message":"O limite do mês foi atingido.","errors":{}}"#)
            server.close("POST envelopes")
            let app = AppModel(mock: false, transport: server)
            await app.start()
            app.startNewEnvelope(files: [file("Contrato da Ana.pdf")])
            let ana = app.newEnvelope!.model
            ana.upsert(DraftRecipient(name: "Ana", email: "ana@x.test"))
            let task = Task { await ana.send(app) }
            await wait("o envio saiu") { server.calls.contains("POST envelopes") }
            app.received(file("Contrato do Bruno.pdf"))
            server.open("POST envelopes")
            await task.value
            XCTAssertEqual(ana.error, "O limite do mês foi atingido.")
            XCTAssertEqual(names(app), ["Contrato da Ana.pdf"])

            if discards {
                app.newEnvelope = nil
                app.envelopeClosed()
            } else {
                server.clearAnswers()
                await ana.send(app)
                XCTAssertEqual(ana.draft.files.map(\.filename), ["Contrato da Ana.pdf"])
            }
            XCTAssertEqual(names(app), ["Contrato do Bruno.pdf"], "depois dele, o do Bruno abre num envelope próprio")
            XCTAssertEqual(app.newEnvelope?.model.draft.recipients.count, 0)
        }
    }

    /// Compartilhado com o app aberto sem rede: a sessão tinha terminado, e o arquivo é de quem usou o app por último.
    func testFileSharedOfflineIsNotOpenedForAnother() async throws {
        for person in [SampleData.me.user.id, SampleData.me.user.id + 1] {
            KeychainStore().save("ods_teste")
            await AppModel(mock: false, transport: TestServer()).start()
            let server = TestServer()
            server.offline = true
            let app = AppModel(mock: false, transport: server)
            await app.start()
            app.received(file("Contrato da Ana.pdf"))
            server.offline = false
            server.answer("GET me", 401, "{}")
            await app.ensureAccount()
            XCTAssertEqual(app.state, .signedOut)
            await app.finishSignIn(try session(person: person))
            await wait("a entrada terminou") { person != SampleData.me.user.id || app.newEnvelope != nil }
            XCTAssertEqual(names(app), person == SampleData.me.user.id ? ["Contrato da Ana.pdf"] : nil)
        }
    }

    /// O que espera aparece em Preparar; compartilhado de novo, não entra no envelope aberto, que é de outra pessoa.
    func testWhatWaitsIsShownAndNeverGoesToTheOpenEnvelope() async {
        let server = TestServer()
        server.answer("POST envelopes", 422, #"{"message":"O limite do mês foi atingido.","errors":{}}"#)
        server.close("POST envelopes")
        let app = AppModel(mock: false, transport: server)
        await app.start()
        app.startNewEnvelope(files: [file("Contrato da Ana.pdf")])
        let ana = app.newEnvelope!.model
        ana.upsert(DraftRecipient(name: "Ana", email: "ana@x.test"))
        XCTAssertNil(app.waitingNotice)
        let task = Task { await ana.send(app) }
        await wait("o envio saiu") { server.calls.contains("POST envelopes") }
        app.received(file("Contrato do Bruno.pdf"))
        server.open("POST envelopes")
        await task.value
        XCTAssertEqual(app.waitingNotice, "“Contrato do Bruno.pdf” abre depois deste envelope.")
        app.received(file("Contrato do Bruno.pdf"))
        XCTAssertEqual(app.toast?.message, app.waitingNotice)
        XCTAssertEqual(ana.draft.files.map(\.filename), ["Contrato da Ana.pdf"])
        app.newEnvelope = nil
        app.envelopeClosed()
        XCTAssertEqual(names(app), ["Contrato do Bruno.pdf"])
        XCTAssertNil(app.waitingNotice)
    }

    /// O arquivo que esperava a conta de uma pessoa não abre para outra que entra depois.
    func testFileThatWaitedForOnePersonIsNotOpenedForAnother() async throws {
        for person in [SampleData.me.user.id, SampleData.me.user.id + 1] {
            KeychainStore().save("ods_teste")
            let server = TestServer()
            server.answer("POST envelopes", 401, "{}")
            server.close("POST envelopes")
            let app = AppModel(mock: false, transport: server)
            await app.start()
            app.startNewEnvelope(files: [file("Contrato.pdf")])
            let sending = app.newEnvelope!.model
            sending.upsert(DraftRecipient(name: "Ana", email: "ana@x.test"))
            let task = Task { await sending.send(app) }
            await wait("o envio saiu") { server.calls.contains("POST envelopes") }
            app.received(file("Da mesma pessoa.pdf"))
            server.open("POST envelopes")
            await task.value
            XCTAssertEqual(app.state, .signedOut)
            await app.finishSignIn(try session(person: person))
            app.newEnvelope = nil
            app.envelopeClosed()
            XCTAssertEqual(names(app), person == SampleData.me.user.id ? ["Da mesma pessoa.pdf"] : nil)
        }
    }

    /// A sessão que cai no envio diz o motivo na entrada e devolve o envelope à mesma pessoa.
    func testSessionThatEndsKeepsTheEnvelopeForTheSamePerson() async throws {
        for person in [SampleData.me.user.id, SampleData.me.user.id + 1] {
            KeychainStore().save("ods_teste")
            let server = TestServer()
            server.answer("POST envelopes", 401, #"{"message":"Não autenticado."}"#)
            let app = AppModel(mock: false, transport: server)
            await app.start()
            app.startNewEnvelope(files: [file("Contrato.pdf")])
            let open = app.newEnvelope!.model
            open.upsert(DraftRecipient(name: "Ana", email: "ana@x.test"))
            await open.send(app)
            XCTAssertEqual(app.state, .signedOut)
            XCTAssertNil(app.newEnvelope, "nada da conta fica na tela de entrada")
            XCTAssertEqual(app.loginError, "Sua sessão terminou. Entre de novo.")
            XCTAssertNil(app.toast, "o motivo aparece uma vez só")

            await app.finishSignIn(try session(person: person))
            if person == SampleData.me.user.id {
                XCTAssertTrue(app.newEnvelope?.model === open)
                XCTAssertEqual(open.draft.recipients.map(\.name), ["Ana"])
                XCTAssertNil(open.error)
            } else {
                XCTAssertNil(app.newEnvelope, "outra pessoa não vê o envelope")
            }
        }
    }

    /// Sair sem rede: a conta sai do aparelho na hora, os avisos param nele, e o servidor é avisado quando a rede volta.
    func testSigningOutWithoutConnectionStillStopsTheNotifications() async {
        EndedSessionsStore().save([])
        let server = TestServer()
        let app = AppModel(mock: false, transport: server)
        await app.start()
        UIApplication.shared.registerForRemoteNotifications()
        server.offline = true
        await app.signOut()
        XCTAssertEqual(app.state, .signedOut)
        XCTAssertNil(KeychainStore().read())
        XCTAssertFalse(UIApplication.shared.isRegisteredForRemoteNotifications)
        XCTAssertEqual(EndedSessionsStore().load().map(\.token), ["ods_teste"])

        server.offline = false
        app.scenePhaseChanged(.active)
        await wait("o servidor confirmou") { EndedSessionsStore().load().isEmpty }
        XCTAssertEqual(server.calls.filter { $0 == "DELETE sessions/current" }.count, 2)
    }

    func testSigningOutDropsWhatWasWaiting() async throws {
        let app = AppModel(mock: false, transport: TestServer())
        await app.start()
        app.startNewEnvelope(files: [file("Contrato.pdf")])
        await app.signOut()
        XCTAssertNil(app.loginError, "sair não é erro")
        await app.finishSignIn(try session())
        XCTAssertNil(app.newEnvelope)
    }
}
