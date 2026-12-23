@testable import ODSign
import ODSignCore
import XCTest

/// App abaixo da versão mínima, com ou sem conta no aparelho: a tela é a de atualizar, e a sessão continua guardada.
@MainActor
final class UpdateTests: XCTestCase {
    private let refused = #"{"message":"Atualize o app na App Store.","code":"inactive","update":true}"#

    override func setUp() async throws {
        UserDefaults.standard.set(true, forKey: AppModel.installedKey)
    }

    override func tearDown() async throws {
        KeychainStore().delete()
    }

    func testOldAppKeepsTheSession() async {
        KeychainStore().save("ods_teste")
        let server = TestServer()
        server.answer("GET me", 403, refused)
        let app = AppModel(mock: false, transport: server)
        await app.start()
        XCTAssertEqual(app.state, .updateRequired("Atualize o app na App Store."))
        XCTAssertNil(app.toast, "a tela já diz o que fazer")
        await app.retryInactive()
        XCTAssertEqual(app.state, .updateRequired("Atualize o app na App Store."))
        XCTAssertEqual(KeychainStore().read(), "ods_teste")
        server.clearAnswers()
        await app.retryInactive()
        XCTAssertEqual(app.state, .signedIn)
    }

    func testOldAppCannotSignIn() async {
        KeychainStore().delete()
        let server = TestServer()
        server.answer("GET auth/options", 403, refused)
        let app = AppModel(mock: false, transport: server)
        await app.start()
        XCTAssertEqual(app.state, .signedOut)
        await app.loadAuthOptions()
        XCTAssertEqual(app.state, .updateRequired("Atualize o app na App Store."))
        await app.retryInactive()
        XCTAssertEqual(app.state, .updateRequired("Atualize o app na App Store."))
        server.clearAnswers()
        await app.retryInactive()
        XCTAssertEqual(app.state, .signedOut)
    }
}
