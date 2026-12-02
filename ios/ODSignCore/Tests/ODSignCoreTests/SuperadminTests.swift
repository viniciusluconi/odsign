import Foundation
import XCTest
@testable import ODSignCore

/// Uso do mês no Início, a marca de Superadmin no `me` e o painel Super Administrador (fixtures reais do Laravel).
final class SuperadminTests: XCTestCase {
    let base = URL(string: "https://app.odsign.com.br")!

    func fixture(_ name: String) throws -> Data {
        let url = try XCTUnwrap(Bundle.module.url(forResource: name, withExtension: "json", subdirectory: "Fixtures"))
        return try Data(contentsOf: url)
    }

    func decode<T: Decodable>(_ type: T.Type, _ name: String) throws -> T {
        try JSONCoding.decoder().decode(T.self, from: fixture(name))
    }

    func testHomeUsageAndRecent() throws {
        let home = try decode(DataEnvelope<HomeData>.self, "home").data
        XCTAssertEqual(home.usage, HomeUsage(used: 1, limit: 40))
        XCTAssertEqual(home.recent.count, 1)
        XCTAssertFalse(home.usage?.isNear ?? true)

        let old = #"{"data":{"overview":{"action":0,"waiting":0,"expiring":0,"completed":0,"drafts":0},"tasks":[],"recent":[]}}"#
        XCTAssertNil(try JSONCoding.decoder().decode(DataEnvelope<HomeData>.self, from: Data(old.utf8)).data.usage, "servidor antigo, sem usage")
        let null = old.replacingOccurrences(of: #""recent":[]"#, with: #""recent":[],"usage":null"#)
        XCTAssertNil(try JSONCoding.decoder().decode(DataEnvelope<HomeData>.self, from: Data(null.utf8)).data.usage)
    }

    func testUsageThresholds() {
        XCTAssertEqual(HomeUsage(used: 7, limit: 10).isNear, false)
        XCTAssertEqual(HomeUsage(used: 8, limit: 10).isNear, true)
        XCTAssertEqual(HomeUsage(used: 10, limit: 10).isFull, true)
        XCTAssertEqual(HomeUsage(used: 10, limit: 10).isNear, false)
        XCTAssertEqual(HomeUsage(used: 12, limit: 10).ratio, 1)
        XCTAssertEqual(HomeUsage(used: 3, limit: 0).ratio, 0)
        XCTAssertFalse(HomeUsage(used: 3, limit: 0).isFull)
    }

    func testSuperadminFlagInMe() throws {
        XCTAssertFalse(try decode(DataEnvelope<Me>.self, "me").data.user.superadmin)
        let me = try decode(DataEnvelope<Me>.self, "superadmin-me").data
        XCTAssertTrue(me.user.superadmin)
        XCTAssertEqual(me.user.name, "Ana Suporte")
        // Servidor antigo, sem o campo: vale false.
        let text = String(decoding: try fixture("superadmin-me"), as: UTF8.self).replacingOccurrences(of: #""superadmin": true"#, with: #""other": 1"#)
        XCTAssertFalse(try JSONCoding.decoder().decode(DataEnvelope<Me>.self, from: Data(text.utf8)).data.user.superadmin)
    }

    func testSummaryAndHealth() throws {
        let summary = try decode(DataEnvelope<SuperadminSummary>.self, "superadmin-summary").data
        XCTAssertEqual(summary.kpis.map(\.key), ["paying", "trials", "signups"])
        XCTAssertEqual(summary.kpis.last?.value, 2)
        XCTAssertEqual(summary.attention.first?.attentionTone, .warning)
        XCTAssertNil(summary.attention.first?.detail)
        XCTAssertEqual(summary.totals.accounts, 2)
        XCTAssertEqual(summary.totals.signupsToday, 2)

        let health = try decode(DataEnvelope<ServerHealth>.self, "superadmin-health").data
        XCTAssertEqual(health.cpu?.percentText, "4,9%")
        XCTAssertEqual(health.cpu?.detail, "4 núcleos")
        XCTAssertEqual(health.memory?.detail, "6,9 de 15,6 GB")
        XCTAssertEqual(health.disk?.detail, "39,6 de 192,7 GB")
        XCTAssertEqual(health.disk?.tone, .accent)
        XCTAssertEqual(health.failedJobs, 0)
        XCTAssertEqual(ServerResource(percent: 85).tone, .warning)
        XCTAssertEqual(ServerResource(percent: 95).tone, .danger)
        XCTAssertEqual(ServerResource(percent: nil).percentText, "—")
    }

    func testAccountsAndUsers() throws {
        let accounts = try decode(SuperadminPage<SuperadminAccount>.self, "superadmin-accounts")
        XCTAssertEqual(accounts.data.count, 2)
        XCTAssertEqual(accounts.meta.total, 2)
        XCTAssertFalse(accounts.meta.hasMore)
        XCTAssertEqual(accounts.data[1].situationLabel, "Ativa")
        XCTAssertEqual(accounts.data[1].situationTone, .success)
        XCTAssertNil(accounts.data[1].users)

        let account = try decode(DataEnvelope<SuperadminAccount>.self, "superadmin-account").data
        XCTAssertEqual(account.users?.first?.name, "Maria Souza")
        XCTAssertEqual(account.webURL?.absoluteString, "https://app.odsign.com.br/superadmin/contas/2")
        XCTAssertNotNil(account.lastActivityAt)
        XCTAssertFalse(account.isSuspended)

        let suspended = try decode(SuperadminUpdate<SuperadminAccount>.self, "superadmin-account-status")
        XCTAssertTrue(suspended.data.isSuspended)
        XCTAssertEqual(suspended.data.situationTone, .danger)
        XCTAssertEqual(suspended.message, "Conta suspensa.")

        let users = try decode(SuperadminPage<SuperadminUser>.self, "superadmin-users")
        XCTAssertEqual(users.data.first?.account?.name, "Imobiliária Exemplo")
        XCTAssertEqual(users.data.first?.statusLabel, "Ativo")
        let user = try decode(DataEnvelope<SuperadminUser>.self, "superadmin-user").data
        XCTAssertEqual(user.devices, 0)
        XCTAssertEqual(user.envelopesSent, 0)
        XCTAssertFalse(user.isBlocked)
        XCTAssertNotNil(user.webURL)
    }

    func testSupportConversations() throws {
        let list = try decode(SupportConversationList.self, "superadmin-conversations")
        XCTAssertEqual(list.counts, SupportCounts(waiting: 1, mine: 0, unread: 1))
        XCTAssertFalse(list.more)
        let row = try XCTUnwrap(list.conversations.first)
        XCTAssertEqual(row.title, "Maria Souza")
        XCTAssertTrue(row.isWithTeam)
        XCTAssertEqual(row.modeLabel, "Aguardando a equipe")
        XCTAssertFalse(row.windowOpen)
        XCTAssertEqual(SupportQueue.waiting.count(in: list.counts), 1)
        XCTAssertNil(SupportQueue.all.count(in: list.counts))

        let thread = try decode(SupportThread.self, "superadmin-conversation")
        XCTAssertEqual(thread.conversation.user?.email, "maria@exemplo.test")
        XCTAssertEqual(thread.items.first?.itemKind, .received)
        XCTAssertEqual(thread.items.first?.displayText, "Olá, preciso de ajuda com um envelope.")
        XCTAssertFalse(thread.hasMore)

        let items = #"[{"key":"out-2","kind":"out","at":"2026-12-02T20:12:25+00:00","text":null,"source":"team","label":"Ana","type_label":"Imagem","status":"failed","status_label":"Falhou","error":"Fora da janela"},{"key":"ev-3","kind":"event","at":null,"text":"Ana assumiu a conversa","action":"whatsapp_takeover"}]"#
        let decoded = try JSONCoding.decoder().decode([SupportItem].self, from: Data(items.utf8))
        XCTAssertEqual(decoded[0].itemKind, .sent)
        XCTAssertEqual(decoded[0].displayText, "[Imagem]")
        XCTAssertTrue(decoded[0].failed)
        XCTAssertEqual(decoded[1].itemKind, .event)
    }

    func testRequestsGoToTheSuperadminRoutes() async throws {
        let transport = RecordingTransport(body: String(decoding: try fixture("superadmin-accounts"), as: UTF8.self))
        let client = APIClient(baseURL: base, transport: transport, token: { "ods_token" })
        _ = try await client.superadminAccounts(filter: .suspended, search: "  exemplo ", page: 2)
        let list = try XCTUnwrap(transport.requests.first?.url)
        XCTAssertEqual(list.path, "/api/app/superadmin/accounts")
        let items = URLComponents(url: list, resolvingAgainstBaseURL: false)?.queryItems ?? []
        XCTAssertEqual(items.first { $0.name == "view" }?.value, "suspended")
        XCTAssertEqual(items.first { $0.name == "page" }?.value, "2")
        XCTAssertEqual(items.first { $0.name == "q" }?.value, "exemplo")

        let status = RecordingTransport(body: String(decoding: try fixture("superadmin-account-status"), as: UTF8.self))
        let statusClient = APIClient(baseURL: base, transport: status, token: { "ods_token" })
        let result = try await statusClient.setSuperadminAccountSuspended(id: 2, suspended: true)
        XCTAssertEqual(result.message, "Conta suspensa.")
        let request = try XCTUnwrap(status.requests.first)
        XCTAssertEqual(request.httpMethod, "POST")
        XCTAssertEqual(request.url?.path, "/api/app/superadmin/accounts/2/status")
        XCTAssertEqual(String(decoding: request.httpBody ?? Data(), as: UTF8.self), #"{"status":"suspended"}"#)

        let support = RecordingTransport(body: String(decoding: try fixture("superadmin-conversations"), as: UTF8.self))
        _ = try await APIClient(baseURL: base, transport: support, token: { "ods_token" }).supportConversations(queue: .unread)
        XCTAssertEqual(support.requests.first?.url?.query, "fila=nao-lidas")
    }

    func testSupportMediaAndDelivery() throws {
        let items = #"[{"key":"in-12","kind":"in","at":"2026-12-02T20:12:25+00:00","text":null,"type":"audio","media":{"type":"audio","mime":"audio/ogg","name":null,"size":"5120","voice":true,"url":"https://app.odsign.com.br/superadmin/x","error":null}},{"key":"in-13","kind":"in","at":null,"text":"Foto","media":{"type":"image","url":null,"error":"A Meta só guarda os arquivos recebidos por 7 dias."}},{"key":"in-14","kind":"in","at":null,"text":null,"media":{"type":"location","url":"https://www.google.com/maps/search/?api=1&query=1,2"}},{"key":"out-5","kind":"out","at":null,"text":"Oi","status":"read","media":"estranho"}]"#
        let decoded = try JSONCoding.decoder().decode([SupportItem].self, from: Data(items.utf8))
        let voice = try XCTUnwrap(decoded[0].media)
        XCTAssertEqual(voice.kind, .audio)
        XCTAssertTrue(voice.voice)
        XCTAssertEqual(voice.size, 5120)
        XCTAssertTrue(voice.isAvailable)
        XCTAssertEqual(voice.displayName, "Mensagem de voz")
        XCTAssertNil(decoded[0].caption)
        XCTAssertFalse(decoded[1].media?.isAvailable ?? true)
        XCTAssertEqual(decoded[1].caption, "Foto")
        XCTAssertNotNil(decoded[2].media?.locationURL)
        XCTAssertNil(decoded[3].media, "media em formato inesperado fica de fora")
        XCTAssertEqual(decoded[3].delivery, .read)
        XCTAssertEqual(SupportItem(key: "out-1", kind: "out", at: nil, text: nil, status: "accepted").delivery, .pending)
        XCTAssertEqual(SupportItem(key: "out-2", kind: "out", at: nil, text: nil, status: nil).delivery, .pending)
        XCTAssertEqual(SupportItem(key: "out-3", kind: "out", at: nil, text: nil, status: "failed").delivery, .failed)
    }

    func testChatDayLabels() {
        let now = Date(timeIntervalSince1970: 1_796_242_345) // 02/12/2026 à tarde
        XCTAssertEqual(Formatting.chatDay(now, now: now), "Hoje")
        XCTAssertEqual(Formatting.chatDay(now.addingTimeInterval(-86_400), now: now), "Ontem")
        XCTAssertEqual(Formatting.chatDay(now.addingTimeInterval(-20 * 86_400), now: now), Formatting.date(now.addingTimeInterval(-20 * 86_400)))
        XCTAssertEqual(Formatting.duration(7.9), "0:07")
        XCTAssertEqual(Formatting.duration(92), "1:32")
        XCTAssertEqual(Formatting.dayKey(now).count, 10)
    }

    func testVoiceUploadIsMultipart() async throws {
        let transport = RecordingTransport(body: String(decoding: try fixture("superadmin-conversation"), as: UTF8.self))
        let client = APIClient(baseURL: base, transport: transport, token: { "ods_token" })
        _ = try await client.sendSupportMedia(conversationId: 1, file: Data("AAC".utf8), filename: "mensagem-de-voz.m4a", mimeType: "audio/mp4")
        let request = try XCTUnwrap(transport.requests.first)
        XCTAssertEqual(request.url?.path, "/api/app/superadmin/support/conversations/1/media")
        XCTAssertTrue(request.value(forHTTPHeaderField: "Content-Type")?.hasPrefix("multipart/form-data; boundary=") ?? false)
        let body = String(decoding: request.httpBody ?? Data(), as: UTF8.self)
        XCTAssertTrue(body.contains("name=\"file\"; filename=\"mensagem-de-voz.m4a\"\r\nContent-Type: audio/mp4"))
        XCTAssertFalse(body.contains("name=\"caption\""))

        let file = RecordingTransport(body: "OggS", headers: ["Content-Type": "audio/ogg; codecs=opus", "Content-Disposition": "inline; filename=\"audio.ogg\""])
        let downloaded = try await APIClient(baseURL: base, transport: file, token: { "ods_token" }).supportFile(conversationId: 1, key: "in-12")
        XCTAssertEqual(file.requests.first?.url?.path, "/api/app/superadmin/support/conversations/1/files/in-12")
        XCTAssertEqual(downloaded.filename, "audio.ogg")
        XCTAssertEqual(downloaded.mimeType, "audio/ogg")
    }

    func testValidationMessageFromSupport() {
        let error = APIClient.error(status: 422, data: Data(#"{"message":"Fora da janela.","errors":{"text":["A janela de 24 horas está fechada."]}}"#.utf8))
        XCTAssertEqual(error.message, "A janela de 24 horas está fechada.")
    }

    func testMockPanel() async throws {
        let common = APIClient(baseURL: base, transport: MockTransport(), token: { "ods_exemplo_do_app" })
        let commonMe = try await common.me()
        XCTAssertFalse(commonMe.user.superadmin)
        do {
            _ = try await common.superadminSummary()
            XCTFail("a conta comum não abre o painel")
        } catch let error as APIError {
            XCTAssertEqual(error, .forbidden("Esta área é só do Super Administrador."))
        }
        let home = try await common.home()
        XCTAssertEqual(home.usage, HomeUsage(used: 3, limit: 10))
        XCTAssertLessThanOrEqual(home.recent.count, 5)

        let client = APIClient(baseURL: base, transport: MockTransport(store: MockStore(superadmin: true)), token: { "ods_exemplo_do_app" })
        let me = try await client.me()
        XCTAssertTrue(me.user.superadmin)
        let summary = try await client.superadminSummary()
        XCTAssertFalse(summary.kpis.isEmpty)
        let health = try await client.superadminHealth()
        XCTAssertNotNil(health.memory?.detail)

        let suspended = try await client.superadminAccounts(filter: .suspended)
        XCTAssertEqual(suspended.data.map(\.name), ["Café Brasília"])
        let reactivated = try await client.setSuperadminAccountSuspended(id: 6, suspended: false)
        XCTAssertFalse(reactivated.data.isSuspended)
        do {
            _ = try await client.setSuperadminAccountSuspended(id: SampleData.me.account.id ?? 0, suspended: true)
            XCTFail("não suspende a própria conta")
        } catch let error as APIError {
            XCTAssertEqual(error.message, "Você não pode suspender a sua própria conta.")
        }

        let users = try await client.superadminUsers(search: "marina")
        let marina = try XCTUnwrap(users.data.first)
        let blocked = try await client.setSuperadminUserBlocked(id: marina.id, blocked: true)
        XCTAssertTrue(blocked.data.isBlocked)
        XCTAssertEqual(blocked.data.devices, 0)
        let link = try await client.sendSuperadminPasswordLink(userId: marina.id)
        XCTAssertTrue(link.contains(marina.email))

        let queue = try await client.supportConversations(queue: .waiting)
        let waiting = try XCTUnwrap(queue.conversations.first)
        let taken = try await client.takeSupportConversation(id: waiting.id)
        XCTAssertEqual(taken.conversation.assignee?.id, me.user.id)
        let replied = try await client.sendSupportMessage(conversationId: waiting.id, text: "Vou verificar agora.")
        XCTAssertEqual(replied.items.last?.displayText, "Vou verificar agora.")
        let released = try await client.releaseSupportConversation(id: waiting.id)
        XCTAssertFalse(released.conversation.isWithTeam)
        do {
            _ = try await client.sendSupportMessage(conversationId: 3, text: "Oi")
            XCTFail("fora da janela de 24 h")
        } catch let error as APIError {
            XCTAssertTrue(error.message.contains("24 horas"))
        }
    }
}
