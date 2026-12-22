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
}
