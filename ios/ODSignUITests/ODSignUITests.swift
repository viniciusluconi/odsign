import XCTest

/// Percorre o app com os dados de exemplo (-ODSignMock) e guarda as capturas de cada tela. As da App Store são as de 01 a
/// 05 (iPhone 17 Pro Max para 6,9" e iPhone 17 Pro para 6,3"; ver .github/workflows/ios.yml); as de 70 em diante são só
/// para a revisão do desenho e não vão para a loja: 70 a 72 o Preencher com IA, 80 a 89 as páginas do menu do site (Modelos, Contatos, Relatórios,
/// Aceite via WhatsApp, Segurança e Meu perfil) e 90 a 99 a gaveta, Configurações, o destinatário, o modo escuro e as
/// boas-vindas.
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

    /// Um item da gaveta (a página abre depois que a gaveta fecha).
    private func openFromDrawer(_ app: XCUIApplication, _ identifier: String) {
        openDrawer(app)
        let item = app.buttons[identifier]
        XCTAssertTrue(item.waitForExistence(timeout: 5), identifier)
        item.tap()
        XCTAssertTrue(app.buttons["menu-button"].waitForExistence(timeout: 5), "a gaveta fechou")
    }

    /// Qualquer elemento pelo identificador (os cartões de números são elementos próprios, não botões).
    private func anyElement(_ app: XCUIApplication, _ identifier: String) -> XCUIElement {
        app.descendants(matching: .any).matching(identifier: identifier).firstMatch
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

    /// A gaveta com os itens do menu do site, sem os Recentes; Envelopes abre na própria lista, com as pastas.
    func testDrawer() {
        let app = launch()
        XCTAssertTrue(element(app, containing: "Boas-vindas, Carla").waitForExistence(timeout: 15))
        openDrawer(app)
        for identifier in ["nav-send", "nav-home", "nav-envelopes", "nav-whatsapp", "nav-templates", "nav-contacts", "nav-reports", "nav-settings"] {
            XCTAssertTrue(app.buttons[identifier].waitForExistence(timeout: 5), identifier)
        }
        XCTAssertFalse(element(app, containing: "Recentes").exists, "sem os Recentes")
        XCTAssertFalse(element(app, containing: "Plano").exists, "sem Plano e cobrança (regra 3.1.3 da App Store)")
        // A abertura é animada: espera terminar antes da captura.
        sleep(1)
        capture(app, "90-gaveta")

        app.buttons["nav-envelopes"].tap()
        XCTAssertTrue(app.buttons["nav-envelopes-drafts"].waitForExistence(timeout: 5))
        XCTAssertTrue(app.buttons["nav-folder-1"].waitForExistence(timeout: 5), "as pastas na lista de Envelopes")
        XCTAssertFalse(app.buttons["nav-envelopes-action"].exists, "Aguardando você fica fora do menu, como no site")
        capture(app, "91-gaveta-envelopes")

        // A pasta abre a lista dela, com o nome no título, depois que a gaveta fecha.
        app.buttons["nav-folder-1"].tap()
        XCTAssertTrue(app.buttons["menu-button"].waitForExistence(timeout: 5))
        XCTAssertTrue(element(app, containing: "Clientes").waitForExistence(timeout: 5))
        XCTAssertTrue(row(app, startingWith: "Contrato de prestação de serviços").waitForExistence(timeout: 5))
        openDrawer(app)

        // O fundo escurecido (a faixa da página à direita da gaveta) fecha a gaveta.
        app.coordinate(withNormalizedOffset: CGVector(dx: 0.96, dy: 0.5)).tap()
        XCTAssertTrue(app.buttons["menu-button"].waitForExistence(timeout: 5))
    }

    /// Configurações com Excluir minha conta, Segurança (a senha, a verificação em duas etapas e o bloqueio) e Meu perfil
    /// editável.
    func testSettingsSecurityAndProfile() {
        let app = launch()
        XCTAssertTrue(element(app, containing: "Boas-vindas, Carla").waitForExistence(timeout: 15))
        openFromDrawer(app, "nav-settings")
        XCTAssertTrue(app.buttons["settings-security"].waitForExistence(timeout: 5))
        capture(app, "92-configuracoes")
        let deletion = app.buttons["delete-account"]
        scrollTo(app, deletion)
        XCTAssertTrue(deletion.exists)

        app.buttons["settings-security"].tap()
        XCTAssertTrue(app.buttons["security-password"].waitForExistence(timeout: 5))
        let totp = app.buttons["two-factor-totp"]
        XCTAssertTrue(totp.waitForExistence(timeout: 5))
        XCTAssertTrue(app.buttons["two-factor-whatsapp"].exists)
        capture(app, "87-seguranca")
        totp.tap()
        XCTAssertTrue(app.buttons["two-factor-open"].waitForExistence(timeout: 5), "Abrir no app autenticador")
        XCTAssertTrue(app.buttons["two-factor-copy"].exists, "a chave para copiar")
        capture(app, "88-duas-etapas")
        let toggle = app.switches["lock-toggle"]
        scrollTo(app, toggle)
        XCTAssertTrue(toggle.exists)

        app.buttons["header-back"].tap()
        app.buttons["settings-profile"].tap()
        XCTAssertTrue(app.textFields["profile-name"].waitForExistence(timeout: 5))
        XCTAssertTrue(app.buttons["profile-email"].exists)
        capture(app, "89-perfil")
    }

    /// Modelos (a lista, o modelo e o Usar modelo), Contatos (a lista e o novo contato), Relatórios e o Aceite via
    /// WhatsApp.
    func testMenuPages() {
        let app = launch()
        XCTAssertTrue(element(app, containing: "Boas-vindas, Carla").waitForExistence(timeout: 15))

        openFromDrawer(app, "nav-templates")
        let template = app.buttons["template-0"]
        XCTAssertTrue(template.waitForExistence(timeout: 5))
        capture(app, "80-modelos")
        template.tap()
        let use = app.buttons["template-use"]
        XCTAssertTrue(use.waitForExistence(timeout: 5))
        XCTAssertTrue(element(app, containing: "Testemunha").exists, "os papéis do modelo")
        capture(app, "81-modelo")
        use.tap()
        XCTAssertTrue(app.buttons["use-template-send"].waitForExistence(timeout: 5))
        capture(app, "82-usar-modelo")

        openFromDrawer(app, "nav-contacts")
        XCTAssertTrue(element(app, containing: "Ana Souza").waitForExistence(timeout: 5))
        capture(app, "83-contatos")
        app.buttons["contacts-add"].tap()
        XCTAssertTrue(app.navigationBars["Novo contato"].waitForExistence(timeout: 5))
        capture(app, "84-contato")
        app.navigationBars["Novo contato"].buttons["Cancelar"].tap()

        openFromDrawer(app, "nav-reports")
        XCTAssertTrue(anyElement(app, "report-sent").waitForExistence(timeout: 5))
        XCTAssertTrue(app.buttons["tab-90"].exists, "as abas do período")
        // O gráfico entra com animação.
        sleep(1)
        capture(app, "85-relatorios")

        openFromDrawer(app, "nav-whatsapp")
        XCTAssertTrue(app.buttons["whatsapp-send"].waitForExistence(timeout: 5))
        XCTAssertTrue(element(app, containing: "Como funciona").exists)
        capture(app, "86-aceite-whatsapp")
    }

    /// Preencher com IA (24/12/2026): a pergunta ao adicionar um documento, e as pessoas que ela traz para conferir.
    func testFillWithAi() {
        let app = launch(["-ODSignAi", "-ODSignFile"])
        let accept = app.buttons["ai-accept"]
        XCTAssertTrue(accept.waitForExistence(timeout: 15))
        XCTAssertTrue(app.buttons["ai-decline"].exists)
        XCTAssertTrue(element(app, containing: "Anthropic").exists, "para quem vai o documento")
        XCTAssertFalse(element(app, containing: "gratuita").exists, "nada de preço (regra 3.1.3 da App Store)")
        // A janela entra com animação.
        sleep(1)
        capture(app, "70-ia-pergunta")
        accept.tap()
        XCTAssertTrue(element(app, containing: "Preenchido pela IA").waitForExistence(timeout: 15))
        let ana = row(app, startingWith: "Ana Souza")
        XCTAssertTrue(ana.waitForExistence(timeout: 5))
        XCTAssertFalse(accept.exists)
        sleep(1)
        capture(app, "71-ia-preenchido")
        ana.tap()
        XCTAssertTrue(app.navigationBars["Destinatário"].waitForExistence(timeout: 5))
        XCTAssertTrue(element(app, containing: "representada por ANA SOUZA").waitForExistence(timeout: 5), "o trecho lido")
        capture(app, "72-ia-destinatario")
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
        // As opções entram no painel embutido com animação; Voltar mostra de novo os dois caminhos.
        sleep(1)
        capture(app, "98-opcoes")
        app.buttons["auth-options-close"].tap()
        XCTAssertTrue(start.waitForExistence(timeout: 5))
        start.tap()
        XCTAssertTrue(email.waitForExistence(timeout: 5))
        email.tap()
        let field = app.textFields.matching(NSPredicate(format: "identifier IN %@", ["signup-email", "login-email"])).firstMatch
        XCTAssertTrue(field.waitForExistence(timeout: 5))
        capture(app, "99-email")
    }

    /// Um campo só: o e-mail abre a senha; o telefone leva ao código, sem senha.
    func testSignInWithAPhoneNumber() {
        let app = launch(["-ODSignWelcome"])
        let account = app.buttons["welcome-login"]
        XCTAssertTrue(account.waitForExistence(timeout: 15))
        account.tap()
        let email = app.buttons["email-button"]
        XCTAssertTrue(email.waitForExistence(timeout: 5))
        sleep(1)
        email.tap()
        let field = app.textFields["login-email"]
        XCTAssertTrue(field.waitForExistence(timeout: 5))
        XCTAssertTrue(app.buttons["google-button"].exists)
        XCTAssertTrue(app.buttons["apple-button"].exists)
        XCTAssertTrue(app.buttons["Continuar"].exists)
        field.tap()
        field.typeText("ana@empresa.com")
        XCTAssertTrue(app.buttons["Entrar"].waitForExistence(timeout: 5))
        capture(app, "99b-email-e-senha")
        field.typeText(String(repeating: XCUIKeyboardKey.delete.rawValue, count: 15))
        field.typeText("11987654321")
        let masked = XCTNSPredicateExpectation(predicate: NSPredicate(format: "value == %@", "(11) 98765-4321"), object: field)
        XCTAssertEqual(XCTWaiter.wait(for: [masked], timeout: 5), .completed, "o campo mostra \(field.value ?? "")")
        let next = app.buttons["Continuar"]
        XCTAssertTrue(next.waitForExistence(timeout: 5))
        // A tecla de retorno envia: o botão pode estar atrás do teclado.
        field.typeText("\n")
        let code = app.textFields["phone-code"]
        XCTAssertTrue(code.waitForExistence(timeout: 5))
        XCTAssertTrue(app.buttons["phone-code-other"].exists)
        capture(app, "99c-codigo-do-telefone")
        code.typeText("123456")
        let enter = app.buttons["phone-code-button"]
        if !enter.isHittable { app.swipeUp() }
        enter.tap()
        XCTAssertTrue(app.buttons["menu-button"].waitForExistence(timeout: 10))
    }

    /// A senha que abre com o e-mail aceita o toque e a digitação. O toque é na posição dela: o isHittable do XCTest às vezes
    /// diz que o campo recém-aberto está coberto, mesmo com ele livre na tela.
    func testPasswordOpensWithTheEmail() {
        let app = launch(["-ODSignWelcome"])
        let account = app.buttons["welcome-login"]
        XCTAssertTrue(account.waitForExistence(timeout: 15))
        account.tap()
        let email = app.buttons["email-button"]
        XCTAssertTrue(email.waitForExistence(timeout: 5))
        sleep(1)
        email.tap()
        let field = app.textFields["login-email"]
        XCTAssertTrue(field.waitForExistence(timeout: 5))
        field.tap()
        field.typeText("ana@empresa.com")
        XCTAssertTrue(app.buttons["Entrar"].waitForExistence(timeout: 5))
        sleep(2)
        let password = app.secureTextFields["login-password"]
        password.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.5)).tap()
        sleep(2)
        app.typeText("segredo")
        sleep(1)
        XCTAssertEqual((password.value as? String)?.count, 7)
        XCTAssertEqual(field.value as? String, "ana@empresa.com")
    }
}
