import Foundation
import XCTest
@testable import ODSignCore

/// As respostas reais da API do app (geradas pelo MobileAppFixturesTest do Laravel) decodificam nos modelos do app.
final class DecodingTests: XCTestCase {
    func fixture(_ name: String) throws -> Data {
        let url = try XCTUnwrap(Bundle.module.url(forResource: name, withExtension: "json", subdirectory: "Fixtures"))
        return try Data(contentsOf: url)
    }

    func decode<T: Decodable>(_ type: T.Type, _ name: String) throws -> T {
        try JSONCoding.decoder().decode(T.self, from: fixture(name))
    }

    func testMe() throws {
        let me = try decode(DataEnvelope<Me>.self, "me").data
        XCTAssertEqual(me.user.name, "Carla Dias")
        XCTAssertTrue(me.user.isAdmin)
        XCTAssertTrue(me.user.canSend)
        XCTAssertEqual(me.user.initials, "CD")
        XCTAssertEqual(me.capabilities.channels.map(\.key), ["email", "whatsapp", "sms"])
        XCTAssertTrue(me.capabilities.isAvailable(channel: .email))
        XCTAssertTrue(me.capabilities.isAvailable(method: .link))
        XCTAssertEqual(me.capabilities.authMethods.count, AuthMethod.allCases.count)
        XCTAssertEqual(me.capabilities.maxFileMb, 25)
        // Plano e cobrança só como o endereço do site para o administrador (16/12/2026); fora dele, nada de plano.
        XCTAssertFalse(String(decoding: try fixture("me"), as: UTF8.self).lowercased().replacingOccurrences(of: "/configuracoes/plano", with: "").contains("plano"), "o app não fala de plano")
        XCTAssertTrue(me.links.privacy.hasSuffix("/privacidade"))
    }

    func testEnvelopeListAndHome() throws {
        let page = try decode(Page<EnvelopeRow>.self, "envelopes")
        XCTAssertEqual(page.meta.total, 1)
        XCTAssertFalse(page.meta.hasMore)
        let row = try XCTUnwrap(page.data.first)
        XCTAssertEqual(row.subject, "Contrato de locação")
        XCTAssertEqual(row.envelopeStatus, .sent)
        XCTAssertEqual(row.waitingFor, "Bruno Lima")
        XCTAssertNotNil(row.updatedAt)
        XCTAssertNotNil(row.expiresAt)

        let home = try decode(DataEnvelope<HomeData>.self, "home").data
        XCTAssertEqual(home.overview.waiting, 1)
        XCTAssertEqual(home.recent.first?.id, row.id)
    }

    func testEnvelopeDetail() throws {
        let detail = try decode(DataEnvelope<EnvelopeDetail>.self, "envelope-detail").data
        XCTAssertEqual(detail.envelopeStatus, .sent)
        XCTAssertTrue(detail.signingOrderEnabled)
        XCTAssertTrue(detail.permissions.manage)
        XCTAssertTrue(detail.permissions.void)
        XCTAssertFalse(detail.permissions.sign)
        XCTAssertEqual(detail.files, ["original"])
        XCTAssertEqual(detail.documents.first?.pages, 2)
        XCTAssertEqual(detail.recipients.count, 3)
        XCTAssertEqual(detail.recipients[0].authentication, .signature)
        XCTAssertEqual(detail.recipients[1].requireTaxId, true)
        XCTAssertEqual(detail.recipients[2].kind, .cc)
        XCTAssertEqual(detail.actionableRecipients.count, 2)
        XCTAssertEqual(detail.progress, 0)
    }

    func testNotificationsAuditAndSmallResponses() throws {
        let page = try decode(NotificationPage.self, "notifications")
        XCTAssertEqual(page.summary, NotificationSummary(unseen: 1, unread: 1))
        let signed = try XCTUnwrap(page.data.first { $0.type == "envelope.signed" })
        XCTAssertEqual(signed.symbol, "pencil.line")
        // Nome do site que o app não conhece (o Trash2 do pedido de exclusão): o aviso usa o "i".
        let deletion = AppNotification(id: 9, type: "platform.account_deletion", category: "account", categoryLabel: nil, icon: "Trash2", tone: "neutral", actor: nil, title: "Pedido de exclusão", body: nil, url: nil, read: false, seen: false, createdAt: nil, envelopeId: nil)
        XCTAssertEqual(deletion.symbol, "info.circle")
        XCTAssertEqual(signed.notificationTone, .accent)
        XCTAssertEqual(signed.envelopeId?.count, 36)
        XCTAssertFalse(signed.read)

        let audit = try decode(DataEnvelope<[AuditEvent]>.self, "audit-events").data
        XCTAssertEqual(audit.first?.action, "created")
        XCTAssertNotNil(audit.first?.createdAt)

        XCTAssertEqual(try decode(DataEnvelope<DeviceState>.self, "device").data, DeviceState(pushEnabled: true, pushRegistered: true))
        let recipients = try decode(DataEnvelope<[RecentRecipient]>.self, "recipients").data
        XCTAssertEqual(recipients.first { $0.name == "Ana Souza" }?.subtitle, "ana@externo.test")
        XCTAssertTrue(try decode(MessageResponse.self, "account-deletion").message.contains("15 dias"))
    }

    func testServerErrorsBecomeMessagesForThePerson() throws {
        let validation = APIClient.error(status: 422, data: try fixture("validation-error"))
        XCTAssertEqual(validation.errors(for: "reason").count, 1)
        guard case .validation = validation else { return XCTFail("esperava erro de validação") }

        let notFound = APIClient.error(status: 404, data: try fixture("sign-unavailable"))
        XCTAssertEqual(notFound, .notFound("Não há assinatura sua aguardando neste envelope."))
        XCTAssertEqual(APIClient.error(status: 401, data: Data()), .unauthorized)
        XCTAssertEqual(APIClient.error(status: 403, data: Data(#"{"message":"Suspenso.","code":"inactive"}"#.utf8)), .inactive("Suspenso."))
        XCTAssertEqual(APIClient.error(status: 403, data: Data(#"{"message":"Sem acesso."}"#.utf8)), .forbidden("Sem acesso."))
        if case .server(500, let text) = APIClient.error(status: 500, data: Data("<html>".utf8)) {
            XCTAssertTrue(text.contains("servidor"))
        } else {
            XCTFail("esperava erro do servidor")
        }
    }

    func testDatesWithOffsetAndFractions() {
        XCTAssertNotNil(JSONCoding.parseDate("2026-11-13T23:38:31+00:00"))
        XCTAssertNotNil(JSONCoding.parseDate("2026-11-13T20:38:31-03:00"))
        XCTAssertNotNil(JSONCoding.parseDate("2026-11-13T23:38:31.123456Z"))
        XCTAssertEqual(JSONCoding.parseDate("2026-11-13T23:38:31+00:00"), JSONCoding.parseDate("2026-11-13T20:38:31-03:00"))
        XCTAssertNil(JSONCoding.parseDate("13/11/2026"))
    }
}
