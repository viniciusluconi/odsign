import Foundation
@testable import ODSignCore
import XCTest

/// Preencher com IA: as sugestões na lista, com as regras de Preparar no site (os mesmos casos do AiFillTest do Android).
final class AiFillTests: XCTestCase {
    private let me = SampleData.me.user
    private let file = UploadFile(filename: "Contrato.pdf", mimeType: "application/pdf", data: SampleData.pdf)

    private func fixture(_ name: String) throws -> Data {
        try Data(contentsOf: XCTUnwrap(Bundle.module.url(forResource: name, withExtension: "json", subdirectory: "Fixtures")))
    }

    private func capabilities(whatsapp: Bool = true, sms: Bool = true) -> Capabilities {
        let base = SampleData.me.capabilities
        let channels = [("email", true), ("whatsapp", whatsapp), ("sms", sms)].map { CapabilityOption(key: $0.0, label: $0.0, available: $0.1, reason: nil) }
        return Capabilities(authMethods: base.authMethods, channels: channels, fileTypes: base.fileTypes, maxFiles: base.maxFiles, maxFileMb: base.maxFileMb, maxTotalMb: base.maxTotalMb)
    }

    private func add(_ s: AiSuggestion, to people: [DraftRecipient] = [], _ caps: Capabilities? = nil, whatsapp: Bool = false) throws -> [DraftRecipient] {
        try XCTUnwrap(AiFill.adding(s, to: people, me: me, capabilities: caps ?? capabilities(), whatsapp: whatsapp))
    }

    func testTheServerAnswerFillsTheList() throws {
        let reading = try JSONCoding.decoder().decode(DataEnvelope<AiReading>.self, from: try fixture("ai-reading")).data
        XCTAssertTrue(reading.isDone)
        XCTAssertEqual(reading.documentType, "Contrato de locação residencial")
        var people: [DraftRecipient] = []
        for suggestion in reading.recipients {
            people = try add(suggestion, to: people)
        }
        XCTAssertEqual(people.count, 3)
        let (maria, joao, witness) = (people[0], people[1], people[2])
        XCTAssertEqual([maria.name, maria.email, maria.phone], ["Maria da Silva", "maria@exemplo.test", "(11) 99876-5432"])
        XCTAssertEqual(maria.channel, .whatsapp)
        XCTAssertEqual(maria.ai?.reason, "Locadora na qualificação (pág. 1) e assina na pág. 3 · Representa Imobiliária Aurora")
        XCTAssertEqual(maria.ai?.quote, "“MARIA DA SILVA, brasileira, CPF 529.982.247-25” (pág. 1)")
        XCTAssertEqual(maria.ai?.taxIdNotice, "CPF/CNPJ no documento: 529.982.247-25")
        let account = try JSONCoding.decoder().decode(DataEnvelope<Me>.self, from: try fixture("me")).data
        XCTAssertEqual(account.features?.aiRecipients?.available, false)
        let roles = try XCTUnwrap(account.signRoles)
        XCTAssertEqual(maria.roleText(roles), "Locador")
        XCTAssertEqual(joao.roleText(roles), "Locatário e Morador")
        XCTAssertTrue(joao.missingContact)
        XCTAssertEqual(joao.checkNotice, "Confira o nome.")
        var renamed = joao
        renamed.name = "João de Souza"
        XCTAssertNil(renamed.checkNotice)
        XCTAssertEqual(joao.ai?.taxIdNotice?.hasPrefix("O CPF/CNPJ do documento não confere"), true)
        XCTAssertEqual(witness.name, "")
        XCTAssertEqual(witness.signAs, ["witness"])
        XCTAssertTrue(people.allSatisfy(\.requireTaxId))
        XCTAssertEqual(reading.mentioned, [AiMention(name: "Dr. Carlos Lima", reason: "Advogado da locadora, não assina")])
    }

    func testTheChannelFollowsTheManualRules() throws {
        let both = AiSuggestion(name: "Ana", email: "ana@x.test", phone: "5511987654321")
        XCTAssertEqual(try add(both).first?.channel, .whatsapp)
        XCTAssertEqual(try add(both, capabilities(whatsapp: false)).first?.channel, .email)
        var phoneOnly = both
        phoneOnly.email = nil
        XCTAssertEqual(try add(phoneOnly, capabilities(whatsapp: false)).first?.channel, .sms)
        XCTAssertEqual(try add(phoneOnly, capabilities(whatsapp: false, sms: false)).first?.channel, .email)
        var emailOnly = both
        emailOnly.phone = nil
        XCTAssertEqual(try add(emailOnly).first?.channel, .email)
        let accept = try add(both, whatsapp: true)[0]
        XCTAssertEqual(accept.channel, .whatsapp)
        XCTAssertEqual(accept.email, "")
    }

    func testWhoIsAlreadyThereOnlyGetsTheReason() throws {
        let typed = DraftRecipient(name: "ana  SOUZA", email: "ana@x.test")
        let s = AiSuggestion(name: "Ana Souza", email: "ana@x.test", phone: "5511987654321", roles: ["party"], reason: "Contratante", check: ["name", "email"])
        let people = try add(s, to: [typed])
        XCTAssertEqual(people.count, 1)
        XCTAssertEqual(people[0].ai?.reason, "Contratante")
        XCTAssertNil(people[0].checkNotice, "nada que a pessoa digitou pede para conferir")
        var same = people[0]
        same.ai = nil
        XCTAssertEqual(same, typed)
        // O mesmo nome com outro e-mail é outra pessoa; dois que dividem o e-mail também.
        var other = s
        other.email = "outra@x.test"
        XCTAssertEqual(try add(other, to: [typed]).count, 2)
        other = s
        other.name = "Bruno Lima"
        XCTAssertEqual(try add(other, to: [typed]).count, 2)
        // Sem nome no destinatário, vale o celular.
        other = s
        other.email = nil
        XCTAssertEqual(try add(other, to: [DraftRecipient(phone: "(11) 98765-4321")]).count, 1)
    }

    func testYouEnterWithYourOwnData() throws {
        let byName = try add(AiSuggestion(name: me.name.uppercased(), roles: ["contractor"], check: ["name", "roles"]))[0]
        XCTAssertEqual([byName.name, byName.email], [me.name, me.email])
        XCTAssertEqual(byName.channel, .email)
        XCTAssertEqual(byName.checkNotice, "Confira o papel.")
        XCTAssertEqual(try add(AiSuggestion(name: me.name, email: "xara@x.test")).first?.email, "xara@x.test")
    }

    func testTheEnvelopeHoldsFiftyPeople() {
        let full = (0..<AiFill.maxRecipients).map { DraftRecipient(name: "Pessoa \($0)") }
        XCTAssertNil(AiFill.adding(AiSuggestion(name: "Ana"), to: full, me: me, capabilities: capabilities()))
        XCTAssertNotNil(AiFill.adding(AiSuggestion(name: "Pessoa 3"), to: full, me: me, capabilities: capabilities()))
        XCTAssertNil(AiFill.adding(AiMention(name: "Ana", reason: "x"), to: full, capabilities: capabilities()))
        XCTAssertEqual(AiFill.adding(AiMention(name: "Ana", reason: "x"), to: [], capabilities: capabilities())?.first?.name, "Ana")
        XCTAssertEqual(AiFill.omittedTitle(2), "Faltam 2 pessoas que assinam este documento")
    }

    func testTheRolesGoWithTheSendAndTheNotesDoNot() throws {
        var ana = DraftRecipient(name: "Ana", email: "ana@x.test", requireTaxId: false)
        ana.setRole("party", at: 0)
        ana.setRole("other", at: 1)
        XCTAssertEqual(ana.problems(capabilities: capabilities()), ["Escreva o papel de Ana."])
        ana.signAsLabel = " Síndica "
        ana.ai = try add(AiSuggestion(name: "Ana", reason: "Segredo do documento"))[0].ai
        for mode in [SendMode.standard, .whatsapp] {
            let body = String(decoding: EnvelopeDraft(subject: "Contrato", files: [file], recipients: [ana], mode: mode).multipartForm(boundary: "x").finished(), as: UTF8.self)
            XCTAssertTrue(body.contains("name=\"recipients[0][sign_as][]\"\r\n\r\nparty\r\n"))
            XCTAssertTrue(body.contains("name=\"recipients[0][sign_as][]\"\r\n\r\nother\r\n"))
            XCTAssertTrue(body.contains("name=\"recipients[0][sign_as_label]\"\r\n\r\nSíndica\r\n"))
            XCTAssertFalse(body.contains("Segredo"))
        }
        ana.setRole("witness", at: 0)
        XCTAssertTrue(ana.requireTaxId, "testemunha sempre informa o CPF")
        ana.setRole(nil, at: 0)
        XCTAssertEqual(ana.signAs, ["other"])
    }

    func testOnlyDocumentsTheServerAcceptsAreRead() {
        let sheet = UploadFile(filename: "planilha.xlsx", mimeType: "application/octet-stream", data: SampleData.pdf)
        XCTAssertFalse(EnvelopeDraft().canBeRead(capabilities: capabilities()))
        XCTAssertTrue(EnvelopeDraft(files: [file]).canBeRead(capabilities: capabilities()))
        XCTAssertFalse(EnvelopeDraft(files: [file, sheet]).canBeRead(capabilities: capabilities()))
        XCTAssertFalse(EnvelopeDraft(files: [file, file], mode: .whatsapp).canBeRead(capabilities: capabilities()))
        let body = String(decoding: EnvelopeDraft(subject: "Segredo", files: [file]).readingForm(boundary: "x").finished(), as: UTF8.self)
        XCTAssertTrue(body.contains("name=\"files[0]\"; filename=\"Contrato.pdf\""))
        XCTAssertFalse(body.contains("Segredo"))
    }

    func testTheStepsNeverLookReadyBeforeTheAnswer() {
        XCTAssertEqual(AiFill.step(after: 0), 0)
        XCTAssertEqual(AiFill.step(after: 3), 1)
        XCTAssertEqual(AiFill.step(after: 60), AiFill.steps.count - 1)
    }

    func testTheSampleServerReadsAndForgets() async throws {
        let client = APIClient(baseURL: URL(string: "https://app.odsign.com.br")!, transport: MockTransport(store: MockStore(ai: true), latency: 0)) { "ods_exemplo_do_app" }
        let account = try await client.me()
        XCTAssertEqual(account.features?.aiRecipients?.available, true)
        let started = try await client.startAiReading(EnvelopeDraft(files: [file]))
        XCTAssertTrue(started.isReading)
        let done = try await client.aiReading(id: started.id)
        XCTAssertEqual(done.recipients.count, 3)
        try await client.deleteAiReading(id: started.id)
    }
}
