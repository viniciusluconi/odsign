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
    /// O código para entrar com o número de telefone (o número com o "+" e o código do país).
    case phoneCode(phone: String, sent: PhoneCodeSent)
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
    @State private var page: WebPage?
    @State private var external = ExternalSignIn()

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
        .linkPassword(external, app: app, route: route)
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
                AuthOptionsPanel(mode: mode, busy: external.busy, error: external.error, open: { page = WebPage(url: $0) }) { choice in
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
        external.error = nil
        withAnimation(reduceMotion ? .easeInOut(duration: 0.2) : .spring(response: 0.38, dampingFraction: 0.9)) {
            mode = next
        }
    }

    private func choose(_ choice: AuthOptionsPanel.Choice, from mode: AuthOptionsMode) {
        switch choice {
        case .back:
            open(nil)
        case .email:
            entry = mode == .start ? .signup(email: "", identity: nil) : .login(email: "")
        case .google(let clientId):
            Task { await external.google(clientId: clientId, app: app, session: webAuthenticationSession, route: route) }
        case .apple:
            Task { await external.apple(app: app, route: route) }
        }
    }

    /// Sem conta com o e-mail, o cadastro; com as duas etapas, o código.
    private func route(_ result: AuthResult) {
        switch result {
        case .signup(let identity):
            entry = .signup(email: identity.email, identity: identity)
        case .twoFactor(let challenge):
            entry = .twoFactor(challenge)
        case .signedIn, .confirm:
            break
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
                ExternalOptionRows(options: options, busy: busy, google: { choose(.google(clientId: $0)) }, apple: { choose(.apple) })
                AuthOptionRow(title: mode == .start ? "Continuar com um e-mail" : options.acceptsPhone ? "Usar e-mail ou telefone" : "Usar e-mail e senha", identifier: "email-button") {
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
                    }, signup: { email, identity in
                        current = .signup(email: email, identity: identity)
                    }, phoneCode: { phone, sent in
                        path.append(.phoneCode(phone: phone, sent: sent))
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
                case .phoneCode(let phone, let sent):
                    PhoneCodeView(phone: phone, sent: sent, back: { path = [] }) { challenge in
                        path.append(.twoFactor(challenge))
                    }
                case .twoFactor(let challenge):
                    // Depois da senha, do código do telefone ou da nova senha: a seta (ou o desafio vencido) volta ao login, com o aviso.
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

extension View {
    /// A janela da senha que liga o Google ou a Apple a uma conta que já existe.
    func linkPassword(_ external: ExternalSignIn, app: AppModel, route: @escaping ExternalSignIn.Route) -> some View {
        sheet(item: Binding(get: { external.confirm }, set: { external.confirm = $0 }), onDismiss: { external.sheetClosed() }) { pending in
            LinkPasswordView(confirmation: pending) { result in
                external.confirmed(result, app: app, route: route)
            }
            .presentationCornerRadius(Theme.Radius.xl)
        }
    }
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
