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
        // O servidor manda também a assinatura pelo WhatsApp, que é do Aceite e não uma forma do envio padrão.
        XCTAssertEqual(me.capabilities.authMethods.map(\.key).sorted(), (AuthMethod.allCases.map(\.rawValue) + [EnvelopeDraft.whatsappSignMethod]).sorted())
        XCTAssertEqual(me.capabilities.maxFileMb, 25)
        XCTAssertEqual(me.capabilities.maxTotalMb, 30)
        // O endereço de Plano e cobrança é do app do Android; o do iPhone não o lê (23/12/2026). Fora dele, nada de plano.
        XCTAssertFalse(String(decoding: try fixture("me"), as: UTF8.self).lowercased().replacingOccurrences(of: "/configuracoes/plano", with: "").contains("plano"), "o app não fala de plano")
        XCTAssertTrue(me.links.privacy.hasSuffix("/privacidade"))
        // Itens do menu do site na gaveta (16/12/2026).
        let features = try XCTUnwrap(me.features)
        XCTAssertTrue(features.templates.available)
        XCTAssertTrue(features.contacts.isListed)
        XCTAssertNil(features.reports.locked)
        XCTAssertEqual(features.whatsappSigning.code, "not_ready")
        XCTAssertFalse(me.showsWhatsAppSigning, "não ativado na plataforma: o item some")
    }

    func testProfileAndTwoFactorSetup() throws {
        let profile = try decode(DataEnvelope<Profile>.self, "profile").data
        XCTAssertEqual(profile.name, "Carla Dias")
        XCTAssertNil(profile.phone)
        XCTAssertFalse(profile.phoneVerified)
        XCTAssertNil(profile.emailChange)
        XCTAssertFalse(profile.twoFactor.enabled)
        XCTAssertFalse(profile.twoFactor.whatsappAvailable)
        XCTAssertEqual(profile.twoFactor.codesLeft, 0)

        let started = try decode(ProfileResult.self, "two-factor-setup")
        let setup = try XCTUnwrap(started.setup)
        XCTAssertEqual(setup.method, TwoFactorSetup.totp)
        XCTAssertFalse(setup.isWhatsApp)
        XCTAssertEqual(setup.plainSecret, "65TMUFRPYSRRUB4I2F3ABUQ3M3SNHP2Z")
        XCTAssertTrue(setup.uri?.hasPrefix("otpauth://totp/") ?? false)
        XCTAssertEqual(started.profile.email, "carla@empresa.test")
        XCTAssertTrue(started.recoveryCodes.isEmpty)

        // O perfil com os códigos de recuperação e o aviso, no formato do servidor, ida e volta.
        let result = ProfileResult(message: "Ativada.", profile: profile, recoveryCodes: ["AAAA-BBBB"])
        let back = try JSONCoding.decoder().decode(ProfileResult.self, from: JSONCoding.encoder().encode(result))
        XCTAssertEqual(back, result)
        let json = try XCTUnwrap(JSONSerialization.jsonObject(with: JSONCoding.encoder().encode(result)) as? [String: Any])
        XCTAssertEqual((json["data"] as? [String: Any])?["recovery_codes"] as? [String], ["AAAA-BBBB"])
        XCTAssertEqual((json["data"] as? [String: Any])?["name"] as? String, "Carla Dias")
    }

    func testFoldersTemplatesContactsAndReports() throws {
        let folders = try decode(DataEnvelope<[Folder]>.self, "folders").data
        XCTAssertEqual(folders.first?.key, "f1")
        XCTAssertEqual(EnvelopeScope(folder: try XCTUnwrap(folders.first)).key, "f1")
        XCTAssertEqual(EnvelopeScope.situation(.drafts).key, "drafts")

        let templates = try decode(Page<TemplateRow>.self, "templates")
        XCTAssertEqual(templates.data.first?.roles, ["Cliente"])
        XCTAssertNotNil(templates.data.first?.updatedAt)
        let template = try decode(DataEnvelope<TemplateDetail>.self, "template").data
        XCTAssertEqual(template.documentsList.first?.pages, 2)
        XCTAssertFalse(template.signingOrder)
        let role = try XCTUnwrap(template.recipients.first)
        XCTAssertEqual(role.role, "Cliente")
        XCTAssertEqual(role.kind, .signer)
        XCTAssertEqual(role.authentication, .link)
        XCTAssertEqual(template.row.id, templates.data.first?.id)

        let contacts = try decode(Page<Contact>.self, "contacts")
        let contact = try XCTUnwrap(contacts.data.first)
        XCTAssertEqual(contact.name, "Bruno Lima")
        XCTAssertEqual(contact.subtitle, "bruno@cliente.test · +55 11 98765-4321 · Grupo Vértice")
        XCTAssertEqual(ContactInput(contact: contact).phone, "(11) 98765-4321")

        let report = try decode(DataEnvelope<Report>.self, "reports").data
        XCTAssertEqual(report.days, 7)
        XCTAssertEqual(report.series.count, 7)
        XCTAssertEqual(report.totals.sent, 1)
        XCTAssertEqual(report.totals.completionText, "0%")
        XCTAssertEqual(report.totals.averageText, "—")
        XCTAssertNotNil(report.series.first?.day)
    }

    /// Conta nova ou semana parada: os números zerados e "—" nas taxas.
    func testReportWithoutEnvelopes() throws {
        let report = try decode(DataEnvelope<Report>.self, "reports-empty").data
        XCTAssertEqual(report.totals.sent, 0)
        XCTAssertNil(report.totals.completionRate)
        XCTAssertEqual(report.totals.completionText, "—")
        XCTAssertEqual(report.totals.averageText, "—")
        XCTAssertEqual(report.series.count, 7)
    }

    func testReportSaysWhoseEnvelopesTheyAre() {
        XCTAssertEqual(Report.description(isAdmin: true), "Os envelopes da conta criados no período.")
        XCTAssertEqual(Report.description(isAdmin: false), "Os envelopes que você criou no período.")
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
        for (count, offers) in [(0, false), (4, false), (5, true), (10, true)] {
            let some = HomeData(overview: home.overview, tasks: Array(repeating: row, count: count), recent: [])
            XCTAssertEqual(some.offersAllTasks, offers, "\(count) na lista")
        }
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
        // Abaixo da versão mínima, o mesmo código com o `update`.
        XCTAssertEqual(APIClient.error(status: 403, data: try fixture("update-required")), .updateRequired("Esta versão do app ODSign não funciona mais. Atualize o app na App Store para continuar."))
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
