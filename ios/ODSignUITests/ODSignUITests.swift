import XCTest

/// Percorre o app com os dados de exemplo (-ODSignMock) e guarda as capturas de cada tela. As da App Store são as de 01 a
/// 05 (iPhone 17 Pro Max para 6,9" e iPhone 17 Pro para 6,3"; ver .github/workflows/ios.yml); as de 90 em diante são só
/// para a revisão do desenho (gaveta, Configurações, destinatário, modo escuro e boas-vindas) e não vão para a loja.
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

    /// O botão de uma linha (envelope, tarefa) pelo começo do nome.
    private func row(_ app: XCUIApplication, startingWith text: String) -> XCUIElement {
        app.buttons.matching(NSPredicate(format: "label BEGINSWITH %@", text)).firstMatch
    }

    /// Rola até o elemento dar para tocar.
    private func scrollTo(_ app: XCUIApplication, _ element: XCUIElement) {
        for _ in 0..<6 where !element.isHittable {
            app.swipeUp()
        }
    }

    private func capture(_ app: XCUIApplication, _ name: String) {
        let attachment = XCTAttachment(screenshot: app.screenshot())
        attachment.name = name
        attachment.lifetime = .keepAlways
        add(attachment)
    }

    /// Volta à página da gaveta (pela seta do cabeçalho) e abre a gaveta pelo botão Menu.
    private func openDrawer(_ app: XCUIApplication) {
        let back = app.buttons["header-back"]
        for _ in 0..<4 where back.exists && !app.buttons["menu-button"].exists {
            back.tap()
        }
        let menu = app.buttons["menu-button"]
        XCTAssertTrue(menu.waitForExistence(timeout: 5), "botão Menu")
        menu.tap()
        XCTAssertTrue(app.buttons["nav-home"].waitForExistence(timeout: 5), "gaveta aberta")
    }

    /// Envelopes na gaveta: abre a lista das situações e escolhe uma.
    private func openEnvelopes(_ app: XCUIApplication, _ situation: String = "all") {
        openDrawer(app)
        let item = app.buttons["nav-envelopes-\(situation)"]
        if !item.exists {
            app.buttons["nav-envelopes"].tap()
        }
        XCTAssertTrue(item.waitForExistence(timeout: 5), "situação \(situation)")
        item.tap()
    }

    func testMainScreensWithSampleData() {
        let app = launch()
        XCTAssertTrue(element(app, containing: "Boas-vindas, Carla").waitForExistence(timeout: 15))
        XCTAssertTrue(element(app, containing: "Visão geral").waitForExistence(timeout: 5))
        capture(app, "01-inicio")

        openEnvelopes(app)
        let envelope = row(app, startingWith: "Contrato de prestação de serviços")
        XCTAssertTrue(envelope.waitForExistence(timeout: 5))
        capture(app, "02-envelopes")

        envelope.tap()
        XCTAssertTrue(element(app, containing: "Destinatários").waitForExistence(timeout: 5))
        capture(app, "03-envelope")

        app.buttons["header-notifications"].tap()
        XCTAssertTrue(element(app, containing: "Bruno Lima assinou").waitForExistence(timeout: 5))
        capture(app, "04-notificacoes")

        openDrawer(app)
        app.buttons["nav-send"].tap()
        XCTAssertTrue(app.buttons["send-envelope"].waitForExistence(timeout: 5))
        XCTAssertTrue(app.buttons["add-recipient"].exists)
        capture(app, "05-enviar")
    }

    /// O cabeçalho único fica no lugar ao rolar a lista e o Menu continua abrindo a gaveta (fora da loja).
    func testHeaderStaysWhenScrolling() {
        let app = launch()
        openEnvelopes(app)
        XCTAssertTrue(row(app, startingWith: "Contrato de prestação de serviços").waitForExistence(timeout: 10))
        app.swipeUp()
        app.swipeUp()
        for identifier in ["menu-button", "header-search", "header-notifications", "header-profile"] {
            XCTAssertTrue(app.buttons[identifier].exists, "\(identifier) depois de rolar")
        }
        // O toque de verdade no lugar do botão (e não a conferência de acessibilidade, que conta as linhas roladas para
        // fora da lista).
        app.buttons["menu-button"].coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.5)).tap()
        XCTAssertTrue(app.buttons["nav-home"].waitForExistence(timeout: 5), "o Menu abre a gaveta depois de rolar")
    }

    func testSignNowOpensTheSigningPage() {
        let app = launch()
        XCTAssertTrue(element(app, containing: "Boas-vindas, Carla").waitForExistence(timeout: 15))
        let task = row(app, startingWith: "Aditivo contratual")
        XCTAssertTrue(task.waitForExistence(timeout: 5))
        scrollTo(app, task)
        task.tap()
        XCTAssertTrue(app.buttons["sign-now"].waitForExistence(timeout: 5))
    }

    func testDrawer() {
        let app = launch()
        XCTAssertTrue(element(app, containing: "Boas-vindas, Carla").waitForExistence(timeout: 15))
        openDrawer(app)
        XCTAssertTrue(app.buttons["nav-send"].exists)
        XCTAssertTrue(app.buttons["nav-settings"].exists)
        XCTAssertTrue(element(app, containing: "Recentes").waitForExistence(timeout: 5))
        capture(app, "90-gaveta")

        app.buttons["nav-envelopes"].tap()
        XCTAssertTrue(app.buttons["nav-envelopes-action"].waitForExistence(timeout: 5))
        capture(app, "91-gaveta-envelopes")

        // O fundo escurecido (a faixa da página à direita da gaveta) fecha a gaveta.
        app.coordinate(withNormalizedOffset: CGVector(dx: 0.96, dy: 0.5)).tap()
        XCTAssertTrue(app.buttons["menu-button"].waitForExistence(timeout: 5))
    }

    func testSettingsHasDeletionAndNoPlans() {
        let app = launch()
        XCTAssertTrue(element(app, containing: "Boas-vindas, Carla").waitForExistence(timeout: 15))
        openDrawer(app)
        app.buttons["nav-settings"].tap()
        XCTAssertTrue(app.buttons["settings-security"].waitForExistence(timeout: 5))
        capture(app, "92-configuracoes")
        let deletion = app.buttons["delete-account"]
        scrollTo(app, deletion)
        XCTAssertTrue(deletion.exists)
        XCTAssertFalse(element(app, containing: "plano").exists, "o app não fala de plano nem de contratação")
        XCTAssertFalse(element(app, containing: "Plano").exists)

        app.buttons["settings-security"].tap()
        XCTAssertTrue(app.switches["lock-toggle"].waitForExistence(timeout: 5))
    }

    func testRecipientEditor() {
        let app = launch()
        XCTAssertTrue(element(app, containing: "Boas-vindas, Carla").waitForExistence(timeout: 15))
        openDrawer(app)
        app.buttons["nav-send"].tap()
        let add = app.buttons["add-recipient"]
        XCTAssertTrue(add.waitForExistence(timeout: 5))
        add.tap()
        XCTAssertTrue(app.navigationBars["Novo destinatário"].waitForExistence(timeout: 5))
        capture(app, "93-destinatario")
    }

    func testDarkMode() {
        let app = launch(["-ODSignDark"])
        XCTAssertTrue(element(app, containing: "Boas-vindas, Carla").waitForExistence(timeout: 15))
        XCTAssertTrue(app.buttons["menu-button"].waitForExistence(timeout: 5))
        // A troca da abertura para o Início é animada: espera terminar antes da captura.
        sleep(2)
        capture(app, "94-escuro-inicio")
        let task = row(app, startingWith: "Aditivo contratual")
        XCTAssertTrue(task.waitForExistence(timeout: 5))
        scrollTo(app, task)
        task.tap()
        XCTAssertTrue(app.buttons["sign-now"].waitForExistence(timeout: 5))
        capture(app, "95-escuro-envelope")
        openDrawer(app)
        capture(app, "96-escuro-gaveta")
    }

    func testWelcomeAndSignInOptions() {
        let app = launch(["-ODSignWelcome"])
        let start = app.buttons["welcome-start"]
        XCTAssertTrue(start.waitForExistence(timeout: 15))
        capture(app, "97-boas-vindas")
        start.tap()
        let email = app.buttons["email-button"]
        XCTAssertTrue(email.waitForExistence(timeout: 5))
        capture(app, "98-opcoes")
        email.tap()
        let field = app.textFields.matching(NSPredicate(format: "identifier IN %@", ["signup-email", "login-email"])).firstMatch
        XCTAssertTrue(field.waitForExistence(timeout: 5))
        capture(app, "99-email")
    }
}
