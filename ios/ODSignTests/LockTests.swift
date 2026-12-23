@testable import ODSign
import XCTest

/// O bloqueio pela biometria fica numa janela acima de tudo o que o app apresenta.
@MainActor
final class LockTests: XCTestCase {
    private func signedIn() async -> AppModel {
        let app = AppModel(mock: true)
        await app.start()
        return app
    }

    func testLockIsAboveWhateverTheAppPresents() async {
        let app = await signedIn()
        app.startNewEnvelope()
        XCTAssertFalse(app.lockWindow.isVisible)
        app.isLocked = true
        XCTAssertTrue(app.lockWindow.isVisible)
        XCTAssertNotNil(app.newEnvelope, "o que estava aberto continua embaixo")
        app.isLocked = false
        XCTAssertFalse(app.lockWindow.isVisible)
        app.isLocked = true
        await app.signOut()
        XCTAssertFalse(app.lockWindow.isVisible, "sem conta, não há o que esconder")
    }

    /// Ao sair do app, a miniatura dos apps recentes fica coberta, só com o bloqueio ligado; voltar logo tira a capa.
    func testAppSwitcherIsCoveredWithTheLockOn() async {
        let app = await signedIn()
        app.lockEnabled = false
        app.coverForAppSwitcher()
        XCTAssertFalse(app.lockWindow.isVisible)
        app.lockEnabled = true
        defer { app.lockEnabled = false }
        app.coverForAppSwitcher()
        app.scenePhaseChanged(.background)
        XCTAssertTrue(app.lockWindow.isVisible)
        app.scenePhaseChanged(.active)
        XCTAssertFalse(app.isLocked)
        XCTAssertFalse(app.lockWindow.isVisible)
    }
}
