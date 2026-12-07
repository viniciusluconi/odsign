import XCTest

/// Percorre o app com os dados de exemplo (-ODSignMock) e guarda as capturas de cada tela. As da App Store são as de 01 a
/// 05 (iPhone 17 Pro Max para 6,9" e iPhone 17 Pro para 6,3"; ver .github/workflows/ios.yml); as de 90 em diante são só
/// para a revisão do desenho (Conta, destinatário, modo escuro e boas-vindas) e não vão para a loja.
final class ODSignUITests: XCTestCase {
    override func setUp() {
        continueAfterFailure = false
    }

    private func launch(_ extra: [String] = []) -> XCUIApplication {
        let app = XCUIApplication()
        app.launchArguments += ["-ODSignMock", "-ODSignScreenshots", "-AppleLanguages", "(pt-BR)", "-AppleLocale", "pt_BR"] + extra
        app.launch()
        return app
    }

    private func element(_ app: XCUIApplication, containing text: String) -> XCUIElement {
        app.descendants(matching: .any).matching(NSPredicate(format: "label CONTAINS %@", text)).firstMatch
    }

    /// Aba da barra de abas do sistema, pelo nome (a de Notificações pode levar o número junto).
    private func tab(_ app: XCUIApplication, _ title: String) -> XCUIElement {
        let item = app.tabBars.buttons.matching(NSPredicate(format: "label BEGINSWITH %@", title)).firstMatch
        XCTAssertTrue(item.waitForExistence(timeout: 5), "aba \(title)")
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

        tab(app, "Envelopes").tap()
        let envelope = element(app, containing: "Grupo Vértice")
        XCTAssertTrue(envelope.waitForExistence(timeout: 5))
        capture(app, "02-envelopes")

        envelope.tap()
        XCTAssertTrue(element(app, containing: "Destinatários").waitForExistence(timeout: 5))
        capture(app, "03-envelope")

        tab(app, "Notificações").tap()
        XCTAssertTrue(element(app, containing: "Bruno Lima assinou").waitForExistence(timeout: 5))
        capture(app, "04-notificacoes")

        tab(app, "Início").tap()
        let send = app.buttons["home-send"]
        XCTAssertTrue(send.waitForExistence(timeout: 5))
        send.tap()
        XCTAssertTrue(app.navigationBars["Enviar documento"].waitForExistence(timeout: 5))
        capture(app, "05-enviar")
    }

    /// A barra de abas fica inteira ao rolar as listas (nas telas de conferência, fora da loja).
    func testTabBarStaysWholeWhenScrolling() {
        let app = launch()
        for (title, name) in [("Envelopes", "97-envelopes-rolados"), ("Notificações", "98-notificacoes-roladas")] {
            tab(app, title).tap()
            XCTAssertTrue(element(app, containing: "Grupo Vértice").waitForExistence(timeout: 10))
            app.swipeUp()
            app.swipeUp()
            for other in ["Início", "Envelopes", "Notificações", "Conta"] {
                XCTAssertTrue(tab(app, other).isHittable, "aba \(other) depois de rolar \(title)")
            }
            capture(app, name)
        }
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
        tab(app, "Conta").tap()
        XCTAssertTrue(element(app, containing: "Segurança").waitForExistence(timeout: 5))
        capture(app, "90-conta")
        // O item fica no fim da lista: a lista só cria as linhas visíveis.
        let deletion = element(app, containing: "Excluir minha conta")
        for _ in 0..<4 where !deletion.exists {
            app.swipeUp()
        }
        XCTAssertTrue(deletion.waitForExistence(timeout: 5))
        XCTAssertFalse(element(app, containing: "plano").exists, "o app não fala de plano nem de contratação")
        XCTAssertFalse(element(app, containing: "Plano").exists)
    }

    func testRecipientEditor() {
        let app = launch()
        let send = app.buttons["home-send"]
        XCTAssertTrue(send.waitForExistence(timeout: 15))
        send.tap()
        let add = app.buttons["add-recipient"]
        XCTAssertTrue(add.waitForExistence(timeout: 5))
        add.tap()
        XCTAssertTrue(app.navigationBars["Novo destinatário"].waitForExistence(timeout: 5))
        capture(app, "91-destinatario")
    }

    func testDarkMode() {
        let app = launch(["-ODSignDark"])
        XCTAssertTrue(element(app, containing: "Olá, Carla").waitForExistence(timeout: 15))
        capture(app, "92-escuro-inicio")
        let task = element(app, containing: "Aditivo contratual")
        XCTAssertTrue(task.waitForExistence(timeout: 5))
        task.tap()
        XCTAssertTrue(app.buttons["sign-now"].waitForExistence(timeout: 5))
        capture(app, "93-escuro-envelope")
    }

    func testWelcomeAndSignInOptions() {
        let app = launch(["-ODSignWelcome"])
        let start = app.buttons["welcome-start"]
        XCTAssertTrue(start.waitForExistence(timeout: 15))
        capture(app, "94-boas-vindas")
        start.tap()
        let email = app.buttons["email-button"]
        XCTAssertTrue(email.waitForExistence(timeout: 5))
        capture(app, "95-opcoes")
        email.tap()
        let field = app.textFields.matching(NSPredicate(format: "identifier IN %@", ["signup-email", "login-email"])).firstMatch
        XCTAssertTrue(field.waitForExistence(timeout: 5))
        capture(app, "96-email")
    }
}
