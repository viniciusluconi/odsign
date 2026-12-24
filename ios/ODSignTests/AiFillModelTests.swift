@testable import ODSign
import ODSignCore
import XCTest

/// Preencher com IA em Preparar: a pergunta a cada documento, a leitura e o caminho manual, com o servidor falso.
@MainActor
final class AiFillModelTests: XCTestCase {
    private func file(_ name: String) -> UploadFile {
        UploadFile(filename: name, mimeType: "application/pdf", data: SampleData.pdf, pages: 1)
    }

    private func preparing(_ server: TestServer, _ names: String..., mode: SendMode = .standard) async throws -> (AppModel, NewEnvelopeModel) {
        UserDefaults.standard.set(true, forKey: AppModel.installedKey)
        KeychainStore().save("ods_teste")
        let app = AppModel(mock: false, transport: server)
        await app.start()
        KeychainStore().delete()
        app.startNewEnvelope(files: names.map(file), mode: mode)
        return (app, try XCTUnwrap(app.newEnvelope?.model))
    }

    private func wait(_ what: String, _ condition: () -> Bool) async {
        for _ in 0..<1_000 {
            if condition() { return }
            try? await Task.sleep(nanoseconds: 10_000_000)
        }
        XCTFail("Não aconteceu: \(what)")
    }

    func testTheAnswerSendsTheDocumentsAndFillsThePeople() async throws {
        let server = TestServer(ai: true)
        let (app, model) = try await preparing(server, "Contrato.pdf", "Anexo.pdf")
        XCTAssertTrue(model.ai.isAsking(app))
        XCTAssertFalse(server.calls.contains("POST ai-readings"), "nada vai para a IA sem a resposta")
        model.ai.accept(app)
        XCTAssertEqual(model.ai.status, .reading)
        XCTAssertFalse(model.ai.isAsking(app))
        await wait("as três pessoas") { model.draft.recipients.count == 3 }
        await wait("a leitura apagada") { server.calls.contains("DELETE ai-readings/1") }
        XCTAssertEqual(model.ai.status, .done)
        XCTAssertEqual(model.ai.documentType, "Contrato de prestação de serviços")
        XCTAssertEqual(model.draft.recipients[0].roleText(app.me?.signRoles ?? []), "Contratante e Representante legal")
        XCTAssertTrue(model.draft.recipients[1].missingContact)

        model.ai.add(try XCTUnwrap(model.ai.mentioned.first), app)
        XCTAssertEqual(model.draft.recipients.last?.name, "Dr. Carlos Lima")
        XCTAssertTrue(model.ai.mentioned.isEmpty)
        model.add(file("Aditivo.pdf"))
        XCTAssertTrue(model.ai.isAsking(app), "outro documento pergunta de novo")
        model.ai.decline()
        XCTAssertFalse(model.ai.isAsking(app))
    }

    /// As pessoas entram uma a uma: enviar no meio mandaria o envelope sem parte de quem assina.
    func testSendingWaitsForEveryoneToBeOnTheList() async throws {
        let server = TestServer(ai: true)
        let people = (0..<6).map { #"{"name":"Pessoa \#($0)","email":"p\#($0)@x.test","roles":[],"reason":"Parte","check":[]}"# }.joined(separator: ",")
        server.answer("GET ai-readings/1", 200, #"{"data":{"id":1,"status":"done","recipients":[\#(people)],"omitted":0,"mentioned":[]}}"#)
        let (app, model) = try await preparing(server, "Contrato.pdf")
        model.ai.accept(app)
        await wait("a primeira pessoa") { !model.draft.recipients.isEmpty }
        XCTAssertTrue(model.ai.applying)
        await model.send(app)
        XCTAssertFalse(server.calls.contains("POST envelopes"))
        await wait("todas") { model.draft.recipients.count == 6 && !model.ai.applying }
        await model.send(app)
        XCTAssertTrue(server.calls.contains("POST envelopes"))
    }

    func testCancellingLeavesTheManualWayAndTheQuestionOfTheNextDocument() async throws {
        let server = TestServer(ai: true)
        server.answer("GET ai-readings/1", 200, #"{"data":{"id":1,"status":"reading","document_type":null,"recipients":[],"omitted":0,"mentioned":[],"error":null}}"#)
        let (app, model) = try await preparing(server, "Contrato.pdf")
        model.ai.accept(app)
        await wait("a consulta") { server.calls.contains("GET ai-readings/1") }
        model.add(file("Anexo.pdf"))
        XCTAssertFalse(model.ai.isAsking(app), "espera a leitura terminar")
        model.ai.cancel()
        XCTAssertEqual(model.ai.status, .idle)
        XCTAssertTrue(model.ai.isAsking(app))
        await wait("a leitura apagada") { server.calls.contains("DELETE ai-readings/1") }
        XCTAssertTrue(model.draft.recipients.isEmpty)
    }

    /// A consulta que já tinha saído volta com as pessoas depois de Preencher manualmente: elas não entram.
    func testTheAnswerThatArrivesAfterCancellingIsDiscarded() async throws {
        let server = TestServer(ai: true)
        server.finishesCancelled = true
        server.answer("GET ai-readings/1", 200, #"{"data":{"id":1,"status":"done","recipients":[{"name":"Ana","email":"a@x.test","roles":[],"reason":"Parte","check":[]}],"omitted":0,"mentioned":[]}}"#)
        server.close("GET ai-readings/1")
        let (app, model) = try await preparing(server, "Contrato.pdf")
        model.ai.accept(app)
        await wait("a consulta") { server.calls.contains("GET ai-readings/1") }
        model.ai.cancel()
        server.open("GET ai-readings/1")
        await wait("a leitura apagada") { server.calls.contains("DELETE ai-readings/1") }
        XCTAssertEqual(model.ai.status, .idle)
        XCTAssertTrue(model.draft.recipients.isEmpty)
        XCTAssertNil(app.toast)
    }

    /// Cada consulta sem resposta gasta 30 s: a espera acaba aos 75 s, e não depois de 50 consultas.
    func testTheWaitCountsTheTimeOfTheRequests() async throws {
        let server = TestServer(ai: true)
        (1...50).forEach { server.fail("GET ai-readings/1#\($0)", .timedOut) }
        let (app, model) = try await preparing(server, "Contrato.pdf")
        let asked = { server.calls.filter { $0 == "GET ai-readings/1" }.count }
        model.ai.now = { 30 * Double(asked()) }
        model.ai.accept(app)
        await wait("o preenchimento manual") { model.ai.status == .failed }
        XCTAssertEqual(asked(), 3)
        XCTAssertEqual(model.ai.error, AiFill.failed)
    }

    func testARefusedFileSaysWhyAndALostConnectionAsksAgain() async throws {
        let server = TestServer(ai: true)
        let (app, model) = try await preparing(server, "Contrato.pdf")
        server.fail("POST ai-readings#1", .notConnectedToInternet)
        model.ai.accept(app)
        await wait("a pergunta de volta") { model.ai.isAsking(app) }
        XCTAssertEqual(app.toast?.message, APIError.offline.message)
        server.answer("POST ai-readings", 422, #"{"message":"x","errors":{"files":["Este PDF está protegido por senha."]}}"#)
        model.ai.accept(app)
        await wait("a recusa") { model.ai.status == .failed }
        XCTAssertEqual(model.ai.error, "Este PDF está protegido por senha.")
        XCTAssertFalse(model.ai.isAsking(app))
    }

    func testClosingTheEnvelopeStopsTheReading() async throws {
        let server = TestServer(ai: true)
        server.answer("GET ai-readings/1", 200, #"{"data":{"id":1,"status":"reading","document_type":null,"recipients":[],"omitted":0,"mentioned":[],"error":null}}"#)
        let (app, model) = try await preparing(server, "Contrato.pdf")
        model.ai.accept(app)
        await wait("a leitura") { server.calls.contains("POST ai-readings") }
        app.newEnvelope = nil
        await wait("a leitura apagada") { server.calls.contains("DELETE ai-readings/1") }
        XCTAssertEqual(model.ai.status, .idle)
    }

    func testWithoutTheAiThereIsNoQuestion() async throws {
        let (app, model) = try await preparing(TestServer(), "Contrato.pdf")
        XCTAssertFalse(model.ai.isAsking(app))
        let (other, refused) = try await preparing(TestServer(ai: true), "planilha.xlsx")
        XCTAssertFalse(refused.ai.isAsking(other), "o arquivo que o servidor recusaria espera ser trocado")
    }
}
