@testable import ODSign
import ODSignCore
import XCTest

/// Estado do app com o servidor falso: sessão, a gaveta e as telas empilhadas, links que abrem uma tela e o arquivo do
/// "Abrir com".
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
        model.isDrawerOpen = true
        model.handleOpenURL(URL(string: "https://app.odsign.com.br/envelopes/0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01")!)
        XCTAssertEqual(model.destination, .envelopes, "Voltar leva à lista de envelopes")
        XCTAssertEqual(model.path, [.envelope("0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01")])
        XCTAssertFalse(model.isDrawerOpen)

        model.open(.notifications)
        XCTAssertEqual(model.path, [.notifications])
    }

    func testLinkBeforeLoginWaitsForTheSession() {
        let model = AppModel(mock: false)
        model.open(.notifications)
        XCTAssertTrue(model.path.isEmpty, "sem sessão, o link espera o login")
        XCTAssertEqual(model.destination, .home)
    }

    func testDrawerChoicesCloseTheDrawerAndClearTheStack() async {
        let model = AppModel(mock: true)
        await model.start()
        model.push(.envelope("0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01"))
        model.push(.audit("0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01"))
        model.push(.audit("0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01"))
        XCTAssertEqual(model.path.count, 2, "a mesma tela não empilha duas vezes seguidas")
        model.goBack()
        XCTAssertEqual(model.path.count, 1)

        model.isDrawerOpen = true
        model.navigate(to: .home)
        XCTAssertFalse(model.isDrawerOpen)
        XCTAssertTrue(model.path.isEmpty)

        model.openSettings(.security)
        XCTAssertEqual(model.destination, .settings)
        XCTAssertEqual(model.path, [.settings(.security)])
    }

    func testOpenedFileStartsANewEnvelope() async throws {
        let model = AppModel(mock: true)
        await model.start()
        let url = FileManager.default.temporaryDirectory.appendingPathComponent("Contrato recebido.pdf")
        try SampleData.pdf.write(to: url)
        model.handleOpenURL(url)
        XCTAssertEqual(model.newEnvelope?.files.first?.filename, "Contrato recebido.pdf")
        XCTAssertEqual(model.newEnvelope?.files.first?.pages, 1)
    }

    func testShowEnvelopesKeepsTheFilter() async {
        let model = AppModel(mock: true)
        await model.start()
        model.isDrawerOpen = true
        model.showEnvelopes(.completed)
        XCTAssertEqual(model.destination, .envelopes)
        XCTAssertEqual(model.envelopesScope, .situation(.completed))
        XCTAssertFalse(model.isDrawerOpen)

        let folder = Folder(id: 2, name: "Obras", count: 1)
        model.showFolder(folder)
        XCTAssertEqual(model.envelopesScope.key, "f2")
        XCTAssertEqual(model.destination, .envelopes)
    }

    /// A escolha na gaveta só troca a página quando ela termina de fechar (nunca no meio da animação).
    func testDrawerChoiceWaitsForTheDrawerToClose() async {
        let model = AppModel(mock: true)
        await model.start()
        model.isDrawerOpen = true
        model.fromDrawer { model.navigate(to: .reports) }
        XCTAssertFalse(model.isDrawerOpen, "a gaveta começa a fechar")
        XCTAssertEqual(model.destination, .home, "a página ainda não trocou")
        model.drawerDidClose()
        XCTAssertEqual(model.destination, .reports)

        // Aberta de novo antes de terminar de fechar: a escolha anterior não vale mais.
        model.isDrawerOpen = true
        model.fromDrawer { model.navigate(to: .contacts) }
        model.isDrawerOpen = true
        model.isDrawerOpen = false
        model.drawerDidClose()
        XCTAssertEqual(model.destination, .reports)

        // Com a gaveta fechada, a escolha vale na hora.
        model.fromDrawer { model.navigate(to: .templates) }
        XCTAssertEqual(model.destination, .templates)
    }

    func testHomeFeedsTheDrawer() async {
        let model = AppModel(mock: true)
        await model.start()
        await model.loadHome()
        XCTAssertNotNil(model.home)
        XCTAssertEqual(model.home?.overview.drafts, 1, "o número de Rascunhos da gaveta")
        XCTAssertNil(model.homeError)
        await model.loadFolders()
        XCTAssertEqual(model.folders.map(\.name), ["Clientes", "Obras"], "as pastas da gaveta")
        XCTAssertTrue(model.me?.showsWhatsAppSigning ?? false)
    }

    /// O que a conta não tem leva o cadeado e o motivo, sem falar em plano (regra 3.1.3 da App Store).
    func testWhatTheAccountDoesNotHaveIsExplainedWithoutThePlan() async {
        let model = AppModel(mock: true)
        await model.start()
        model.explainLocked("Modelos")
        XCTAssertEqual(model.toast?.message, "Modelos: não disponível para esta conta.")
        XCTAssertNil(model.dialog)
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
