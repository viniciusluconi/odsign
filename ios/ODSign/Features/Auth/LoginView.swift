import AuthenticationServices
import ODSignCore
import SwiftUI

/// Entrar, na moldura da entrada: o Google e a Apple sempre à vista e um campo só, de e-mail ou número de telefone, como no
/// site (docs/modulos/login-telefone.md). Com o e-mail reconhecido, a senha desliza por baixo (POST /api/app/auth/login); com
/// o telefone, Continuar leva ao código pelo WhatsApp ou por SMS, sem senha. Sem o telefone nas opções do servidor, o campo é
/// só do e-mail e a senha já aparece.
struct LoginView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.webAuthenticationSession) private var webAuthenticationSession
    @Environment(\.accessibilityReduceMotion) private var reduceMotion
    @State private var login: String
    /// O texto do campo já com a máscara, para reconhecer o que a pessoa digitou depois dele.
    @State private var shown: String
    @State private var password = ""
    @State private var passwordOpen: Bool
    @State private var errors = FieldErrors()
    @State private var loading = false
    @State private var external = ExternalSignIn()
    let close: () -> Void
    let forgot: (String) -> Void
    let signup: (String, SignupIdentity?) -> Void
    /// O código foi pedido para este número (com o "+" e o código do país).
    let phoneCode: (String, PhoneCodeSent) -> Void
    /// A conta usa a verificação em duas etapas: abre a tela do código.
    let twoFactor: (TwoFactorChallenge) -> Void

    init(initialEmail: String, close: @escaping () -> Void, forgot: @escaping (String) -> Void, signup: @escaping (String, SignupIdentity?) -> Void, phoneCode: @escaping (String, PhoneCodeSent) -> Void, twoFactor: @escaping (TwoFactorChallenge) -> Void) {
        _login = State(initialValue: initialEmail)
        _shown = State(initialValue: initialEmail)
        _passwordOpen = State(initialValue: EmailAddress.isValid(initialEmail))
        self.close = close
        self.forgot = forgot
        self.signup = signup
        self.phoneCode = phoneCode
        self.twoFactor = twoFactor
    }

    private var phones: Bool { app.authOptions.acceptsPhone }
    private var isPhone: Bool { phones && LoginIdentifier.isPhone(login) }
    /// A senha está à vista; sem o telefone nas opções, sempre.
    private var showsPassword: Bool { !phones || passwordOpen }
    private var email: String { isPhone ? "" : login.trimmingCharacters(in: .whitespaces) }

    private var ready: Bool {
        !login.trimmingCharacters(in: .whitespaces).isEmpty && (!showsPassword || !password.isEmpty) && external.busy == nil
    }

    /// A máscara entra depois da tecla: o campo do SwiftUI não mostra o texto trocado enquanto ele o entrega.
    private func typed(_ value: String) {
        guard value != shown else { return }
        shown = phones ? LoginIdentifier.typing(value, previous: shown) : value
        if shown != value { login = shown }
        errors.values["email"] = nil
        settle()
    }

    var body: some View {
        AuthScreen(leading: .close, action: close, title: "Entre na sua conta do ODSign") {
            if let message = errors.general ?? external.error ?? app.loginError {
                Callout(message)
            }
            if app.authOptions.google != nil || app.authOptions.apple {
                VStack(spacing: 0) {
                    RowDivider(leading: 0)
                    ExternalOptionRows(options: app.authOptions, busy: external.busy, google: { client in
                        start()
                        Task { await external.google(clientId: client, app: app, session: webAuthenticationSession, route: route) }
                    }, apple: {
                        start()
                        Task { await external.apple(app: app, route: route) }
                    })
                }
                .padding(.horizontal, -24)
                .disabled(loading || external.busy != nil)
            }
            VStack(spacing: 0) {
                OutlinedField(phones ? "E-mail ou número de telefone" : "E-mail", text: $login, error: errors["email"], keyboard: .emailAddress, content: .username, capitalization: .never, identifier: "login-email")
                // Fechada, a senha continua na tela, sem altura: o iPhone preenche o e-mail e a senha salvos de uma vez.
                OutlinedField("Senha", text: $password, error: errors["password"], secure: true, content: .password, identifier: "login-password")
                    .padding(.top, 16)
                    .frame(height: showsPassword ? nil : 0, alignment: .top)
                    .clipped()
                    .opacity(showsPassword ? 1 : 0.02)
                    .allowsHitTesting(showsPassword)
                    .accessibilityHidden(!showsPassword)
            }
            .submitLabel(.go)
            .onSubmit {
                if ready { Task { await submit() } }
            }
            AuthTextLink(title: "Esqueceu a senha?", identifier: "forgot-password") {
                forgot(email)
            }
            .padding(.top, -12)
            AuthActions(showsPassword ? "Entrar" : "Continuar", enabled: ready, loading: loading, identifier: "login-button") {
                Task { await submit() }
            }
        } footer: {
            if app.authOptions.signup {
                AuthFooterLink(title: "Crie uma conta nova", identifier: "signup-button") {
                    signup(email, nil)
                }
            }
        }
        .onChange(of: login) { _, value in typed(value) }
        .onChange(of: password) { _, value in
            errors.values["password"] = nil
            if !value.isEmpty { settle() }
        }
        .linkPassword(external, app: app, route: route)
    }

    /// A senha abre com o e-mail reconhecido, continua aberta enquanto ele é corrigido e fecha com um telefone.
    private func settle() {
        let open = isPhone ? false : passwordOpen || !password.isEmpty || EmailAddress.isValid(login)
        guard open != passwordOpen else { return }
        withAnimation(reduceMotion ? nil : .easeOut(duration: 0.25)) {
            passwordOpen = open
        }
    }

    private func start() {
        errors = FieldErrors()
        external.error = nil
        app.loginError = nil
    }

    private func submit() async {
        guard !loading else { return }
        start()
        if phones, let problem = LoginIdentifier.problem(login, phones: true) {
            errors.values["email"] = problem
            return
        }
        loading = true
        defer { loading = false }
        if isPhone {
            await askForCode()
        } else if password.isEmpty {
            settle()
        } else {
            await signIn()
        }
    }

    private func askForCode() async {
        guard let phone = PhoneNumber.sendable(login) else { return }
        do {
            phoneCode(phone, try await app.api.requestPhoneCode(phone: phone))
        } catch {
            errors = FieldErrors(error)
            // O erro do número (limite de pedidos) aparece no campo da tela.
            if let message = errors.values.removeValue(forKey: "phone") { errors.values["email"] = message }
        }
    }

    private func signIn() async {
        do {
            switch try await app.login(email: login, password: password) {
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

    /// O Google ou a Apple: sem conta com o e-mail, o cadastro; com as duas etapas, o código.
    private func route(_ result: AuthResult) {
        switch result {
        case .signup(let identity):
            signup(identity.email, identity)
        case .twoFactor(let challenge):
            twoFactor(challenge)
        case .signedIn, .confirm:
            break
        }
    }
}
