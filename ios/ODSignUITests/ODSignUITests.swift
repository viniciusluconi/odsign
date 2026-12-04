import XCTest

/// Percorre o app com os dados de exemplo (-ODSignMock) e guarda as capturas de cada tela (as da App Store saem daqui:
/// iPhone 17 Pro Max para 6,9" e iPhone 17 Pro para 6,3"; ver .github/workflows/ios.yml).
final class ODSignUITests: XCTestCase {
    override func setUp() {
        continueAfterFailure = false
    }

    private func launch() -> XCUIApplication {
        let app = XCUIApplication()
        app.launchArguments += ["-ODSignMock", "-ODSignScreenshots", "-AppleLanguages", "(pt-BR)", "-AppleLocale", "pt_BR"]
        app.launch()
        return app
    }

    private func element(_ app: XCUIApplication, containing text: String) -> XCUIElement {
        app.descendants(matching: .any).matching(NSPredicate(format: "label CONTAINS %@", text)).firstMatch
    }

    /// Item da barra de navegação de baixo do M3 (desenhada pelo app, no lugar da barra de abas do iOS).
    private func tab(_ app: XCUIApplication, _ identifier: String) -> XCUIElement {
        let item = app.buttons[identifier]
        XCTAssertTrue(item.waitForExistence(timeout: 5), "item \(identifier) da barra de navegação")
        return item
    }

    private func capture(_ app: XCUIApplication, _ name: String) {
        let attachment = XCTAttachment(screenshot: app.screenshot())
        attachment.name = name
        attachment.lifetime = .keepAlways
        add(attachment)
    }

    func testMainScreensWithSampleData() {
        let app = launch()
        XCTAssertTrue(element(app, containing: "Olá, Carla").waitForExistence(timeout: 15))
        XCTAssertTrue(element(app, containing: "Aguardando a sua assinatura").waitForExistence(timeout: 5))
        capture(app, "01-inicio")

        tab(app, "tab-envelopes").tap()
        let envelope = element(app, containing: "Grupo Vértice")
        XCTAssertTrue(envelope.waitForExistence(timeout: 5))
        capture(app, "02-envelopes")

        envelope.tap()
        XCTAssertTrue(element(app, containing: "Destinatários").waitForExistence(timeout: 5))
        capture(app, "03-envelope")

        tab(app, "tab-notifications").tap()
        XCTAssertTrue(element(app, containing: "Bruno Lima assinou").waitForExistence(timeout: 5))
        capture(app, "04-notificacoes")

        tab(app, "tab-send").tap()
        XCTAssertTrue(app.navigationBars["Enviar documento"].waitForExistence(timeout: 5))
        capture(app, "05-enviar")
    }

    func testSignNowOpensTheSigningPage() {
        let app = launch()
        let task = element(app, containing: "Aditivo contratual")
        XCTAssertTrue(task.waitForExistence(timeout: 15))
        task.tap()
        let sign = app.buttons["sign-now"]
        XCTAssertTrue(sign.waitForExistence(timeout: 5))
    }

    func testAccountHasDeletionAndNoPlans() {
        let app = launch()
        tab(app, "tab-account").tap()
        XCTAssertTrue(element(app, containing: "Segurança").waitForExistence(timeout: 5))
        // O item fica no fim da lista: a lista só cria as linhas visíveis.
        let deletion = element(app, containing: "Excluir minha conta")
        for _ in 0..<4 where !deletion.exists {
            app.swipeUp()
        }
        XCTAssertTrue(deletion.waitForExistence(timeout: 5))
        XCTAssertFalse(element(app, containing: "plano").exists, "o app não fala de plano nem de contratação")
        XCTAssertFalse(element(app, containing: "Plano").exists)
    }
}
