@testable import ODSign
import ODSignCore
import XCTest

/// Servidor de exemplo com a rede ligada ou não, um portão por caminho e respostas trocadas na mão.
final class TestServer: HTTPTransport, @unchecked Sendable {
    private let lock = NSLock()
    private var _offline = false
    private var _calls: [String] = []
    private var _answers: [String: (Int, String)] = [:]
    private var _closed: Set<String> = []
    private let mock = MockTransport(store: MockStore())

    var offline: Bool {
        get { lock.withLock { _offline } }
        set { lock.withLock { _offline = newValue } }
    }

    var calls: [String] { lock.withLock { _calls } }

    func answer(_ call: String, _ status: Int, _ body: String) {
        lock.withLock { _answers[call] = (status, body) }
    }

    func clearAnswers() {
        lock.withLock { _answers = [:] }
    }

    /// Segura as respostas de um caminho até `open`.
    func close(_ call: String) {
        lock.withLock { _ = _closed.insert(call) }
    }

    func open(_ call: String) {
        lock.withLock { _ = _closed.remove(call) }
    }

    func send(_ request: URLRequest) async throws -> (Data, HTTPURLResponse) {
        let call = "\(request.httpMethod ?? "GET") \((request.url?.path ?? "").dropFirst("/api/app/".count))"
        lock.withLock { _calls.append(call) }
        while lock.withLock({ _closed.contains(call) }) {
            try await Task.sleep(nanoseconds: 5_000_000)
        }
        let answer = lock.withLock { _answers[call] }
        if offline { throw URLError(.notConnectedToInternet) }
        if let answer {
            return (Data(answer.1.utf8), HTTPURLResponse(url: request.url!, statusCode: answer.0, httpVersion: nil, headerFields: ["Content-Type": "application/json"])!)
        }
        return try await mock.send(request)
    }
}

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
        XCTAssertEqual(app.toast?.message, "O documento abre quando o envio em curso terminar.")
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
