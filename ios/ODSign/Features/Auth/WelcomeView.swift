import AuthenticationServices
import ODSignCore
import SwiftUI

/// Por onde a pessoa entra nas telas de e-mail: o cadastro (com ou sem o Google ou a Apple), o login ou, depois do
/// Google ou da Apple, o código da verificação em duas etapas.
enum AuthEntry: Identifiable, Equatable {
    case signup(email: String, identity: SignupIdentity?)
    case login(email: String)
    case twoFactor(TwoFactorChallenge)

    var id: String {
        switch self {
        case .signup(let email, let identity): return "signup:\(email):\(identity?.identity ?? "")"
        case .login(let email): return "login:\(email)"
        case .twoFactor(let challenge): return "two-factor:\(challenge.challenge)"
        }
    }
}

/// As opções de entrada no painel das boas-vindas: "Primeiros passos" (cadastro) ou "Entrar" (já tem conta).
enum AuthOptionsMode: String, Identifiable {
    case start, login
    var id: String { rawValue }
}

/// Telas que abrem por cima das de e-mail.
enum AuthRoute: Hashable {
    case forgot(email: String)
    case twoFactor(TwoFactorChallenge)
}

/// Primeira tela de quem não entrou (docs/modulos/app-login.md), na tela inteira: o fundo de ponta a ponta com o
/// logotipo, a ilustração e "Do combinado ao assinado." e, embutido embaixo, um painel colado nas bordas (passa por
/// baixo do indicador de início) com os dois caminhos. Escolher um deles troca o conteúdo do painel, com animação, pelas
/// opções (Google, Apple e e-mail, nas linhas da entrada do web, e os termos); Voltar fecha as opções. O e-mail abre em
/// tela cheia.
struct WelcomeView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.webAuthenticationSession) private var webAuthenticationSession
    @Environment(\.accessibilityReduceMotion) private var reduceMotion
    @State private var mode: AuthOptionsMode?
    @State private var entry: AuthEntry?
    @State private var confirm: LinkConfirmation?
    @State private var page: WebPage?
    @State private var busy: String?
    @State private var optionsError: String?
    @State private var afterSheet: (() -> Void)?
    @State private var apple = AppleAuthorization()

    var body: some View {
        VStack(spacing: 0) {
            hero
            panel
        }
        .background(Theme.canvas.ignoresSafeArea())
        // Ao abrir a entrada e, se não vieram (sem rede), de novo ao abrir as opções de entrar.
        .task { await app.loadAuthOptions() }
        .onChange(of: mode) { _, mode in
            if mode != nil, app.authOptions == .fallback {
                Task { await app.loadAuthOptions() }
            }
        }
        .fullScreenCover(item: $entry) { entry in
            AuthFlowView(entry: entry) {
                self.entry = nil
            }
            .environment(app)
        }
        .sheet(item: $confirm, onDismiss: runAfterSheet) { pending in
            LinkPasswordView(confirmation: pending) { result in
                // O cadastro ou o código da verificação em duas etapas abrem depois de a janela da senha fechar.
                afterSheet = { Task { await handle(result) } }
                confirm = nil
            }
            .presentationCornerRadius(Theme.Radius.xl)
        }
        .sheet(item: $page) { page in
            SafariView(url: page.url).ignoresSafeArea()
        }
    }

    /// O logotipo, a ilustração (que encolhe quando o painel cresce) e a frase.
    private var hero: some View {
        VStack(spacing: 16) {
            BrandLogo(height: 32)
                .padding(.top, 16)
            Spacer(minLength: 8)
            Image("WelcomeArt")
                .resizable()
                .scaledToFit()
                .frame(maxWidth: .infinity, minHeight: 0, maxHeight: 240)
                .layoutPriority(-1)
                .accessibilityHidden(true)
            Text("Do combinado ao assinado.")
                .font(.title.weight(.medium))
                .foregroundStyle(Theme.onSurface)
                .multilineTextAlignment(.center)
                .minimumScaleFactor(0.7)
                .fixedSize(horizontal: false, vertical: true)
                .accessibilityAddTraits(.isHeader)
            Spacer(minLength: 16)
        }
        .padding(.horizontal, 24)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
    }

    /// O painel embutido embaixo, colado nas bordas: os dois caminhos ou as opções de entrar.
    private var panel: some View {
        ZStack(alignment: .top) {
            if let mode {
                AuthOptionsPanel(mode: mode, busy: busy, error: optionsError, open: { page = WebPage(url: $0) }) { choice in
                    choose(choice, from: mode)
                }
                .transition(panelTransition(forward: true))
            } else {
                VStack(spacing: 12) {
                    if let message = app.loginError {
                        Callout(message)
                    }
                    Button("Primeiros passos") {
                        // Sem o cadastro público, os dois caminhos levam às opções de entrar.
                        open(app.authOptions.signup ? .start : .login)
                    }
                    .pill(.filled, fullWidth: true)
                    .accessibilityIdentifier("welcome-start")
                    Button("Já tenho uma conta") {
                        open(.login)
                    }
                    .pill(.outlined, fullWidth: true)
                    .accessibilityIdentifier("welcome-login")
                }
                .padding(.horizontal, 24)
                .padding(.top, 24)
                .padding(.bottom, 16)
                .transition(panelTransition(forward: false))
            }
        }
        .frame(maxWidth: .infinity)
        .clipped()
        .background {
            UnevenRoundedRectangle(topLeadingRadius: Theme.Radius.xl, topTrailingRadius: Theme.Radius.xl, style: .continuous)
                .fill(Theme.card)
                .ignoresSafeArea(edges: .bottom)
                .shadow(color: Color.black.opacity(0.06), radius: 12, x: 0, y: -2)
        }
        .accessibilityElement(children: .contain)
        .accessibilityIdentifier("welcome-panel")
    }

    /// As opções entram pela direita e os dois caminhos voltam pela esquerda (com Reduzir movimento, só o esmaecer).
    private func panelTransition(forward: Bool) -> AnyTransition {
        if reduceMotion {
            return .opacity
        }
        return .asymmetric(
            insertion: .move(edge: forward ? .trailing : .leading).combined(with: .opacity),
            removal: .move(edge: forward ? .trailing : .leading).combined(with: .opacity)
        )
    }

    private func open(_ next: AuthOptionsMode?) {
        optionsError = nil
        withAnimation(reduceMotion ? .easeInOut(duration: 0.2) : .spring(response: 0.38, dampingFraction: 0.9)) {
            mode = next
        }
    }

    private func runAfterSheet() {
        let next = afterSheet
        afterSheet = nil
        busy = nil
        next?()
    }

    private func choose(_ choice: AuthOptionsPanel.Choice, from mode: AuthOptionsMode) {
        switch choice {
        case .back:
            open(nil)
        case .email:
            entry = mode == .start ? .signup(email: "", identity: nil) : .login(email: "")
        case .google(let clientId):
            Task { await google(clientId: clientId) }
        case .apple:
            Task { await appleSignIn() }
        }
    }

    private func google(clientId: String) async {
        optionsError = nil
        busy = "google"
        defer { busy = nil }
        do {
            guard let token = try await app.googleIdToken(clientId: clientId, session: webAuthenticationSession) else { return }
            let device = AppConfig.deviceUpdate
            let api = app.api
            await handle(try await api.google(idToken: token, device: device), retry: { password in
                try await api.google(idToken: token, password: password, device: device)
            })
        } catch {
            optionsError = FieldErrors(error).general ?? "Não foi possível entrar com o Google. Tente de novo."
        }
    }

    private func appleSignIn() async {
        optionsError = nil
        let authorization: ASAuthorization
        do {
            authorization = try await apple.request()
        } catch {
            if (error as? ASAuthorizationError)?.code != .canceled {
                optionsError = "A Apple não confirmou a entrada. Tente de novo."
            }
            return
        }
        guard let credential = authorization.credential as? ASAuthorizationAppleIDCredential,
              let tokenData = credential.identityToken, let token = String(data: tokenData, encoding: .utf8) else {
            optionsError = "A Apple não confirmou a entrada. Tente de novo."
            return
        }
        let code = credential.authorizationCode.flatMap { String(data: $0, encoding: .utf8) }
        let first = credential.fullName?.givenName
        let last = credential.fullName?.familyName
        let device = AppConfig.deviceUpdate
        let api = app.api
        busy = "apple"
        defer { busy = nil }
        do {
            await handle(try await api.apple(identityToken: token, authorizationCode: code, firstName: first, lastName: last, device: device), retry: { password in
                try await api.apple(identityToken: token, authorizationCode: code, firstName: first, lastName: last, password: password, device: device)
            })
        } catch {
            optionsError = FieldErrors(error).general ?? "Não foi possível entrar com a Apple. Tente de novo."
        }
    }

    /// O que o servidor respondeu ao Google ou à Apple: entra, pede a senha da conta para ligar, leva ao cadastro ou pede o
    /// código da verificação em duas etapas.
    private func handle(_ result: AuthResult, retry: (@Sendable (String) async throws -> AuthResult)? = nil) async {
        switch result {
        case .signedIn(let session):
            await app.finishSignIn(session)
        case .confirm(let email, let message):
            guard let retry else { return }
            confirm = LinkConfirmation(email: email, message: message, retry: retry)
        case .signup(let identity):
            entry = .signup(email: identity.email, identity: identity)
        case .twoFactor(let challenge):
            entry = .twoFactor(challenge)
        }
    }
}

/// As opções no painel das boas-vindas: Voltar e o título, Google, Apple (quando o servidor oferece) e o e-mail nas
/// linhas da entrada do web (de borda a borda) e os termos.
struct AuthOptionsPanel: View {
    enum Choice {
        case google(clientId: String)
        case apple
        case email
        case back
    }

    @Environment(AppModel.self) private var app
    let mode: AuthOptionsMode
    let busy: String?
    let error: String?
    let open: (URL) -> Void
    let choose: (Choice) -> Void

    init(mode: AuthOptionsMode, busy: String?, error: String?, open: @escaping (URL) -> Void, choose: @escaping (Choice) -> Void) {
        self.mode = mode
        self.busy = busy
        self.error = error
        self.open = open
        self.choose = choose
    }

    var body: some View {
        let options = app.authOptions
        VStack(alignment: .leading, spacing: 12) {
            HStack(spacing: 4) {
                IconButton("chevron.backward", label: "Voltar", identifier: "auth-options-close") {
                    choose(.back)
                }
                .padding(.leading, -12)
                Text(mode == .start ? "Primeiros passos" : "Entrar")
                    .font(.title2)
                    .foregroundStyle(Theme.onSurface)
                    .accessibilityAddTraits(.isHeader)
                Spacer(minLength: 0)
            }
            if let error {
                Callout(error)
            }
            VStack(spacing: 0) {
                RowDivider(leading: 0)
                if let google = options.google {
                    AuthOptionRow(title: "Continuar com o Google", loading: busy == "google", identifier: "google-button") {
                        choose(.google(clientId: google.clientId))
                    } mark: {
                        Image("GoogleLogo").resizable().scaledToFit()
                    }
                    RowDivider(leading: 0)
                }
                if options.apple {
                    AuthOptionRow(title: "Continuar com a Apple", loading: busy == "apple", identifier: "apple-button") {
                        choose(.apple)
                    } mark: {
                        Image(systemName: "apple.logo")
                            .resizable()
                            .scaledToFit()
                            .foregroundStyle(Theme.onSurface)
                    }
                    RowDivider(leading: 0)
                }
                AuthOptionRow(title: mode == .start ? "Continuar com um e-mail" : "Usar e-mail e senha", identifier: "email-button") {
                    choose(.email)
                } mark: {
                    Image(systemName: mode == .start ? "envelope" : "person.crop.circle")
                        .resizable()
                        .scaledToFit()
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
                RowDivider(leading: 0)
            }
            .padding(.horizontal, -24)
            TermsText(options: options, open: open)
                .padding(.top, 4)
        }
        .disabled(busy != nil)
        .padding(.horizontal, 24)
        .padding(.top, 12)
        .padding(.bottom, 16)
        .fixedSize(horizontal: false, vertical: true)
    }
}

/// As telas de e-mail em tela cheia: o cadastro ou o login, que trocam entre si pelo atalho, e a nova senha e o código
/// da verificação em duas etapas por cima.
struct AuthFlowView: View {
    @Environment(AppModel.self) private var app
    @State private var current: AuthEntry
    @State private var path: [AuthRoute] = []
    let close: () -> Void

    init(entry: AuthEntry, close: @escaping () -> Void) {
        _current = State(initialValue: entry)
        self.close = close
    }

    var body: some View {
        NavigationStack(path: $path) {
            Group {
                switch current {
                case .signup(let email, let identity):
                    SignupView(initialEmail: email, identity: identity, close: close) { existing in
                        current = .login(email: existing)
                    }
                    .id(current.id)
                case .login(let email):
                    LoginView(initialEmail: email, close: close, forgot: { email in
                        path.append(.forgot(email: email))
                    }, signup: { email in
                        current = .signup(email: email, identity: nil)
                    }, twoFactor: { challenge in
                        path.append(.twoFactor(challenge))
                    })
                    .id(current.id)
                case .twoFactor(let challenge):
                    // Depois do Google ou da Apple: o X (ou o desafio vencido) volta às boas-vindas, com o aviso.
                    TwoFactorView(challenge: challenge, leading: .close) { message in
                        app.loginError = message
                        close()
                    }
                    .id(current.id)
                }
            }
            .navigationDestination(for: AuthRoute.self) { route in
                switch route {
                case .forgot(let email):
                    ForgotPasswordView(initialEmail: email) { challenge in
                        path.append(.twoFactor(challenge))
                    }
                case .twoFactor(let challenge):
                    // Depois da senha ou da nova senha: a seta (ou o desafio vencido) volta ao login, com o aviso.
                    TwoFactorView(challenge: challenge, leading: .back) { message in
                        app.loginError = message
                        path = []
                    }
                }
            }
        }
        .tint(Theme.accent)
    }
}

/// Conta que já existe com o e-mail do Google ou da Apple: a senha dela confirma a ligação (uma vez só).
struct LinkConfirmation: Identifiable {
    let id = UUID()
    let email: String
    let message: String
    let retry: @Sendable (String) async throws -> AuthResult
}

struct LinkPasswordView: View {
    let confirmation: LinkConfirmation
    let done: (AuthResult) -> Void
    @Environment(\.dismiss) private var dismiss
    @State private var password = ""
    @State private var errors = FieldErrors()
    @State private var loading = false

    init(confirmation: LinkConfirmation, done: @escaping (AuthResult) -> Void) {
        self.confirmation = confirmation
        self.done = done
    }

    var body: some View {
        NavigationStack {
            AuthScreen(leading: .close, action: { dismiss() }, icon: "link", title: "Confirme que é você", subtitle: confirmation.message) {
                if let message = errors.general {
                    Callout(message)
                }
                OutlinedField("Senha da conta \(confirmation.email)", text: $password, error: errors["password"], secure: true, content: .password, identifier: "link-password")
                AuthActions("Confirmar e entrar", enabled: !password.isEmpty, loading: loading, identifier: "link-confirm") {
                    Task {
                        errors = FieldErrors()
                        loading = true
                        defer { loading = false }
                        do {
                            done(try await confirmation.retry(password))
                        } catch {
                            errors = FieldErrors(error)
                        }
                    }
                }
            }
        }
    }
}
