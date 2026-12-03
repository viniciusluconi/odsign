@testable import ODSign
import ODSignCore
import XCTest

/// Estado do app com o servidor falso: sessão, links que abrem uma tela e o arquivo do "Abrir com".
@MainActor
final class AppModelTests: XCTestCase {
    func testDemoSessionStartsSignedIn() async {
        let model = AppModel(mock: true)
        await model.start()
        XCTAssertEqual(model.state, .signedIn)
        XCTAssertEqual(model.me?.user.name, "Carla Dias")
        XCTAssertEqual(model.summary.unread, 3)
    }

    func testUniversalLinkOpensTheEnvelope() async {
        let model = AppModel(mock: true)
        await model.start()
        model.handleOpenURL(URL(string: "https://app.odsign.com.br/envelopes/0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01")!)
        XCTAssertEqual(model.selectedTab, .envelopes)
        XCTAssertEqual(model.envelopesPath.count, 1)

        model.open(.notifications)
        XCTAssertEqual(model.selectedTab, .notifications)
    }

    func testLinkBeforeLoginWaitsForTheSession() {
        let model = AppModel(mock: false)
        model.open(.notifications)
        XCTAssertEqual(model.selectedTab, .home, "sem sessão, o link espera o login")
    }

    func testOpenedFileStartsANewEnvelope() async throws {
        let model = AppModel(mock: true)
        await model.start()
        let url = FileManager.default.temporaryDirectory.appendingPathComponent("Contrato recebido.pdf")
        try SampleData.pdf.write(to: url)
        model.handleOpenURL(url)
        XCTAssertEqual(model.newEnvelope?.file?.filename, "Contrato recebido.pdf")
        XCTAssertEqual(model.newEnvelope?.file?.pages, 1)
    }

    func testSupportPushOpensTheConversationForTheSuperadmin() async {
        let model = AppModel(mock: true)
        await model.start()
        XCTAssertEqual(model.me?.user.superadmin, true, "a demonstração entra como Superadmin")
        model.open(.supportConversation(1))
        XCTAssertEqual(model.selectedTab, .account)
        XCTAssertEqual(model.accountPath.count, 3, "Super Administrador › Atendimento › conversa")

        // Push da conversa que está na tela: sem banner, a conversa recarrega.
        model.visibleSupportConversation = 1
        let tick = model.supportPushTick
        XCTAssertFalse(model.shouldPresent(.supportConversation(1)))
        XCTAssertEqual(model.supportPushTick, tick + 1)
        XCTAssertTrue(model.shouldPresent(.supportConversation(2)))
        XCTAssertTrue(model.shouldPresent(.notifications))
    }

    func testShowEnvelopesKeepsTheFilter() async {
        let model = AppModel(mock: true)
        await model.start()
        model.showEnvelopes(.completed)
        XCTAssertEqual(model.selectedTab, .envelopes)
        XCTAssertEqual(model.envelopesFilter, .completed)
    }

    func testDeletedNotificationsLeaveTheListAtOnce() async {
        let model = AppModel(mock: true)
        await model.start()
        let notifications = NotificationsModel()
        await notifications.load(model)
        XCTAssertEqual(notifications.items.map(\.id), [6, 5, 4, 3, 2, 1])
        await notifications.apply(.delete, ids: [6], model)
        XCTAssertFalse(notifications.items.contains { $0.id == 6 })
        XCTAssertEqual(model.summary.unread, 2)
        // Excluir lidas: saem só as lidas, aqui e no servidor.
        await notifications.apply(.delete, ids: nil, model)
        XCTAssertEqual(notifications.items.map(\.id), [5, 4])
        await notifications.load(model)
        XCTAssertEqual(notifications.items.map(\.id), [5, 4])
    }
}
