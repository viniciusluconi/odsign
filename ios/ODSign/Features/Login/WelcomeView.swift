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

/// O painel das opções de entrada: "Primeiros passos" (cadastro) ou "Entrar" (já tem conta).
enum AuthSheetMode: String, Identifiable {
    case start, login
    var id: String { rawValue }
}

/// Telas que abrem por cima das de e-mail.
enum AuthRoute: Hashable {
    case forgot(email: String)
    case twoFactor(TwoFactorChallenge)
}

/// Primeira tela de quem não entrou: o fundo do topo do site, "Do combinado ao assinado.", a ilustração e os dois
/// caminhos (docs/modulos/app-login.md). As opções abrem no painel de baixo; o e-mail, em tela cheia.
struct WelcomeView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.webAuthenticationSession) private var webAuthenticationSession
    @ScaledMetric(relativeTo: .largeTitle) private var headline: CGFloat = 45
    @State private var sheet: AuthSheetMode?
    @State private var entry: AuthEntry?
    @State private var confirm: LinkConfirmation?
    @State private var page: WebPage?
    @State private var marketing = false
    @State private var busy: String?
    @State private var sheetError: String?
    @State private var afterSheet: (() -> Void)?
    @State private var apple = AppleAuthorization()

    var body: some View {
        ZStack {
            WelcomeBackground()
            VStack(spacing: 0) {
                Image("LogoHorizontalNegativo")
                    .resizable()
                    .scaledToFit()
                    .frame(height: 28)
                    .accessibilityLabel("ODSign")
                    .padding(.top, 20)
                VStack(spacing: 0) {
                    Text("Do combinado")
                        .foregroundStyle(Color.white)
                    Text("ao assinado.")
                        .foregroundStyle(Theme.light)
                }
                .font(Font.custom(TypeRole.fontName, fixedSize: min(headline, 57)))
                .tracking(-0.25)
                .lineLimit(1)
                .minimumScaleFactor(0.6)
                .padding(.top, 28)
                .padding(.horizontal, 24)
                .accessibilityElement(children: .combine)
                .accessibilityAddTraits(.isHeader)
                Image("WelcomeArt")
                    .resizable()
                    .scaledToFit()
                    .frame(maxWidth: 520, maxHeight: .infinity)
                    .accessibilityHidden(true)
                VStack(spacing: 4) {
                    if let message = app.loginError {
                        NoticeBanner(message: message)
                            .padding(.bottom, 8)
                    }
                    // No fundo escuro, as cores invertidas do M3: o preenchido em branco com o texto escuro e o
                    // contornado em branco.
                    Button {
                        // Sem o cadastro público, os dois caminhos levam às opções de entrar.
                        open(app.authOptions.signup ? .start : .login)
                    } label: {
                        Text("Primeiros passos")
                            .foregroundStyle(Theme.ink)
                    }
                    .buttonStyle(WelcomeButtonStyle(filled: true))
                    .accessibilityIdentifier("welcome-start")
                    Button {
                        open(.login)
                    } label: {
                        Text("Já tenho uma conta")
                    }
                    .buttonStyle(WelcomeButtonStyle(filled: false))
                    .accessibilityIdentifier("welcome-login")
                }
                .frame(maxWidth: 520)
                .padding(.horizontal, 24)
                .padding(.bottom, 12)
            }
        }
        .preferredColorScheme(.dark)
        .task { await app.loadAuthOptions() }
        .sheet(item: $sheet, onDismiss: runAfterSheet) { mode in
            AuthOptionsSheet(mode: mode, marketing: $marketing, busy: busy, error: sheetError, open: openPage) { choice in
                choose(choice, from: mode)
            }
            .preferredColorScheme(.light)
            .environment(app)
        }
        .fullScreenCover(item: $entry) { entry in
            AuthFlowView(entry: entry, marketing: $marketing) {
                self.entry = nil
            }
            .preferredColorScheme(.light)
            .environment(app)
        }
        .sheet(item: $confirm, onDismiss: runAfterSheet) { pending in
            LinkPasswordView(confirmation: pending) { result in
                // O cadastro ou o código da verificação em duas etapas abrem depois de a janela da senha fechar.
                afterSheet = { Task { await handle(result) } }
                confirm = nil
            }
            .presentationDetents([.medium, .large])
            .preferredColorScheme(.light)
        }
        .sheet(item: $page) { page in
            SafariView(url: page.url).ignoresSafeArea()
                .preferredColorScheme(.light)
        }
    }

    private func open(_ mode: AuthSheetMode) {
        sheetError = nil
        sheet = mode
    }

    /// A página dos termos abre depois de fechar o painel (uma janela por vez).
    private func openPage(_ url: URL) {
        afterSheet = { page = WebPage(url: url) }
        sheet = nil
    }

    private func runAfterSheet() {
        let next = afterSheet
        afterSheet = nil
        busy = nil
        next?()
    }

    private func choose(_ choice: AuthOptionsSheet.Choice, from mode: AuthSheetMode) {
        switch choice {
        case .cancel:
            sheet = nil
        case .email:
            afterSheet = { entry = mode == .start ? .signup(email: "", identity: nil) : .login(email: "") }
            sheet = nil
        case .google(let clientId):
            Task { await google(clientId: clientId) }
        case .apple:
            Task { await appleSignIn() }
        }
    }

    private func google(clientId: String) async {
        sheetError = nil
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
            sheetError = FieldErrors(error).general ?? "Não foi possível entrar com o Google. Tente de novo."
        }
    }

    private func appleSignIn() async {
        sheetError = nil
        let authorization: ASAuthorization
        do {
            authorization = try await apple.request()
        } catch {
            if (error as? ASAuthorizationError)?.code != .canceled {
                sheetError = "A Apple não confirmou a entrada. Tente de novo."
            }
            return
        }
        guard let credential = authorization.credential as? ASAuthorizationAppleIDCredential,
              let tokenData = credential.identityToken, let token = String(data: tokenData, encoding: .utf8) else {
            sheetError = "A Apple não confirmou a entrada. Tente de novo."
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
            sheetError = FieldErrors(error).general ?? "Não foi possível entrar com a Apple. Tente de novo."
        }
    }

    /// O que o servidor respondeu ao Google ou à Apple: entra, pede a senha da conta para ligar, leva ao cadastro ou pede o
    /// código da verificação em duas etapas.
    private func handle(_ result: AuthResult, retry: (@Sendable (String) async throws -> AuthResult)? = nil) async {
        switch result {
        case .signedIn(let session):
            sheet = nil
            await app.finishSignIn(session)
        case .confirm(let email, let message):
            guard let retry else { return }
            let pending = LinkConfirmation(email: email, message: message, retry: retry)
            if sheet != nil {
                afterSheet = { confirm = pending }
                sheet = nil
            } else {
                confirm = pending
            }
        case .signup(let identity):
            present(.signup(email: identity.email, identity: identity))
        case .twoFactor(let challenge):
            present(.twoFactor(challenge))
        }
    }

    /// Abre as telas de e-mail em tela cheia depois de fechar o painel (uma janela por vez).
    private func present(_ next: AuthEntry) {
        if sheet != nil {
            afterSheet = { entry = next }
            sheet = nil
        } else {
            entry = next
        }
    }
}

/// Painel de baixo com as opções: Google, Apple (quando o servidor oferece) e o e-mail, a caixa das novidades, os termos
/// e Cancelar.
struct AuthOptionsSheet: View {
    enum Choice {
        case google(clientId: String)
        case apple
        case email
        case cancel
    }

    @Environment(AppModel.self) private var app
    let mode: AuthSheetMode
    @Binding var marketing: Bool
    let busy: String?
    let error: String?
    let open: (URL) -> Void
    let choose: (Choice) -> Void
    @State private var height: CGFloat = 520

    init(mode: AuthSheetMode, marketing: Binding<Bool>, busy: String?, error: String?, open: @escaping (URL) -> Void, choose: @escaping (Choice) -> Void) {
        self.mode = mode
        _marketing = marketing
        self.busy = busy
        self.error = error
        self.open = open
        self.choose = choose
    }

    var body: some View {
        let options = app.authOptions
        VStack(alignment: .leading, spacing: 8) {
            // Alça do painel de baixo do M3 (32 × 4).
            Capsule()
                .fill(Theme.onSurfaceVariant.opacity(0.4))
                .frame(width: 32, height: 4)
                .frame(maxWidth: .infinity)
                .padding(.top, 16)
                .padding(.bottom, 12)
                .accessibilityHidden(true)
            Text(mode == .start ? "Primeiros passos" : "Entrar")
                .textStyle(.headlineSmall)
                .foregroundStyle(Theme.onSurface)
                .accessibilityAddTraits(.isHeader)
                .padding(.bottom, 8)
            if let error {
                NoticeBanner(message: error)
                    .padding(.bottom, 4)
            }
            if let google = options.google {
                AuthProviderButton(title: "Continuar com Google", loading: busy == "google", identifier: "google-button") {
                    Image("GoogleLogo").resizable().scaledToFit()
                } action: {
                    choose(.google(clientId: google.clientId))
                }
            }
            if options.apple {
                AuthProviderButton(title: "Continuar com a Apple", loading: busy == "apple", identifier: "apple-button") {
                    Icon("Apple", size: 20).foregroundStyle(Color.black)
                } action: {
                    choose(.apple)
                }
            }
            AuthProviderButton(title: mode == .start ? "Continuar com um e-mail" : "Usar e-mail e senha", identifier: "email-button") {
                Icon(mode == .start ? "Mail" : "CircleUser", size: 20).foregroundStyle(Theme.onSurfaceVariant)
            } action: {
                choose(.email)
            }
            MarketingCheckbox(isOn: $marketing)
                .padding(.top, 8)
            TermsText(options: options, open: open)
            HStack {
                Spacer()
                Button("Cancelar") { choose(.cancel) }
                    .buttonStyle(.m3(.text))
            }
            .padding(.top, 4)
        }
        .disabled(busy != nil)
        .padding(.horizontal, 24)
        .padding(.bottom, 8)
        .frame(maxWidth: 560)
        .fixedSize(horizontal: false, vertical: true)
        .background(GeometryReader { proxy in
            Color.clear.preference(key: SheetHeightKey.self, value: proxy.size.height)
        })
        .onPreferenceChange(SheetHeightKey.self) { value in
            if value > 0 { height = value }
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .top)
        .background(Theme.surfaceContainerLowest.ignoresSafeArea())
        .presentationDetents([.height(height)])
        .presentationDragIndicator(.hidden)
        .presentationCornerRadius(Theme.Shape.extraLarge)
        .interactiveDismissDisabled(busy != nil)
    }
}

/// Botões das boas-vindas no fundo escuro (pílula de 40 com o alvo de 48): o preenchido em branco e o contornado em
/// branco, nas cores invertidas do M3.
struct WelcomeButtonStyle: ButtonStyle {
    let filled: Bool

    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .textStyle(.labelLarge)
            .foregroundStyle(Color.white)
            .padding(.horizontal, 24)
            .frame(maxWidth: .infinity, minHeight: Theme.buttonHeight)
            .background(Capsule().fill(filled ? Color.white : Color.clear))
            .overlay {
                if !filled {
                    Capsule().strokeBorder(Color.white.opacity(0.6), lineWidth: 1)
                }
            }
            .overlay(Capsule().fill((filled ? Theme.ink : Color.white).opacity(configuration.isPressed ? Theme.statePressed : 0)))
            .padding(.vertical, (Theme.touchTarget - Theme.buttonHeight) / 2)
            .contentShape(Rectangle())
            .animation(Theme.motionStandard, value: configuration.isPressed)
    }
}

private struct SheetHeightKey: PreferenceKey {
    static var defaultValue: CGFloat = 0
    static func reduce(value: inout CGFloat, nextValue: () -> CGFloat) {
        value = max(value, nextValue())
    }
}

/// As telas de e-mail em tela cheia: o cadastro ou o login, que trocam entre si pelo atalho do pé, e a nova senha por
/// cima.
struct AuthFlowView: View {
    @Environment(AppModel.self) private var app
    @State private var current: AuthEntry
    @State private var path: [AuthRoute] = []
    @Binding var marketing: Bool
    let close: () -> Void

    init(entry: AuthEntry, marketing: Binding<Bool>, close: @escaping () -> Void) {
        _current = State(initialValue: entry)
        _marketing = marketing
        self.close = close
    }

    var body: some View {
        NavigationStack(path: $path) {
            Group {
                switch current {
                case .signup(let email, let identity):
                    SignupView(initialEmail: email, identity: identity, marketing: $marketing, close: close) { existing in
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
        .tint(Theme.primary)
        .font(.m3(.bodyLarge))
    }
}
