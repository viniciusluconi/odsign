import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif
import XCTest
@testable import ODSignCore

/// Guarda as requisições e devolve uma resposta pronta.
final class RecordingTransport: HTTPTransport, @unchecked Sendable {
    private let lock = NSLock()
    private var _requests: [URLRequest] = []
    let status: Int
    let body: Data
    let headers: [String: String]

    init(status: Int = 200, body: String = "{}", headers: [String: String] = ["Content-Type": "application/json"]) {
        self.status = status
        self.body = Data(body.utf8)
        self.headers = headers
    }

    var requests: [URLRequest] {
        lock.withLock { _requests }
    }

    func send(_ request: URLRequest) async throws -> (Data, HTTPURLResponse) {
        lock.withLock { _requests.append(request) }
        return (body, HTTPURLResponse(url: request.url!, statusCode: status, httpVersion: nil, headerFields: headers)!)
    }
}

struct FailingTransport: HTTPTransport {
    let error: Error

    func send(_ request: URLRequest) async throws -> (Data, HTTPURLResponse) {
        throw error
    }
}

final class APIClientTests: XCTestCase {
    let base = URL(string: "https://app.odsign.com.br")!

    func testRequestsCarryTheDeviceTokenAndTheAppPath() async throws {
        let transport = RecordingTransport(body: #"{"data":{"unseen":0,"unread":2}}"#)
        let client = APIClient(baseURL: base, transport: transport, userAgent: "ODSign-iOS/1.0", token: { "ods_token" })
        let summary = try await client.notificationSummary()
        XCTAssertEqual(summary.unread, 2)
        let request = try XCTUnwrap(transport.requests.first)
        XCTAssertEqual(request.url?.absoluteString, "https://app.odsign.com.br/api/app/notifications/summary")
        XCTAssertEqual(request.value(forHTTPHeaderField: "Authorization"), "Bearer ods_token")
        XCTAssertEqual(request.value(forHTTPHeaderField: "Accept"), "application/json")
        XCTAssertEqual(request.value(forHTTPHeaderField: "User-Agent"), "ODSign-iOS/1.0")
    }

    func testListQueryAndJSONBodies() async throws {
        let transport = RecordingTransport(body: #"{"data":[],"meta":{"page":2,"per_page":20,"total":21,"last_page":2}}"#)
        let client = APIClient(baseURL: base, transport: transport, token: { nil })
        let page = try await client.envelopes(filter: .waiting, search: "locação", page: 2)
        XCTAssertEqual(page.meta.total, 21)
        let url = try XCTUnwrap(transport.requests.first?.url)
        let items = URLComponents(url: url, resolvingAgainstBaseURL: false)?.queryItems ?? []
        XCTAssertEqual(items.first { $0.name == "filter" }?.value, "waiting")
        XCTAssertEqual(items.first { $0.name == "q" }?.value, "locação")
        XCTAssertEqual(items.first { $0.name == "page" }?.value, "2")
        XCTAssertNil(transport.requests.first?.value(forHTTPHeaderField: "Authorization"))

        let exchange = RecordingTransport(status: 201, body: String(decoding: try JSONCoding.encoder().encode(SessionResponse(token: "ods_x", data: SampleData.me)), as: UTF8.self))
        let session = try await APIClient(baseURL: base, transport: exchange, token: { nil }).exchange(code: "c", verifier: "v", device: DeviceUpdate(name: "iPhone", appVersion: "1.0 (1)"))
        XCTAssertEqual(session.token, "ods_x")
        let body = try XCTUnwrap(exchange.requests.first?.httpBody)
        let json = try XCTUnwrap(JSONSerialization.jsonObject(with: body) as? [String: Any])
        XCTAssertEqual(json["code_verifier"] as? String, "v")
        XCTAssertEqual((json["device"] as? [String: Any])?["app_version"] as? String, "1.0 (1)")
        XCTAssertNil((json["device"] as? [String: Any])?["push_token"], "o que é nil não vai")
    }

    func testErrorsAndOffline() async {
        let client = APIClient(baseURL: base, transport: RecordingTransport(status: 422, body: #"{"message":"The given data was invalid.","errors":{"reason":["Informe o motivo."]}}"#), token: { "t" })
        do {
            _ = try await client.void(id: "x", reason: "")
            XCTFail("esperava erro")
        } catch let error as APIError {
            XCTAssertEqual(error.message, "Informe o motivo.")
        } catch {
            XCTFail("erro inesperado: \(error)")
        }
        let offline = APIClient(baseURL: base, transport: FailingTransport(error: URLError(.notConnectedToInternet)), token: { "t" })
        do {
            _ = try await offline.me()
            XCTFail("esperava erro")
        } catch let error as APIError {
            XCTAssertEqual(error, .offline)
        } catch {
            XCTFail("erro inesperado: \(error)")
        }
    }

    /// O pedido que não saiu é falta de rede; a resposta que não chegou é outra coisa: o envelope pode ter saído.
    func testNoAnswerIsNotLackOfConnection() async {
        func failure(_ code: URLError.Code) async -> APIError? {
            let client = APIClient(baseURL: base, transport: FailingTransport(error: URLError(code)), token: { "t" })
            do {
                _ = try await client.createEnvelope(EnvelopeDraft(subject: "Contrato"))
                return nil
            } catch {
                return error as? APIError
            }
        }
        for code in [URLError.Code.timedOut, .networkConnectionLost] {
            let error = await failure(code)
            XCTAssertEqual(error, .noAnswer)
            XCTAssertEqual(error?.sendingMessage.contains("o envelope pode ter saído. Confira em Envelopes"), true)
            XCTAssertEqual(error?.message.contains("Sem conexão"), false)
        }
        for code in [URLError.Code.notConnectedToInternet, .cannotFindHost, .cannotConnectToHost] {
            let error = await failure(code)
            XCTAssertEqual(error, .offline)
            XCTAssertEqual(error?.sendingMessage, APIError.offline.message, "nada saiu do aparelho: o texto do envio é o de sempre")
        }
    }

    /// 413: a recusa vem antes do app, em HTML ou com um texto que não é para a pessoa.
    func testRequestTooLargeSaysWhatToDo() async {
        for body in ["<html><h1>413 Request Entity Too Large</h1></html>", #"{"message":"The POST data is too large."}"#] {
            let client = APIClient(baseURL: base, transport: RecordingTransport(status: 413, body: body), token: { "t" })
            do {
                _ = try await client.createEnvelope(EnvelopeDraft())
                XCTFail("esperava erro")
            } catch {
                XCTAssertEqual((error as? APIError)?.sendingMessage, "Os documentos passam do tamanho aceito num envio. Escolha arquivos menores ou envie menos arquivos por vez.")
            }
        }
    }

    /// O envio espera 3 minutos em qualquer tamanho (o Word pequeno também é convertido); o resto, 30 segundos.
    func testSendsWaitLongerThanTheOtherRequests() async {
        let transport = RecordingTransport(status: 422)
        let client = APIClient(baseURL: base, transport: transport, token: { "t" })
        _ = try? await client.createEnvelope(EnvelopeDraft(files: [UploadFile(filename: "a.docx", mimeType: "", data: Data(count: 10))]))
        _ = try? await client.useTemplate(id: "m1", TemplateUse(recipients: []))
        _ = try? await client.sendDraft(id: "e1")
        _ = try? await client.resend(id: "e1")
        XCTAssertEqual(transport.requests.map(\.timeoutInterval), [180, 180, 180, 30])
    }

    /// A nova tentativa do mesmo envelope leva a mesma chave; mudou alguma coisa, é outro envio.
    func testSendKeyIsTheSameWhileTheEnvelopeDoesNotChange() async {
        var sendKey = SendKey<EnvelopeDraft>()
        let draft = EnvelopeDraft(subject: "Contrato", files: [UploadFile(filename: "a.pdf", mimeType: "application/pdf", data: Data(count: 10))])
        let first = sendKey.key(for: draft)
        XCTAssertEqual(sendKey.key(for: draft), first)
        var other = draft
        other.recipients = [DraftRecipient(name: "Ana")]
        let changed = sendKey.key(for: other)
        XCTAssertNotEqual(changed, first)
        XCTAssertNotEqual(sendKey.key(for: draft), first, "voltou ao que era, mas é outro envio")
        var another = SendKey<EnvelopeDraft>()
        XCTAssertNotEqual(another.key(for: draft), first, "outro envelope igual, outra chave")

        let transport = RecordingTransport(status: 422)
        let client = APIClient(baseURL: base, transport: transport, token: { "t" })
        _ = try? await client.createEnvelope(draft, key: first)
        _ = try? await client.useTemplate(id: "m1", TemplateUse(recipients: []), key: changed)
        _ = try? await client.createEnvelope(draft)
        XCTAssertEqual(transport.requests.map { $0.value(forHTTPHeaderField: "Idempotency-Key") }, [first, changed, nil])
    }

    func testMultipartFormOfANewEnvelope() {
        var draft = EnvelopeDraft(subject: " Contrato ", message: "Olá", signingOrder: true)
        draft.files = [UploadFile(filename: "Contrato \"final\".pdf", mimeType: "application/pdf", data: Data("PDF".utf8))]
        draft.recipients = [
            DraftRecipient(name: "Ana", email: "ana@x.com.br", phone: "(11) 98765-4321", channel: .whatsapp, authMethod: .selfie, requireTaxId: false),
            DraftRecipient(name: "Diego", email: "diego@x.com.br", kind: .cc),
        ]
        let body = String(decoding: draft.multipartForm(boundary: "B").finished(), as: UTF8.self)
        XCTAssertTrue(body.contains("name=\"subject\"\r\n\r\nContrato\r\n"))
        XCTAssertTrue(body.contains("name=\"send\"\r\n\r\n1\r\n"))
        XCTAssertTrue(body.contains("name=\"signing_order\"\r\n\r\n1\r\n"))
        XCTAssertTrue(body.contains("name=\"recipients[0][phone]\"\r\n\r\n+5511987654321\r\n"))
        XCTAssertTrue(body.contains("name=\"recipients[0][auth_method]\"\r\n\r\nselfie\r\n"))
        XCTAssertTrue(body.contains("name=\"recipients[0][require_tax_id]\"\r\n\r\n0\r\n"))
        XCTAssertTrue(body.contains("name=\"recipients[1][type]\"\r\n\r\ncc\r\n"))
        XCTAssertTrue(body.contains("name=\"recipients[1][routing_order]\"\r\n\r\n2\r\n"))
        XCTAssertFalse(body.contains("recipients[1][auth_method]"), "quem só recebe a cópia não tem autenticação")
        XCTAssertTrue(body.contains("filename=\"Contrato %22final%22.pdf\""))
        XCTAssertTrue(body.hasSuffix("--B--\r\n"))
    }

    func testWhatsAppAcceptanceForm() {
        var draft = EnvelopeDraft(subject: "Termo", mode: .whatsapp, requiresDocumentPhoto: true)
        draft.files = [UploadFile(filename: "termo.pdf", mimeType: "application/pdf", data: Data("PDF".utf8))]
        draft.recipients = [DraftRecipient(name: "Ana", email: "ana@x.com.br", phone: "(11) 98765-4321", channel: .email, authMethod: .selfie)]
        XCTAssertTrue(draft.problems(capabilities: SampleData.me.capabilities).isEmpty)
        let body = String(decoding: draft.multipartForm(boundary: "B").finished(), as: UTF8.self)
        XCTAssertTrue(body.contains("name=\"mode\"\r\n\r\nwhatsapp\r\n"))
        XCTAssertTrue(body.contains("name=\"recipients[0][channel]\"\r\n\r\nwhatsapp\r\n"))
        XCTAssertTrue(body.contains("name=\"recipients[0][auth_methods][]\"\r\n\r\nwhatsapp_sign\r\n"))
        XCTAssertTrue(body.contains("name=\"recipients[0][auth_methods][]\"\r\n\r\ndocument\r\n"))
        XCTAssertTrue(body.contains("name=\"recipients[0][phone]\"\r\n\r\n+5511987654321\r\n"))
        XCTAssertFalse(body.contains("recipients[0][email]"), "no aceite via WhatsApp, só o celular")
        XCTAssertFalse(body.contains("recipients[0][auth_method]\""), "a forma vai na lista")

        draft.requiresDocumentPhoto = false
        let cpfOnly = String(decoding: draft.multipartForm(boundary: "B").finished(), as: UTF8.self)
        XCTAssertFalse(cpfOnly.contains("\r\n\r\ndocument\r\n"), "Só o CPF")

        draft.files.append(UploadFile(filename: "outro.pdf", mimeType: "application/pdf", data: Data("PDF".utf8)))
        draft.recipients[0].phone = ""
        let problems = draft.problems(capabilities: SampleData.me.capabilities)
        XCTAssertTrue(problems.contains { $0.contains("um documento por vez") })
        XCTAssertTrue(problems.contains { $0.contains("celular") })
    }

    func testSettingsAndLibraryRequests() async throws {
        let transport = RecordingTransport(body: #"{"data":[],"meta":{"page":1,"per_page":20,"total":0,"last_page":1}}"#)
        let client = APIClient(baseURL: base, transport: transport, token: { "t" })
        _ = try await client.envelopes(scope: .folder(id: 4, name: "Clientes"))
        _ = try await client.templates(search: " contrato ")
        let requests = transport.requests
        XCTAssertEqual(URLComponents(url: try XCTUnwrap(requests[0].url), resolvingAgainstBaseURL: false)?.queryItems?.first { $0.name == "filter" }?.value, "f4")
        XCTAssertEqual(URLComponents(url: try XCTUnwrap(requests[1].url), resolvingAgainstBaseURL: false)?.queryItems?.first { $0.name == "q" }?.value, "contrato")

        // Contato: os campos apagados vão como null (o PUT limpa).
        let body = try JSONCoding.encoder().encode(ContactInput(name: " Ana ", phone: "(11) 98765-4321").body)
        let json = try XCTUnwrap(JSONSerialization.jsonObject(with: body) as? [String: Any])
        XCTAssertEqual(json["name"] as? String, "Ana")
        XCTAssertEqual(json["phone"] as? String, "+5511987654321")
        XCTAssertTrue(json["tax_id"] is NSNull)
        XCTAssertTrue(json.keys.contains("email"))

        // Usar modelo: cada papel com a forma de envio.
        let role = TemplateRole(id: 1, role: "Cliente", type: "signer", name: nil, email: nil, phone: "5511987654321", channel: "whatsapp", authMethod: "link", routingOrder: 1)
        var fill = TemplateFill(role: role, capabilities: SampleData.me.capabilities)
        XCTAssertEqual(fill.channel, .whatsapp)
        XCTAssertEqual(fill.phone, "(11) 98765-4321")
        XCTAssertEqual(fill.problems(capabilities: nil), ["Informe o nome de quem fica como Cliente."])
        fill.name = "Bruno"
        XCTAssertTrue(fill.problems(capabilities: nil).isEmpty)
        XCTAssertEqual(fill.body, TemplateUseRecipient(id: 1, name: "Bruno", email: nil, phone: "+5511987654321", channel: "whatsapp"))
        fill.channel = .email
        XCTAssertEqual(fill.problems(capabilities: nil), ["Informe um e-mail válido para Bruno."])
        // Só o campo da forma de envio aparece: o pedaço que ficou no outro não vai nem trava o envio, e o que está inteiro continua indo.
        fill.email = "bruno@x.test"
        XCTAssertEqual(fill.body.phone, "+5511987654321")
        fill.phone = "(11) 9876"
        XCTAssertTrue(fill.problems(capabilities: nil).isEmpty)
        XCTAssertNil(fill.body.phone)
        fill.channel = .whatsapp
        fill.phone = "(11) 98765-4321"
        XCTAssertEqual(fill.body.email, "bruno@x.test")
        fill.email = "bruno@"
        XCTAssertTrue(fill.problems(capabilities: nil).isEmpty)
        XCTAssertNil(fill.body.email)
    }

    /// O modelo só com o documento, sem papéis, começa com uma pessoa em branco; quem não tem papel vai sem o `id`, que o
    /// servidor leria como o de um papel.
    func testTemplateWithoutRolesAsksWhoReceives() throws {
        let role = TemplateRole(id: 7, role: "Cliente", type: "signer", name: nil, email: nil, phone: nil, channel: "email", authMethod: "link", routingOrder: 1)
        func template(_ roles: [TemplateRole]) -> TemplateDetail {
            TemplateDetail(id: "modelo", name: "Regulamento", description: nil, owner: nil, roles: [], documents: 1, uses: 0, updatedAt: nil, subject: nil, message: nil, signingOrder: false, documentsList: [], recipients: roles)
        }
        XCTAssertEqual(template([role]).fills(capabilities: nil).map(\.body.id), [7])
        var fill = try XCTUnwrap(template([]).fills(capabilities: nil).first)
        XCTAssertEqual(fill.problems(capabilities: nil), ["Informe o nome de quem recebe.", "Informe um e-mail válido para quem recebe."])
        fill.name = "Ana Souza"
        fill.email = "ana@x.test"
        XCTAssertEqual(fill.problems(capabilities: nil), [])
        let json = try XCTUnwrap(JSONSerialization.jsonObject(with: JSONCoding.encoder().encode(fill.body)) as? [String: Any])
        XCTAssertEqual(json["name"] as? String, "Ana Souza")
        XCTAssertNil(json["id"])
    }

    func testMockServerSettingsAndLibrary() async throws {
        let client = APIClient(baseURL: base, transport: MockTransport(), token: { "ods_exemplo_do_app" })
        let me = try await client.me()
        XCTAssertTrue(me.showsWhatsAppSigning)

        // Duas etapas: ativa pelo app autenticador, recebe os códigos, gera novos e desativa com o código atual.
        var profile = try await client.profile()
        XCTAssertFalse(profile.twoFactor.enabled)
        let started = try await client.startTwoFactor(method: TwoFactorSetup.totp)
        XCTAssertNotNil(started.setup?.uri)
        do {
            _ = try await client.confirmTwoFactor(code: "000000")
            XCTFail("código errado")
        } catch let error as APIError {
            XCTAssertEqual(error.errors(for: "code").count, 1)
        }
        let confirmed = try await client.confirmTwoFactor(code: "123456")
        XCTAssertEqual(confirmed.recoveryCodes.count, 8)
        XCTAssertTrue(confirmed.profile.twoFactor.enabled)
        let switched = try await client.startTwoFactor(method: TwoFactorSetup.whatsapp, code: "123456")
        XCTAssertEqual(switched.setup?.isWhatsApp, true)
        let kept = try await client.confirmTwoFactor(code: "654321")
        XCTAssertTrue(kept.recoveryCodes.isEmpty, "trocar a forma mantém os códigos")
        XCTAssertTrue(kept.profile.twoFactor.usesWhatsApp)
        let renewed = try await client.regenerateRecoveryCodes(code: "123456")
        XCTAssertEqual(renewed.recoveryCodes.count, 8)
        profile = try await client.disableTwoFactor(code: "123456").profile
        XCTAssertFalse(profile.twoFactor.enabled)

        // E-mail pelo código.
        let pending = try await client.requestEmailChange(email: "carla@novo.com.br", currentPassword: "segredo")
        XCTAssertEqual(pending.profile.emailChange, "carla@novo.com.br")
        let changed = try await client.confirmEmailChange(code: "123456")
        XCTAssertEqual(changed.profile.email, "carla@novo.com.br")
        XCTAssertNil(changed.profile.emailChange)
        let password = try await client.changePassword(current: "a", password: "segredo1", confirmation: "segredo1")
        XCTAssertEqual(password, "Senha alterada.")

        // Pastas, modelos, contatos e relatórios.
        let folders = try await client.folders()
        let inFolder = try await client.envelopes(scope: EnvelopeScope(folder: folders[0]))
        XCTAssertEqual(inFolder.data.count, folders[0].count)
        let templates = try await client.templates()
        let template = try await client.template(id: templates.data[0].id)
        let fills = template.recipients.map { role -> TemplateUseRecipient in
            var fill = TemplateFill(role: role, capabilities: me.capabilities)
            fill.name = "Pessoa \(role.role)"
            fill.email = "pessoa@exemplo.com.br"
            return fill.body
        }
        let sent = try await client.useTemplate(id: template.id, TemplateUse(recipients: fills))
        XCTAssertEqual(sent.envelopeStatus, .sent)
        let all = try await client.envelopes(filter: .all)
        XCTAssertEqual(all.data.first?.id, sent.id)

        let added = try await client.createContact(ContactInput(name: "Zélia Prado", email: "zelia@exemplo.com.br"))
        XCTAssertEqual(added.message, "Contato adicionado.")
        let edited = try await client.updateContact(id: added.data.id, ContactInput(name: "Zélia Prado", company: "Prado & Filhos"))
        XCTAssertNil(edited.data.email)
        let found = try await client.contacts(search: "zélia")
        XCTAssertEqual(found.data.count, 1)
        _ = try await client.deleteContact(id: added.data.id)
        let gone = try await client.contacts(search: "zélia")
        XCTAssertTrue(gone.data.isEmpty)

        let report = try await client.reports(days: 90)
        XCTAssertEqual(report.days, 90)
        XCTAssertEqual(report.totals.sent, report.series.reduce(0) { $0 + $1.sent })
    }

    func testFilenameFromContentDisposition() {
        XCTAssertEqual(APIClient.filename(from: "attachment; filename=\"Contrato assinado.pdf\""), "Contrato assinado.pdf")
        XCTAssertEqual(APIClient.filename(from: "inline; filename=contrato.pdf; size=3"), "contrato.pdf")
        XCTAssertNil(APIClient.filename(from: "attachment"))
        // Com acentos, o servidor manda também o filename* em UTF-8, que vale no lugar da reserva sem acentos.
        XCTAssertEqual(APIClient.filename(from: "attachment; filename=\"Contrato de Locacao-ODSign.pdf\"; filename*=UTF-8''Contrato%20de%20Loca%C3%A7%C3%A3o-ODSign.pdf"), "Contrato de Locação-ODSign.pdf")
        XCTAssertEqual(APIClient.filename(from: "attachment; filename*=utf-8''Rela%C3%A7%C3%A3o.pdf"), "Relação.pdf")
        XCTAssertEqual(APIClient.filename(from: "attachment; filename=\"contrato.pdf\"; filename*=ISO-8859-1''contrato%E7.pdf"), "contrato.pdf", "só UTF-8; outro conjunto fica com o filename")
    }

    func testMockServerFlow() async throws {
        let client = APIClient(baseURL: base, transport: MockTransport(), token: { "ods_exemplo_do_app" })
        let me = try await client.me()
        XCTAssertEqual(me.user.name, "Carla Dias")
        let home = try await client.home()
        XCTAssertEqual(home.tasks.count, 1)
        let action = try await client.envelopes(filter: .action)
        XCTAssertEqual(action.data.first?.isWaitingForMe, true)
        let mine = try await client.envelopes(filter: .waiting, search: "vértice")
        XCTAssertEqual(mine.data.count, 1)
        let id = try XCTUnwrap(mine.data.first?.id)
        let detail = try await client.envelope(id: id)
        XCTAssertTrue(detail.permissions.void)
        let voided = try await client.void(id: id, reason: "Teste")
        XCTAssertEqual(voided.envelopeStatus, .voided)
        let signing = try await client.signingURL(id: action.data[0].id)
        XCTAssertTrue(signing.absoluteString.contains("/assinar/"))
        let file = try await client.file(envelopeId: id, kind: .original)
        XCTAssertTrue(file.filename.hasSuffix(".pdf"))
        XCTAssertTrue(String(decoding: file.data.prefix(8), as: UTF8.self).hasPrefix("%PDF-1.4"))

        var draft = EnvelopeDraft(subject: "Novo contrato pelo app")
        draft.files = [UploadFile(filename: "a.pdf", mimeType: "application/pdf", data: SampleData.pdf)]
        draft.recipients = [DraftRecipient(name: "Ana", email: "ana@x.com.br")]
        let created = try await client.createEnvelope(draft)
        XCTAssertEqual(created.subject, "Novo contrato pelo app")
        let all = try await client.envelopes(filter: .all)
        XCTAssertEqual(all.data.first?.id, created.id)

        let notifications = try await client.notifications(filter: .unread)
        XCTAssertEqual(notifications.summary.unread, 3)
        let seen = try await client.markNotificationsSeen()
        XCTAssertEqual(seen.unseen, 0)
        let update = try await client.updateNotifications(.read)
        XCTAssertEqual(update.data.unread, 0)
        let message = try await client.requestAccountDeletion(reason: nil)
        XCTAssertTrue(message.contains("15 dias"))
    }

    /// As respostas levam os dados da conta: o cache do sistema não as guarda no aparelho.
    func testAnswersAreNotKeptInTheSystemCache() {
        XCTAssertNil(URLSessionTransport().session.configuration.urlCache)
    }

    /// O rascunho continua no site, para quem pode enviar; os demais envelopes não têm esse caminho.
    func testOnlyADraftContinuesOnTheSite() async throws {
        let client = APIClient(baseURL: base, transport: MockTransport(), token: { "ods_exemplo_do_app" })
        let web = try await client.me().links.web
        let rows = try await client.envelopes(scope: .situation(.all), search: "", page: 1).data
        for row in rows {
            let detail = try await client.envelope(id: row.id)
            XCTAssertEqual(detail.draftAddress(web: web), row.envelopeStatus == .created ? "https://app.odsign.com.br/envelopes/\(row.id)/preparar" : nil, row.subject)
        }
        XCTAssertTrue(rows.contains { $0.envelopeStatus == .created })
    }

    /// As recusas do servidor chegam sem falar em plano; o nome de um arquivo fica como está.
    func testServerMessagesDoNotMentionThePlan() {
        for (site, app) in [
            ("Limite de 5 envelopes por mês do seu plano atingido.", "Limite de 5 envelopes por mês atingido."),
            ("O limite mensal de SMS do seu plano não comporta os convites deste envelope.", "O limite mensal de SMS não comporta os convites deste envelope."),
            ("O limite mensal de mensagens por WhatsApp do plano foi atingido.", "O limite mensal de mensagens por WhatsApp foi atingido."),
            ("Funcionalidade não disponível no seu plano.", "Funcionalidade não disponível para esta conta."),
            ("O documento pessoal de Ana está indisponível: não está incluída no seu plano. Escolha outra.", "O documento pessoal de Ana está indisponível: não está disponível para esta conta. Escolha outra."),
            ("Arquivos do Word fazem parte do plano Business. Veja em Configurações › Plano e cobrança. Por enquanto, envie o documento em PDF.", "Arquivos do Word não estão disponíveis para esta conta. Por enquanto, envie o documento em PDF."),
            ("Não foi possível ler o arquivo Plano de saúde.pdf.", "Não foi possível ler o arquivo Plano de saúde.pdf."),
        ] {
            let body = try! JSONSerialization.data(withJSONObject: ["message": site, "errors": ["envelope": [site]]])
            XCTAssertEqual(APIClient.error(status: 422, data: body).message, app)
            XCTAssertEqual(APIClient.error(status: 403, data: body), .forbidden(app))
        }
    }
}
