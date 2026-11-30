import AuthenticationServices
import ODSignCore
import SwiftUI

/// Telas de entrar, criar conta e esqueci a senha, nas próprias telas do app (docs/modulos/app-login.md).
enum AuthRoute: Hashable {
    case forgot(email: String)
    case signup(email: String, identity: SignupIdentity?)
}

/// Login nas telas do app: e-mail e senha, Iniciar sessão com a Apple e Continuar com o Google (quando o servidor
/// oferece), Esqueci minha senha e Criar conta. Sem plano, preço ou compra (regras da App Store).
struct LoginView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.webAuthenticationSession) private var webAuthenticationSession
    @State private var path: [AuthRoute] = []
    @State private var email = ""
    @State private var password = ""
    @State private var errors = FieldErrors()
    @State private var loading = false
    @State private var confirm: LinkConfirmation?
    @State private var page: WebPage?

    var body: some View {
        NavigationStack(path: $path) {
            ScrollView {
                VStack(spacing: 20) {
                    Image("LogoHorizontal")
                        .resizable()
                        .scaledToFit()
                        .frame(height: 36)
                        .accessibilityLabel("ODSign")
                        .padding(.top, 24)
                        .padding(.bottom, 8)
                    AuthHeading(title: "Entre no ODSign", subtitle: "Envie documentos para assinatura e acompanhe cada destinatário.")
                    if let message = errors.general ?? app.loginError {
                        NoticeBanner(message: message)
                    }
                    AuthField(label: "E-mail", text: $email, placeholder: "voce@empresa.com.br", error: errors["email"], keyboard: .emailAddress, content: .username, capitalization: .never, identifier: "login-email")
                    AuthField(label: "Senha", text: $password, secure: true, error: errors["password"], content: .password, identifier: "login-password")
                    HStack {
                        Spacer()
                        Button("Esqueci minha senha") {
                            path.append(.forgot(email: email))
                        }
                        .font(.subheadline.weight(.semibold))
                        .foregroundStyle(Theme.accent)
                        .accessibilityIdentifier("forgot-password")
                    }
                    AuthPrimaryButton(title: "Entrar", loading: loading, identifier: "login-button") {
                        Task { await signIn() }
                    }
                    externalButtons
                    if app.authOptions.signup {
                        HStack(spacing: 4) {
                            Text("Ainda não tem conta?")
                                .foregroundStyle(Theme.ink700)
                            Button("Criar conta") {
                                path.append(.signup(email: email, identity: nil))
                            }
                            .fontWeight(.semibold)
                            .foregroundStyle(Theme.accent)
                            .accessibilityIdentifier("signup-button")
                        }
                        .font(.subheadline)
                    }
                    Button("Precisa de ajuda para entrar?") {
                        page = WebPage(url: URL(string: "https://docs.odsign.com.br")!)
                    }
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.accent)
                }
                .padding(.horizontal, 24)
                .padding(.bottom, 24)
                .frame(maxWidth: 520)
                .frame(maxWidth: .infinity)
            }
            .scrollDismissesKeyboard(.interactively)
            .background(Color.white.ignoresSafeArea())
            .navigationDestination(for: AuthRoute.self) { route in
                switch route {
                case .forgot(let prefill):
                    ForgotPasswordView(initialEmail: prefill)
                case .signup(let prefill, let identity):
                    SignupView(initialEmail: prefill, identity: identity) { existing in
                        email = existing
                        path.removeAll()
                    }
                }
            }
        }
        .tint(Theme.accent)
        .task { await app.loadAuthOptions() }
        .sheet(item: $page) { page in
            SafariView(url: page.url).ignoresSafeArea()
        }
        .sheet(item: $confirm) { pending in
            LinkPasswordView(confirmation: pending) { result in
                confirm = nil
                Task { await handle(result) }
            }
            .presentationDetents([.medium, .large])
        }
    }

    @ViewBuilder
    private var externalButtons: some View {
        if app.authOptions.apple || app.authOptions.google != nil {
            HStack(spacing: 12) {
                Rectangle().fill(Theme.linha).frame(height: 1)
                Text("ou").font(.subheadline).foregroundStyle(Theme.ink500)
                Rectangle().fill(Theme.linha).frame(height: 1)
            }
            .padding(.vertical, 4)
        }
        if app.authOptions.apple {
            SignInWithAppleButton(.signIn) { request in
                request.requestedScopes = [.fullName, .email]
            } onCompletion: { result in
                Task { await apple(result) }
            }
            .signInWithAppleButtonStyle(.black)
            .frame(height: 50)
            .clipShape(RoundedRectangle(cornerRadius: Theme.radiusControl))
            .accessibilityIdentifier("apple-button")
        }
        if let google = app.authOptions.google {
            Button {
                Task { await googleSignIn(clientId: google.clientId) }
            } label: {
                Text("Continuar com o Google")
            }
            .buttonStyle(SecondaryButtonStyle())
            .disabled(loading)
            .accessibilityIdentifier("google-button")
        }
    }

    private func signIn() async {
        errors = FieldErrors()
        app.loginError = nil
        guard !email.trimmingCharacters(in: .whitespaces).isEmpty, !password.isEmpty else {
            errors.general = "Informe o e-mail e a senha."
            return
        }
        loading = true
        defer { loading = false }
        do {
            await handle(try await app.login(email: email, password: password))
        } catch {
            errors = FieldErrors(error)
        }
    }

    private func googleSignIn(clientId: String) async {
        errors = FieldErrors()
        loading = true
        defer { loading = false }
        do {
            guard let token = try await app.googleIdToken(clientId: clientId, session: webAuthenticationSession) else { return }
            let device = AppConfig.deviceUpdate
            let api = app.api
            await handle(try await api.google(idToken: token, device: device), retry: { password in
                try await api.google(idToken: token, password: password, device: device)
            })
        } catch {
            errors = FieldErrors(error)
        }
    }

    private func apple(_ result: Result<ASAuthorization, Error>) async {
        errors = FieldErrors()
        switch result {
        case .failure(let error):
            if (error as? ASAuthorizationError)?.code != .canceled {
                errors.general = "A Apple não confirmou a entrada. Tente de novo."
            }
        case .success(let authorization):
            guard let credential = authorization.credential as? ASAuthorizationAppleIDCredential,
                  let tokenData = credential.identityToken, let token = String(data: tokenData, encoding: .utf8) else {
                errors.general = "A Apple não confirmou a entrada. Tente de novo."
                return
            }
            let code = credential.authorizationCode.flatMap { String(data: $0, encoding: .utf8) }
            let first = credential.fullName?.givenName
            let last = credential.fullName?.familyName
            let device = AppConfig.deviceUpdate
            let api = app.api
            loading = true
            defer { loading = false }
            do {
                await handle(try await api.apple(identityToken: token, authorizationCode: code, firstName: first, lastName: last, device: device), retry: { password in
                    try await api.apple(identityToken: token, authorizationCode: code, firstName: first, lastName: last, password: password, device: device)
                })
            } catch {
                errors = FieldErrors(error)
            }
        }
    }

    /// O que o servidor respondeu: entra, pede a senha da conta para ligar o Google ou a Apple, ou leva ao cadastro.
    private func handle(_ result: AuthResult, retry: (@Sendable (String) async throws -> AuthResult)? = nil) async {
        switch result {
        case .signedIn(let session):
            await app.finishSignIn(session)
        case .confirm(let email, let message):
            if let retry {
                confirm = LinkConfirmation(email: email, message: message, retry: retry)
            }
        case .signup(let identity):
            path.append(.signup(email: identity.email, identity: identity))
        }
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
            VStack(spacing: 20) {
                AuthHeading(title: "Confirme que é você", subtitle: confirmation.message)
                if let message = errors.general {
                    NoticeBanner(message: message)
                }
                AuthField(label: "Senha da conta \(confirmation.email)", text: $password, secure: true, error: errors["password"], content: .password, identifier: "link-password")
                AuthPrimaryButton(title: "Confirmar e entrar", loading: loading) {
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
                Spacer()
            }
            .padding(24)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    Button("Cancelar") { dismiss() }
                }
            }
        }
    }
}

/// Conta ou usuário parado: sem caminho de contratação (o app não vende), só o aviso para falar com o administrador.
struct InactiveView: View {
    @Environment(AppModel.self) private var app
    let message: String
    @State private var retrying = false

    init(message: String) {
        self.message = message
    }

    var body: some View {
        VStack(spacing: 20) {
            Spacer()
            Icon("Lock", size: 48)
                .foregroundStyle(Theme.ink500)
            Text("Acesso suspenso")
                .font(.title.weight(.semibold))
                .foregroundStyle(Theme.ink900)
            Text(message)
                .font(.body)
                .foregroundStyle(Theme.ink700)
                .multilineTextAlignment(.center)
            Spacer()
            Button {
                retrying = true
                Task {
                    await app.retryInactive()
                    retrying = false
                }
            } label: {
                if retrying { ProgressView().tint(.white) } else { Text("Tentar de novo") }
            }
            .buttonStyle(PrimaryButtonStyle())
            Button("Sair desta conta") {
                Task { await app.signOut() }
            }
            .buttonStyle(SecondaryButtonStyle())
        }
        .padding(24)
        .background(Color.white.ignoresSafeArea())
    }
}

/// Bloqueio por Face ID (opcional, em Conta): aparece ao abrir o app depois de um tempo fora.
struct LockView: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        VStack(spacing: 20) {
            Spacer()
            Image("Symbol")
                .resizable()
                .scaledToFit()
                .frame(width: 64, height: 64)
                .accessibilityHidden(true)
            Text("ODSign bloqueado")
                .font(.title2.weight(.semibold))
                .foregroundStyle(Theme.ink900)
            Text("Use o \(app.biometryName) para ver os seus envelopes.")
                .font(.body)
                .foregroundStyle(Theme.ink700)
                .multilineTextAlignment(.center)
            Spacer()
            Button("Desbloquear") {
                Task { await app.unlock() }
            }
            .buttonStyle(PrimaryButtonStyle())
        }
        .padding(24)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(Color.white.ignoresSafeArea())
        .task { await app.unlock() }
    }
}
