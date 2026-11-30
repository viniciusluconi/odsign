import ODSignCore
import SwiftUI

/// Entrar com e-mail e senha (POST /api/app/auth/login), na moldura das telas de e-mail: "Esqueceu a senha?" e, no pé,
/// "Crie uma conta nova". O Google e a Apple ficam no painel da tela de boas-vindas.
struct LoginView: View {
    @Environment(AppModel.self) private var app
    @State private var email: String
    @State private var password = ""
    @State private var errors = FieldErrors()
    @State private var loading = false
    let close: () -> Void
    let forgot: (String) -> Void
    let signup: (String) -> Void

    init(initialEmail: String, close: @escaping () -> Void, forgot: @escaping (String) -> Void, signup: @escaping (String) -> Void) {
        _email = State(initialValue: initialEmail)
        self.close = close
        self.forgot = forgot
        self.signup = signup
    }

    private var ready: Bool {
        !email.trimmingCharacters(in: .whitespaces).isEmpty && !password.isEmpty
    }

    var body: some View {
        AuthScreen(leading: .close, action: close) {
            AuthHeading(title: "Entre na sua conta do ODSign")
            if let message = errors.general ?? app.loginError {
                NoticeBanner(message: message)
            }
            AuthField(label: "E-mail", text: $email, error: errors["email"], keyboard: .emailAddress, content: .username, capitalization: .never, identifier: "login-email")
            AuthField(label: "Senha", text: $password, secure: true, error: errors["password"], content: .password, identifier: "login-password")
            AuthPrimaryButton(title: "Entrar", enabled: ready, loading: loading, identifier: "login-button") {
                Task { await signIn() }
            }
            .padding(.top, 8)
            AuthTextLink(title: "Esqueceu a senha?", identifier: "forgot-password") {
                forgot(email)
            }
            .padding(.top, 4)
        } footer: {
            if app.authOptions.signup {
                AuthFooterLink(title: "Crie uma conta nova", identifier: "signup-button") {
                    signup(email)
                }
            }
        }
    }

    private func signIn() async {
        errors = FieldErrors()
        app.loginError = nil
        loading = true
        defer { loading = false }
        do {
            switch try await app.login(email: email, password: password) {
            case .signedIn(let session):
                await app.finishSignIn(session)
            case .confirm, .signup:
                break
            }
        } catch {
            errors = FieldErrors(error)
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
        AuthScreen(leading: .close, action: { dismiss() }) {
            AuthHeading(title: "Confirme que é você", subtitle: confirmation.message)
            if let message = errors.general {
                NoticeBanner(message: message)
            }
            AuthField(label: "Senha da conta \(confirmation.email)", text: $password, secure: true, error: errors["password"], content: .password, identifier: "link-password")
            AuthPrimaryButton(title: "Confirmar e entrar", enabled: !password.isEmpty, loading: loading) {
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
            .padding(.top, 8)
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
            .buttonStyle(PillButtonStyle())
            Button("Sair desta conta") {
                Task { await app.signOut() }
            }
            .buttonStyle(PillButtonStyle(kind: .secondary))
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
            .buttonStyle(PillButtonStyle())
        }
        .padding(24)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(Color.white.ignoresSafeArea())
        .task { await app.unlock() }
    }
}
