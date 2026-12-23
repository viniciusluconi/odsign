import Foundation
import XCTest
@testable import ODSignCore

/// Telefone (as regras de App\Support\Phone), formatação em português e as regras do novo envelope.
final class DomainTests: XCTestCase {
    func testPhoneNormalizeLikeTheServer() {
        XCTAssertEqual(PhoneNumber.normalize("(11) 98765-4321"), "5511987654321")
        XCTAssertEqual(PhoneNumber.normalize("011 98765-4321"), "5511987654321")
        XCTAssertEqual(PhoneNumber.normalize("+55 11 98765-4321"), "5511987654321")
        XCTAssertEqual(PhoneNumber.normalize("61 3333-4444"), "556133334444")
        XCTAssertEqual(PhoneNumber.normalize("+351 912 345 678"), "351912345678")
        XCTAssertEqual(PhoneNumber.normalize("0044 20 7946 0958"), "442079460958")
        XCTAssertNil(PhoneNumber.normalize("11 8765-43210"), "celular com 9 dígitos começa com 9")
        XCTAssertNil(PhoneNumber.normalize("(10) 98765-4321"), "DDD inválido")
        XCTAssertEqual(PhoneNumber.normalize("01 98765-4321"), "551987654321", "o 0 da frente é a discagem nacional, como no servidor")
        XCTAssertNil(PhoneNumber.normalize("12345"))
        XCTAssertNil(PhoneNumber.normalize(""))
    }

    func testPhoneFormatting() {
        XCTAssertEqual(PhoneNumber.format("5511987654321"), "+55 11 98765-4321")
        XCTAssertEqual(PhoneNumber.format("556133334444"), "+55 61 3333-4444")
        XCTAssertEqual(PhoneNumber.format("351912345678"), "+351912345678")
        XCTAssertEqual(PhoneNumber.typing("1198765"), "(11) 9876-5")
        XCTAssertEqual(PhoneNumber.typing("11987654321"), "(11) 98765-4321")
        XCTAssertEqual(PhoneNumber.typing("+351 91"), "+35191")
        XCTAssertEqual(PhoneNumber.typing("5511987654321"), "(11) 98765-4321", "colou com o 55 na frente")
        XCTAssertEqual(PhoneNumber.typing("55991234567"), "(55) 99123-4567", "55 também é um DDD")
        XCTAssertEqual(PhoneNumber.typing("(55) 99123-45678"), "(55) 99123-4567", "um dígito a mais não troca o número")
        for ddd in 11...99 {
            XCTAssertEqual("55\(ddd)987654321".reduce("") { PhoneNumber.typing($0 + String($1)) }, "(\(ddd)) 98765-4321", "tecla a tecla, com o 55 do país")
        }
        XCTAssertEqual(PhoneNumber.typing("(55) 11 3333-4444"), "(11) 3333-4444", "colou com o código do país entre parênteses")
    }

    /// Os documentos somados cabem num envio: o limite que o servidor informa ou, sem ele, um pouco menos que os 30 MB.
    func testAllFilesTogetherFitOneRequest() throws {
        func capabilities(_ total: String) throws -> Capabilities {
            try JSONCoding.decoder().decode(Capabilities.self, from: Data(#"{"auth_methods":[],"channels":[],"file_types":["pdf"],"max_files":10,"max_file_mb":25\#(total)}"#.utf8))
        }
        func totalProblems(_ sizes: [Int], _ capabilities: Capabilities) -> [String] {
            EnvelopeDraft(files: sizes.map { UploadFile(filename: "foto.pdf", mimeType: "application/pdf", data: Data(count: $0 * 1024 * 1024)) })
                .problems(capabilities: capabilities).filter { $0.contains("somam") }
        }
        let informed = try capabilities(#","max_total_mb":30"#)
        XCTAssertEqual(totalProblems([10, 10, 9], informed), [])
        XCTAssertEqual(totalProblems([8, 8, 8, 8], informed), ["Os documentos somam mais de 30 MB. Envie arquivos menores ou em envelopes separados."])
        let older = try capabilities("")
        XCTAssertEqual(totalProblems([14, 14], older), [])
        XCTAssertEqual(totalProblems([10, 10, 9], older).count, 1)
    }

    /// O celular digitado nunca some em silêncio: o incompleto é avisado e, se chegar a sair, o servidor recusa.
    func testIncompletePhoneIsNotDropped() {
        let contact = ContactInput(name: "Pedro Alves", phone: "98765-4321")
        XCTAssertEqual(contact.problems, ["Confira o celular, com o DDD."])
        XCTAssertEqual(contact.body.phone, "98765-4321")
        XCTAssertNil(ContactInput(name: "Pedro Alves", phone: " ").body.phone)
        var ana = DraftRecipient(name: "Ana", email: "ana@x.test", channel: .email)
        XCTAssertEqual(ana.problems(capabilities: nil), [])
        ana.phone = "98765-4321"
        XCTAssertEqual(ana.problems(capabilities: nil), ["Confira o celular de Ana, com o DDD."])
        ana.channel = .whatsapp
        XCTAssertEqual(ana.problems(capabilities: nil), ["Informe um celular válido com DDD para Ana."])
    }

    /// O nome longo é cortado para o aparelho gravar, com a extensão; o que cabe não muda.
    func testFileNamesFitTheDevice() {
        XCTAssertEqual(FileNames.onDisk("Contrato de locação.pdf"), "Contrato de locação.pdf")
        XCTAssertEqual(FileNames.onDisk("Contrato: obra 1/2.pdf"), "Contrato- obra 1-2.pdf")
        for empty in ["", "  ", "..", ".pdf"] {
            XCTAssertEqual(FileNames.onDisk(empty), "documento.pdf")
        }
        XCTAssertEqual(FileNames.onDisk(".docx"), "documento.docx")
        XCTAssertEqual(FileNames.onDisk(String(repeating: "ã", count: 150) + ".pdf"), String(repeating: "ã", count: 98) + ".pdf")
        XCTAssertEqual(FileNames.onDisk(String(repeating: "a", count: 300)), String(repeating: "a", count: 200))
        XCTAssertEqual(FileNames.onDisk("Aditivo n. 2 ao contrato de locação"), "Aditivo n. 2 ao contrato de locação", "o ponto no meio do nome não é a extensão")
    }

    /// O nome do arquivo e o assunto saem com o acento junto da letra, também quando o arquivo veio com ele separado; o limite do
    /// assunto é contado como no servidor, em que um emoji usa vários caracteres.
    func testTextGoesAsTheServerKeepsAndCounts() throws {
        let separate = "Locação do imóvel".decomposedStringWithCanonicalMapping
        XCTAssertGreaterThan(separate.unicodeScalars.count, 17)
        XCTAssertEqual(PlainText.count(separate), 17)
        let file = UploadFile(filename: separate + ".pdf", mimeType: "application/pdf", data: Data([1]))
        XCTAssertEqual(Array(file.filename.utf8), Array("Locação do imóvel.pdf".utf8))
        let draft = EnvelopeDraft(subject: separate, files: [file], recipients: [DraftRecipient(name: separate, email: "ana@x.test")])
        let body = draft.multipartForm().finished()
        XCTAssertNotNil(body.range(of: Data("filename=\"Locação do imóvel.pdf\"".utf8)))
        XCTAssertNil(body.range(of: Data(separate.utf8)))

        XCTAssertEqual(PlainText.limited(String(repeating: "ção", count: 40).decomposedStringWithCanonicalMapping, to: 100), String(repeating: "ção", count: 33) + "ç")
        let thumbs = { (count: Int) in String(repeating: "\u{1F44D}\u{1F3FD}", count: count) }
        XCTAssertEqual(PlainText.limited(thumbs(60), to: 100), thumbs(50), "cada um vale dois, e nenhum sai pela metade")
        var emojis = draft
        emojis.subject = thumbs(50)
        XCTAssertEqual(emojis.problems(capabilities: nil), [])
        emojis.subject = thumbs(51)
        XCTAssertEqual(emojis.problems(capabilities: nil), ["O assunto pode ter até 100 caracteres."])
        XCTAssertEqual(PlainText.limited("Contrato", to: 100), "Contrato")
    }

    /// A página digitalizada cabe numa A4 a 200 dpi, de pé ou deitada, na mesma proporção.
    func testScannedPageIsReducedToA4At200Dpi() {
        func pixels(_ width: Double, _ height: Double) -> [Double] {
            let size = ScanPage.pixels(width: width, height: height)
            return [size.width, size.height]
        }
        XCTAssertEqual(pixels(2448, 3264), [1654, 2205])
        XCTAssertEqual(pixels(3264, 2448), [2205, 1654], "deitada")
        XCTAssertEqual(pixels(3000, 9000), [780, 2339], "um recibo comprido")
        XCTAssertEqual(pixels(800, 600), [800, 600], "nunca aumenta")
        XCTAssertEqual(pixels(0, 0), [1, 1])
    }

    /// O número guardado volta igual do campo, em qualquer país: nos recentes, no contato e no papel do modelo.
    func testStoredPhoneComesBackTheSameInAnyCountry() {
        let stored = [
            "Argentina": "5491112345678", "Portugal": "351912345678", "Estados Unidos": "14155552671", "Noruega": "4791234567",
            "França": "33912345678", "Dinamarca": "4532123456", "Brasil": "5511987654321", "Brasil, fixo": "556133334444",
        ]
        for (country, digits) in stored {
            XCTAssertEqual(PhoneNumber.normalize(PhoneNumber.editable(digits)), digits, country)
            let recent = DraftRecipient(recent: RecentRecipient(name: "Ana", email: nil, phone: digits, channel: "whatsapp", authMethod: "link"))
            XCTAssertEqual(recent.normalizedPhone, digits, "recente, \(country)")
            let contact = ContactInput(contact: Contact(id: 1, name: "Ana", email: nil, phone: digits, taxId: nil, company: nil))
            XCTAssertEqual(contact.body.phone, "+" + digits, "contato, \(country)")
            XCTAssertEqual(contact.problems, [], "contato, \(country)")
            let role = TemplateRole(id: 1, role: "Cliente", type: "signer", name: "Ana", email: nil, phone: digits, channel: "whatsapp", authMethod: "link", routingOrder: 1)
            XCTAssertEqual(TemplateFill(role: role, capabilities: SampleData.me.capabilities).body.phone, "+" + digits, "papel, \(country)")
        }
        XCTAssertEqual(PhoneNumber.editable("351912345678"), "+351912345678")
        XCTAssertEqual(PhoneNumber.editable("5511987654321"), "(11) 98765-4321")
        XCTAssertEqual(PhoneNumber.editable(nil), "")
    }

    func testEmail() {
        XCTAssertTrue(EmailAddress.isValid("ana@externo.com.br"))
        XCTAssertFalse(EmailAddress.isValid("ana@externo"))
        XCTAssertFalse(EmailAddress.isValid("ana externo@x.com"))
        XCTAssertFalse(EmailAddress.isValid("@x.com"))
    }

    func testRelativeDatesAndExpiry() {
        Formatting.timeZone = TimeZone(identifier: "America/Sao_Paulo")!
        let now = JSONCoding.parseDate("2026-11-13T15:00:00-03:00")!
        XCTAssertEqual(Formatting.relative(now.addingTimeInterval(-30), now: now), "agora")
        XCTAssertEqual(Formatting.relative(now.addingTimeInterval(-5 * 60), now: now), "há 5 min")
        XCTAssertEqual(Formatting.relative(now.addingTimeInterval(-3 * 3600), now: now), "há 3 h")
        XCTAssertEqual(Formatting.relative(now.addingTimeInterval(-20 * 3600), now: now), "ontem")
        XCTAssertEqual(Formatting.relative(now.addingTimeInterval(-3 * 86_400), now: now), "há 3 dias")
        XCTAssertEqual(Formatting.relative(JSONCoding.parseDate("2026-10-01T10:00:00-03:00"), now: now), "01/10/2026")
        XCTAssertEqual(Formatting.dateTime(now), "13/11/2026 às 15:00")
        XCTAssertEqual(Formatting.expiry(now.addingTimeInterval(3600), now: now), "Expira hoje")
        XCTAssertEqual(Formatting.expiry(now.addingTimeInterval(86_400), now: now), "Expira amanhã")
        XCTAssertEqual(Formatting.expiry(now.addingTimeInterval(3 * 86_400), now: now), "Expira em 3 dias")
        XCTAssertEqual(Formatting.expiry(now.addingTimeInterval(-86_400), now: now), "Expirou em 12/11/2026")
        XCTAssertTrue(Formatting.isExpiringSoon(now.addingTimeInterval(2 * 86_400), now: now))
        XCTAssertFalse(Formatting.isExpiringSoon(now.addingTimeInterval(20 * 86_400), now: now))
    }

    func testSizesPagesAndBadges() {
        XCTAssertEqual(Formatting.fileSize(286_720), "280 KB")
        XCTAssertEqual(Formatting.fileSize(1_258_291), "1,2 MB")
        XCTAssertEqual(Formatting.pages(1), "1 página")
        XCTAssertEqual(Formatting.pages(4), "4 páginas")
        XCTAssertNil(Formatting.badge(0))
        XCTAssertEqual(Formatting.badge(150), "99+")
    }

    func testStatusesKeepTheSiteNames() {
        XCTAssertEqual(EnvelopeStatus.delivered.label, "Em curso")
        XCTAssertEqual(EnvelopeStatus.completed.tone, .success)
        XCTAssertEqual(EnvelopeStatus.voided.label, "Anulado")
        XCTAssertTrue(EnvelopeStatus.correct.isInProgress)
        XCTAssertEqual(RecipientStatus.declined.label, "Recusou")
        XCTAssertTrue(RecipientStatus.completed.isDone)
    }

    func testDraftRules() {
        let caps = SampleData.me.capabilities
        var draft = EnvelopeDraft()
        XCTAssertEqual(draft.problems(capabilities: caps).first, "Adicione pelo menos um documento.")

        draft.files = [UploadFile(filename: "Contrato.pdf", mimeType: "application/pdf", data: SampleData.pdf)]
        draft.subject = "Contrato"
        draft.recipients = [DraftRecipient(name: "Ana", channel: .whatsapp, authMethod: .email)]
        let problems = draft.problems(capabilities: caps)
        XCTAssertTrue(problems.contains("Informe um celular válido com DDD para Ana."))
        XCTAssertTrue(problems.contains("O código por e-mail só funciona com o envio por e-mail."))

        draft.recipients = [DraftRecipient(name: "Ana", phone: "(11) 98765-4321", channel: .whatsapp, authMethod: .whatsapp)]
        XCTAssertEqual(draft.problems(capabilities: caps), [])

        draft.recipients = [DraftRecipient(name: "Diego", email: "diego@x.com.br", kind: .cc)]
        XCTAssertEqual(draft.problems(capabilities: caps), ["Adicione pelo menos uma pessoa que assina."])

        var noWhatsApp = caps.channels
        noWhatsApp[1] = CapabilityOption(key: "whatsapp", label: "WhatsApp", available: false, reason: "O envio pelo WhatsApp não está disponível para esta conta.")
        let limited = Capabilities(authMethods: caps.authMethods, channels: noWhatsApp, fileTypes: ["pdf"], maxFiles: 1, maxFileMb: 1)
        draft.recipients = [DraftRecipient(name: "Ana", phone: "(11) 98765-4321", channel: .whatsapp)]
        draft.files.append(UploadFile(filename: "foto.heic", mimeType: "image/heic", data: Data(count: 2 * 1024 * 1024)))
        let more = draft.problems(capabilities: limited)
        XCTAssertTrue(more.contains("O envio pelo WhatsApp não está disponível para esta conta."))
        XCTAssertTrue(more.contains("Envie até 1 documentos por envelope."))
        XCTAssertTrue(more.contains("foto.heic passa de 1 MB."))
        XCTAssertTrue(more.contains { $0.hasPrefix("foto.heic: formato não aceito") })
    }

    func testDocumentsTogetherHaveALimit() {
        let caps = SampleData.me.capabilities
        let file = { (mb: Int) in UploadFile(filename: "contrato.pdf", mimeType: "application/pdf", data: Data(count: mb * 1024 * 1024)) }
        var draft = EnvelopeDraft(subject: "Contrato", files: [file(15), file(15)], recipients: [DraftRecipient(name: "Ana", email: "ana@x.com.br")])
        XCTAssertEqual(draft.problems(capabilities: caps), [])
        draft.files.append(file(1))
        XCTAssertEqual(draft.problems(capabilities: caps), ["Os documentos somam mais de 30 MB. Envie arquivos menores ou em envelopes separados."])
    }

    func testDefaultChannelAndVisibleMethods() {
        func caps(whatsapp: Bool) -> Capabilities {
            Capabilities(
                authMethods: AuthMethod.allCases.map { CapabilityOption(key: $0.rawValue, label: $0.label, available: $0 != .whatsapp && $0 != .selfie, reason: nil) },
                channels: Channel.allCases.map { CapabilityOption(key: $0.rawValue, label: $0.label, available: $0 != .whatsapp || whatsapp, reason: nil) },
                fileTypes: ["pdf"], maxFiles: 10, maxFileMb: 25
            )
        }
        XCTAssertEqual(caps(whatsapp: true).defaultChannel, .whatsapp)
        XCTAssertEqual(caps(whatsapp: false).defaultChannel, .email)
        XCTAssertEqual(DraftRecipient().authMethod, .link)
        XCTAssertEqual(AuthMethod.signature.label, "Assinatura na tela")
        XCTAssertEqual(caps(whatsapp: true).visibleMethods(channel: .whatsapp, selected: .link), [.link, .signature, .sms, .document])
        XCTAssertEqual(caps(whatsapp: true).visibleMethods(channel: .email, selected: .selfie), [.link, .signature, .email, .sms, .document, .selfie])
    }

    func testRecentRecipientFillsTheForm() {
        let recent = RecentRecipient(name: "Ana Souza", email: nil, phone: "5511987654321", channel: "whatsapp", authMethod: "selfie")
        let recipient = DraftRecipient(recent: recent)
        XCTAssertEqual(recipient.phone, "(11) 98765-4321")
        XCTAssertEqual(recipient.normalizedPhone, "5511987654321")
        XCTAssertEqual(recipient.channel, .whatsapp)
        XCTAssertEqual(recipient.authMethod, .selfie)
    }

    /// As sugestões do nome em Preparar: sem acentos, em qualquer ordem, e antes quem começa com o texto.
    func testContactSuggestions() {
        func contact(_ id: Int, _ name: String, email: String? = nil, phone: String? = nil, company: String? = nil) -> Contact {
            Contact(id: id, name: name, email: email, phone: phone, taxId: nil, company: company)
        }
        let book = [contact(1, "Adriana Sá"), contact(2, "Ana  Júlia"), contact(3, "Bruno Ana"), contact(4, "Carlos", email: "ana@x.test", company: "Ana Ltda"), contact(5, "José da Silva")]
        func names(_ text: String) -> [String] { ContactSuggestions.best(book, for: text).map(\.name) }
        XCTAssertEqual(names("ana"), ["Ana  Júlia", "Bruno Ana", "Adriana Sá"], "o e-mail e a empresa de outra pessoa não a trazem")
        XCTAssertEqual(names("silva JOSE"), ["José da Silva"])
        XCTAssertEqual(names("ana julia"), ["Ana  Júlia"])
        XCTAssertEqual(names("a"), [], "a partir de 2 letras")
        XCTAssertEqual(ContactSuggestions.best([book[3]], for: "ana@x").map(\.name), ["Carlos"], "com @, vale o que o servidor achou")
        XCTAssertEqual(ContactSuggestions.best((1...9).map { contact($0, "Ana \($0)") }, for: "ana").count, 5)
    }

    /// O contato escolhido troca a pessoa toda, e a forma de envio segue o que ele tem, como no site.
    func testAChosenContactFillsTheRecipient() {
        func options(_ channels: Channel...) -> Capabilities {
            Capabilities(authMethods: [], channels: Channel.allCases.map { CapabilityOption(key: $0.rawValue, label: $0.label, available: channels.contains($0), reason: nil) }, fileTypes: [], maxFiles: 10, maxFileMb: 25)
        }
        func fill(_ email: String?, _ phone: String?, from channel: Channel, auth: AuthMethod = .link, _ capabilities: Capabilities) -> DraftRecipient {
            var recipient = DraftRecipient(name: "Ma", email: "outra@x.test", phone: "", kind: .viewer, channel: channel, authMethod: auth)
            recipient.fill(with: Contact(id: 1, name: "Marcos", email: email, phone: phone, taxId: nil, company: nil), capabilities: capabilities)
            XCTAssertEqual(recipient.name, "Marcos")
            XCTAssertEqual(recipient.email, email ?? "")
            XCTAssertEqual(recipient.kind, .viewer)
            return recipient
        }
        XCTAssertEqual(fill("m@x.test", "5561998765432", from: .email, options(.email, .whatsapp)).channel, .whatsapp)
        XCTAssertEqual(fill("m@x.test", "5561998765432", from: .email, options(.email, .sms)).channel, .email, "sem o WhatsApp, o padrão é o e-mail")
        XCTAssertEqual(fill(nil, "5561998765432", from: .email, options(.email, .sms)).channel, .sms, "só com celular")
        XCTAssertEqual(fill(nil, "5561998765432", from: .email, options(.email, .sms)).normalizedPhone, "5561998765432")
        XCTAssertEqual(fill("m@x.test", nil, from: .whatsapp, options(.email, .whatsapp)).channel, .email, "sem celular")
        XCTAssertEqual(fill("m@x.test", "5561998765432", from: .email, auth: .email, options(.email, .whatsapp)).channel, .email, "o código por e-mail pede o e-mail")
        XCTAssertEqual(fill(nil, "5561998765432", from: .email, auth: .email, options(.email, .whatsapp)).authMethod, .link)
        XCTAssertEqual(fill(nil, nil, from: .whatsapp, options(.email, .whatsapp)).channel, .whatsapp, "só com o nome, nada muda")
    }

    /// Corrigir no meio do número: o texto que a pessoa digitou não é trocado, e o cursor do iPhone fica no lugar.
    func testFixingTheMiddleOfThePhone() {
        XCTAssertEqual("11987654321".reduce("") { PhoneNumber.typing($0 + String($1), previous: $0) }, "(11) 98765-4321")
        XCTAssertEqual(PhoneNumber.typing("(11) 9865-4321", previous: "(11) 98765-4321"), "(11) 9865-4321", "apagou o 7")
        XCTAssertEqual(PhoneNumber.typing("(11) 98065-4321", previous: "(11) 9865-4321"), "(11) 98065-4321", "digitou o 0 no lugar")
        XCTAssertEqual(PhoneNumber.typing("(11) 987654321", previous: "(11) 98765-4321"), "(11) 987654321", "apagou o traço")
        XCTAssertEqual(PhoneNumber.typing("(11) 987065-4321", previous: "(11) 98765-4321"), "(11) 98765-4321", "a mais no meio não empurra o último")
        XCTAssertEqual(PhoneNumber.typing("(11) 98765-432", previous: "(11) 98765-4321"), "(11) 9876-5432", "no fim, a máscara de sempre")
        XCTAssertEqual(PhoneNumber.typing("5531998765431", previous: "(11) 98765-4321"), "(31) 99876-5431", "colou por cima")
        XCTAssertEqual(PhoneNumber.typing("+351912345671", previous: "(11) 98765-4321"), "+351912345671")
        for ddd in 11...99 where !"\(ddd)".contains("0") {
            XCTAssertEqual("55\(ddd)987654321".reduce("") { PhoneNumber.typing($0 + String($1), previous: $0) }, "(\(ddd)) 98765-4321", "com o 55 do país")
        }
    }

    /// As caixas do código: sem cursor à vista, cada algarismo entra no fim, e colar um código inteiro troca o que havia.
    func testOneTimeCode() {
        func typed(_ input: String, _ previous: String) -> String { OneTimeCode.typed(input, previous: previous, length: 6) }
        XCTAssertEqual(typed("1", ""), "1")
        XCTAssertEqual(typed("1a", "1"), "1")
        XCTAssertEqual(typed("12534", "1234"), "12345", "a tecla caiu no meio")
        XCTAssertEqual(typed("134", "1234"), "123", "apagou no meio")
        XCTAssertEqual(typed("1234567", "123456"), "123456", "a mais, com o código completo")
        XCTAssertEqual(typed("987 654", ""), "987654")
        XCTAssertEqual(typed("123987654", "123"), "987654")
        XCTAssertEqual(typed("654321", "123456"), "654321", "trocou o que estava selecionado")
        XCTAssertEqual(typed("", "123456"), "")
    }
}
