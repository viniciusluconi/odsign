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
        // Duas escolhas seguidas: a primeira termina antes, e uma foto da segunda não pode ser lida.
        let photos = (0..<4).map { _ in Gate() }
        let first = Task { await model.addPhotos(photos[0..<2].map { gate in { await gate.photo() } }) }
        let second = Task { await model.addPhotos(photos[2..<4].map { gate in { await gate.photo() } }) }
        for _ in 0..<600 where !photos[2].asked {
            try? await Task.sleep(nanoseconds: 1_000_000)
        }
        photos[0].open(Data([1]))
        photos[1].open(Data([2]))
        let lostInTheFirst = await first.value
        XCTAssertEqual(lostInTheFirst, 0)
        XCTAssertTrue(model.readingPhotos, "a segunda escolha ainda está chegando")
        await model.send(app)
        XCTAssertNil(model.created)
        XCTAssertFalse(server.calls.contains("POST envelopes"))
        photos[2].open(Data([3]))
        photos[3].open(nil)
        let lostInTheSecond = await second.value
        XCTAssertEqual(lostInTheSecond, 1)
        XCTAssertEqual(model.draft.files.map(\.filename), ["Contrato.pdf", "Foto 1.jpg", "Foto 2.jpg", "Foto 3.jpg"])
        await model.send(app)
        XCTAssertNotNil(model.created)
    }

    /// Uma foto que chega quando o teste manda.
    private final class Gate {
        private(set) var asked = false
        private var opened = false
        private var data: Data?

        func open(_ data: Data?) {
            self.data = data
            opened = true
        }

        @MainActor
        func photo() async -> Data? {
            asked = true
            while !opened {
                try? await Task.sleep(nanoseconds: 1_000_000)
            }
            return data
        }
    }

    /// Usar modelo › Enviar outro documento, com os contadores do envio anterior ainda a caminho: o botão está livre, e o fim
    /// do primeiro envio não solta o segundo.
    func testAnotherDocumentFromTheTemplateDoesNotWaitForTheCounters() async throws {
        let server = TestServer()
        let (app, _) = await preparing(server)
        let templates = try await app.api.templates(search: "", page: 1).data
        let id = try XCTUnwrap(templates.first?.id)
        let model = UseTemplateModel(id: id)
        await model.load(app)
        func fill() {
            for index in model.fills.indices {
                model.fills[index].name = "Ana"
                model.fills[index].channel = .email
                model.fills[index].email = "ana\(index)@x.test"
            }
        }
        fill()
        server.close("GET notifications/summary")
        let first = Task { await model.send(app) }
        for _ in 0..<600 where model.sent == nil {
            try? await Task.sleep(nanoseconds: 5_000_000)
        }
        XCTAssertNotNil(model.sent)
        model.another(app.me?.capabilities)
        XCTAssertNil(model.sent)
        XCTAssertFalse(model.sending)
        fill()
        let use = "POST templates/\(id)/use"
        server.close(use)
        let second = Task { await model.send(app) }
        for _ in 0..<600 where server.calls.filter({ $0 == use }).count < 2 {
            try? await Task.sleep(nanoseconds: 5_000_000)
        }
        server.open("GET notifications/summary")
        await first.value
        XCTAssertTrue(model.sending, "o segundo ainda está saindo")
        server.open(use)
        await second.value
        XCTAssertNotNil(model.sent)
        XCTAssertEqual(server.calls.filter { $0 == use }.count, 2)
    }

    func testTheReasonOfTheWhatsAppAcceptIsAWholeSentence() {
        func why(_ code: String?, _ reason: String?, locked: String? = nil) -> String {
            WhatsAppAcceptView.why(FeatureState(available: false, locked: locked, code: code, reason: reason))
        }
        XCTAssertEqual(why("quota", "o limite mensal pelo WhatsApp do seu plano foi atingido."), "O limite mensal pelo WhatsApp foi atingido.")
        XCTAssertEqual(why("plan", "o envio pelo WhatsApp não está incluído no seu plano."), "O envio pelo WhatsApp não está disponível para esta conta.")
        XCTAssertEqual(why("plan", nil, locked: "Business"), "O aceite via WhatsApp não está disponível para esta conta.")
        XCTAssertEqual(why("paused", nil), "O aceite via WhatsApp não está disponível agora.")
    }

    /// As sugestões do Nome: o que já estava não pede, a resposta velha não entra, e quem seguiu para o e-mail não as vê voltar.
    func testNameSuggestions() async {
        let server = TestServer()
        let (app, _) = await preparing(server)
        let suggest = { (text: String) in (try? await app.api.suggestedContacts(for: text)) ?? [] }
        let names = NameSuggestions(name: "Ana")
        await names.typed("Ana", suggest: suggest)
        XCTAssertTrue(names.items.isEmpty, "abriu um destinatário que já tem nome")
        XCTAssertFalse(server.calls.contains("GET contacts"))
        await names.typed("ana s", suggest: suggest)
        XCTAssertEqual(names.items.map(\.name), ["Ana Souza"])
        names.settle("Ana Souza")
        XCTAssertTrue(names.items.isEmpty)
        await names.typed("Ana Souza", suggest: suggest)
        XCTAssertTrue(names.items.isEmpty, "escolheu o contato")

        // Digitou o nome e foi para o e-mail antes da resposta.
        let before = server.calls.count
        server.close("GET contacts")
        let typing = Task { await names.typed("Bruno", suggest: suggest) }
        for _ in 0..<600 where server.calls.count == before {
            try? await Task.sleep(nanoseconds: 5_000_000)
        }
        names.settle("Bruno")
        server.open("GET contacts")
        await typing.value
        XCTAssertTrue(names.items.isEmpty)
    }
}
