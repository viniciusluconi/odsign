@testable import ODSign
import ODSignCore
import XCTest

/// O envelope em montagem em Preparar, com o servidor falso.
@MainActor
final class PrepareTests: XCTestCase {
    private func file(_ name: String) -> UploadFile {
        UploadFile(filename: name, mimeType: "application/pdf", data: SampleData.pdf, pages: 1)
    }

    private func signedIn() async -> AppModel {
        let app = AppModel(mock: true)
        await app.start()
        return app
    }

    func testTheRequestCarriesTheEnvelopeAndItsMode() async {
        let app = await signedIn()
        app.startNewEnvelope(files: [file("Termo.pdf")], mode: .whatsapp)
        let model = app.newEnvelope?.model
        XCTAssertEqual(model?.draft.files.map(\.filename), ["Termo.pdf"])
        XCTAssertEqual(model?.draft.subject, "Termo")
        XCTAssertEqual(model?.draft.mode, .whatsapp)
    }

    /// Com Preparar aberto, a confirmação é a tela; se ela fechou no meio do envio, um aviso diz como terminou.
    func testSendThatFinishesWithTheScreenClosedTellsThePerson() async {
        let app = await signedIn()
        app.startNewEnvelope(files: [file("Contrato.pdf")])
        let open = app.newEnvelope!.model
        open.upsert(DraftRecipient(name: "Ana", email: "ana@x.test"))
        await open.send(app)
        XCTAssertNotNil(open.created)
        XCTAssertNil(app.toast)

        let closed = NewEnvelopeModel(files: [file("Contrato.pdf")])
        closed.upsert(DraftRecipient(name: "Ana", email: "ana@x.test"))
        await closed.send(app)
        XCTAssertNotNil(closed.created)
        XCTAssertEqual(app.toast?.message, "Envelope enviado.")
    }

    /// O app com a sessão aberta neste servidor e um envelope pronto para sair.
    private func preparing(_ server: TestServer) async -> (AppModel, NewEnvelopeModel) {
        UserDefaults.standard.set(true, forKey: AppModel.installedKey)
        KeychainStore().save("ods_teste")
        let app = AppModel(mock: false, transport: server)
        await app.start()
        KeychainStore().delete()
        app.startNewEnvelope(files: [file("Contrato.pdf")])
        let model = app.newEnvelope!.model
        model.upsert(DraftRecipient(name: "Ana", email: "ana@x.test"))
        return (app, model)
    }

    /// A primeira tentativa ficou sem resposta: seja qual for o erro das seguintes, o envelope pode ter saído.
    func testDiscardNeverSaysNothingWasSentAfterATryWithoutAnAnswer() async {
        let server = TestServer()
        let (app, model) = await preparing(server)
        server.failure = .timedOut
        await model.send(app)
        XCTAssertTrue(model.discardMessage.contains("pode ter saído"))
        server.offline = true
        await model.send(app)
        XCTAssertTrue(model.discardMessage.contains("pode ter saído"), "sem rede")
        server.offline = false
        server.answer("POST envelopes", 409, #"{"message":"Este envio ainda está em andamento. Espere um pouco e confira em Envelopes."}"#)
        await model.send(app)
        XCTAssertTrue(model.discardMessage.contains("pode ter saído"), "em andamento")
    }

    /// Na confirmação, os contadores ainda atualizam, mas o envio já terminou: o X fecha, e o que chega de fora abre.
    func testTheConfirmationIsNotStillSending() async {
        let server = TestServer()
        let (app, model) = await preparing(server)
        server.close("GET notifications/summary")
        let sending = Task { await model.send(app) }
        for _ in 0..<600 where model.created == nil {
            try? await Task.sleep(nanoseconds: 5_000_000)
        }
        XCTAssertNotNil(model.created)
        XCTAssertFalse(model.sending)
        XCTAssertEqual(model.stage, .none)
        server.open("GET notifications/summary")
        await sending.value
    }

    /// As fotos escolhidas chegam uma a uma: com alguma ainda por ler, o envelope não sai sem ela.
    func testNothingIsSentWhilePhotosAreBeingRead() async {
        let server = TestServer()
        let (app, model) = await preparing(server)
        model.readingPhotos = true
        await model.send(app)
        XCTAssertNil(model.created)
        XCTAssertFalse(server.calls.contains("POST envelopes"))
        model.readingPhotos = false
        await model.send(app)
        XCTAssertNotNil(model.created)
    }

    func testTheReasonOfTheWhatsAppAcceptIsAWholeSentence() {
        XCTAssertEqual(WhatsAppAcceptView.why("o limite mensal pelo WhatsApp do seu plano foi atingido.", planIssue: true), "O limite mensal pelo WhatsApp do seu plano foi atingido.")
        XCTAssertEqual(WhatsAppAcceptView.why(nil, planIssue: false), "O aceite via WhatsApp não está disponível agora.")
    }
}
