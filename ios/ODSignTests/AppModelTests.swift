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

    func testShowEnvelopesKeepsTheFilter() async {
        let model = AppModel(mock: true)
        await model.start()
        model.showEnvelopes(.completed)
        XCTAssertEqual(model.selectedTab, .envelopes)
        XCTAssertEqual(model.envelopesFilter, .completed)
    }
}
