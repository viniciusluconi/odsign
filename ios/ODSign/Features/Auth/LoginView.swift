import ODSignCore
import SwiftUI

/// Entrar com e-mail e senha (POST /api/app/auth/login), na moldura da entrada: os campos contornados, "Esqueceu a
/// senha?" e, no pé, "Criar conta" e "Entrar". O Google e a Apple ficam na folha das boas-vindas.
struct LoginView: View {
    @Environment(AppModel.self) private var app
    @State private var email: String
    @State private var password = ""
    @State private var errors = FieldErrors()
    @State private var loading = false
    let close: () -> Void
    let forgot: (String) -> Void
    let signup: (String) -> Void
    /// A conta usa a verificação em duas etapas: abre a tela do código.
    let twoFactor: (TwoFactorChallenge) -> Void

    init(initialEmail: String, close: @escaping () -> Void, forgot: @escaping (String) -> Void, signup: @escaping (String) -> Void, twoFactor: @escaping (TwoFactorChallenge) -> Void) {
        _email = State(initialValue: initialEmail)
        self.close = close
        self.forgot = forgot
        self.signup = signup
        self.twoFactor = twoFactor
    }

    private var ready: Bool {
        !email.trimmingCharacters(in: .whitespaces).isEmpty && !password.isEmpty
    }

    var body: some View {
        AuthScreen(leading: .close, action: close, title: "Fazer login", subtitle: "Use a sua conta do ODSign") {
            if let message = errors.general ?? app.loginError {
                Callout(message)
            }
            VStack(spacing: 16) {
                OutlinedField("E-mail", text: $email, error: errors["email"], keyboard: .emailAddress, content: .username, capitalization: .never, identifier: "login-email")
                OutlinedField("Senha", text: $password, error: errors["password"], secure: true, content: .password, identifier: "login-password")
            }
            AuthTextLink(title: "Esqueceu a senha?", identifier: "forgot-password") {
                forgot(email)
            }
            .padding(.top, -12)
            if app.authOptions.signup {
                AuthActions("Entrar", enabled: ready, loading: loading, identifier: "login-button", action: {
                    Task { await signIn() }
                }, secondaryTitle: "Criar conta", secondaryIdentifier: "signup-button", secondary: {
                    signup(email)
                })
            } else {
                AuthActions("Entrar", enabled: ready, loading: loading, identifier: "login-button") {
                    Task { await signIn() }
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
            case .twoFactor(let challenge):
                password = ""
                twoFactor(challenge)
            case .confirm, .signup:
                break
            }
        } catch {
            errors = FieldErrors(error)
        }
    }
}
