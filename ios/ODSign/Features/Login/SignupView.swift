import ODSignCore
import SwiftUI

/// Criar conta nas telas do app, nas mesmas três etapas do site: e-mail, dados com o celular e o código por SMS. Vindo
/// do Google ou da Apple (`identity`), o e-mail já está confirmado e a senha não é pedida. A conta nasce no plano do
/// cadastro, que o app não mostra (regras da App Store).
struct SignupView: View {
    enum Step {
        case email, details, code
    }

    @Environment(AppModel.self) private var app
    let identity: SignupIdentity?
    /// E-mail que já tem conta: volta ao login com ele preenchido.
    let goToLogin: (String) -> Void

    @State private var step: Step = .email
    @State private var email: String
    @State private var marketing = false
    @State private var signup: String?
    @State private var withIdentity = false
    @State private var firstName: String
    @State private var lastName: String
    @State private var company = ""
    @State private var phone = ""
    @State private var password = ""
    @State private var code = ""
    @State private var sent: CodeSent?
    @State private var errors = FieldErrors()
    @State private var existing: String?
    @State private var loading = false
    @State private var resending = false
    @State private var page: WebPage?

    init(initialEmail: String, identity: SignupIdentity?, goToLogin: @escaping (String) -> Void) {
        self.identity = identity
        self.goToLogin = goToLogin
        _email = State(initialValue: identity?.email ?? initialEmail.trimmingCharacters(in: .whitespaces))
        _firstName = State(initialValue: identity?.firstName ?? "")
        _lastName = State(initialValue: identity?.lastName ?? "")
    }

    var body: some View {
        ScrollView {
            VStack(spacing: 20) {
                Text("Etapa \(stepNumber) de 3")
                    .font(.footnote.weight(.semibold))
                    .foregroundStyle(Theme.accent)
                    .frame(maxWidth: .infinity, alignment: .leading)
                if let existing {
                    NoticeBanner(message: "O e-mail \(existing) já tem conta no ODSign.", tone: .info, actionTitle: "Entrar com ele") {
                        goToLogin(existing)
                    }
                } else if let message = errors.general {
                    NoticeBanner(message: message)
                }
                switch step {
                case .email: emailStep
                case .details: detailsStep
                case .code: codeStep
                }
            }
            .padding(24)
            .frame(maxWidth: 520)
            .frame(maxWidth: .infinity)
        }
        .scrollDismissesKeyboard(.interactively)
        .background(Color.white.ignoresSafeArea())
        .navigationTitle("Criar conta")
        .navigationBarTitleDisplayMode(.inline)
        .sheet(item: $page) { page in
            SafariView(url: page.url).ignoresSafeArea()
        }
        .task {
            // Vindo do Google ou da Apple, a etapa do e-mail já está feita.
            if identity != nil && signup == nil {
                await start()
            }
        }
    }

    private var stepNumber: Int {
        switch step {
        case .email: return 1
        case .details: return 2
        case .code: return 3
        }
    }

    private var emailStep: some View {
        VStack(spacing: 20) {
            AuthHeading(title: "Experimente o ODSign", subtitle: "Comece com o seu e-mail de trabalho.")
            AuthField(label: "E-mail", text: $email, placeholder: "voce@empresa.com.br", error: errors["email"], keyboard: .emailAddress, content: .emailAddress, capitalization: .never, identifier: "signup-email")
            Toggle(isOn: $marketing) {
                Text("Quero receber novidades do ODSign por e-mail")
                    .font(.subheadline)
                    .foregroundStyle(Theme.ink700)
            }
            .tint(Theme.accent)
            AuthPrimaryButton(title: "Continuar", loading: loading, identifier: "signup-continue") {
                Task { await start() }
            }
            terms
        }
    }

    private var detailsStep: some View {
        VStack(spacing: 20) {
            AuthHeading(title: "Seus dados", subtitle: "Vamos enviar um código por SMS para confirmar o seu celular.")
            HStack(spacing: 6) {
                Icon("Mail", size: 16).foregroundStyle(Theme.ink500)
                Text(email).font(.subheadline).foregroundStyle(Theme.ink700)
                Spacer()
            }
            AuthField(label: "Nome", text: $firstName, error: errors["first_name"], content: .givenName, capitalization: .words, identifier: "signup-first-name")
            AuthField(label: "Sobrenome", text: $lastName, error: errors["last_name"], content: .familyName, capitalization: .words, identifier: "signup-last-name")
            AuthField(label: "Empresa (opcional)", text: $company, error: errors["company"], content: .organizationName, capitalization: .words, identifier: "signup-company")
            AuthField(label: "Celular com DDD", text: Binding(get: { phone }, set: { phone = PhoneNumber.typing($0) }), placeholder: "(11) 91234-5678", error: errors["phone"], keyboard: .phonePad, content: .telephoneNumber, identifier: "signup-phone")
            if !withIdentity {
                AuthField(label: "Senha", text: $password, placeholder: "Pelo menos \(app.authOptions.passwordMin) caracteres", secure: true, error: errors["password"], content: .newPassword, identifier: "signup-password")
            }
            AuthPrimaryButton(title: "Enviar código por SMS", loading: loading, identifier: "signup-send-code") {
                Task { await sendDetails() }
            }
            terms
        }
    }

    private var codeStep: some View {
        VStack(spacing: 20) {
            AuthHeading(title: "Confirme o seu celular", subtitle: sent.map { "\($0.message) Ele vale por \($0.ttl) minutos." })
            AuthField(label: "Código", text: Binding(get: { code }, set: { code = String($0.filter(\.isNumber).prefix(6)) }), placeholder: "000000", error: errors["code"], keyboard: .numberPad, content: .oneTimeCode, identifier: "signup-code")
            AuthPrimaryButton(title: "Criar conta", loading: loading, identifier: "signup-verify") {
                Task { await verify() }
            }
            ResendCodeButton(seconds: sent?.resendIn ?? 60, sending: resending) {
                Task { await resend() }
            }
            Button("Alterar o celular ou os dados") {
                errors = FieldErrors()
                step = .details
            }
            .font(.subheadline.weight(.medium))
            .foregroundStyle(Theme.accent)
        }
    }

    @ViewBuilder
    private var terms: some View {
        let options = app.authOptions
        if options.termsUrl != nil || options.privacyUrl != nil {
            VStack(spacing: 4) {
                Text("Ao criar a conta, você concorda com os")
                HStack(spacing: 4) {
                    if let terms = options.termsUrl.flatMap({ URL(string: $0) }) {
                        Button("Termos de uso") { page = WebPage(url: terms) }
                    }
                    if options.termsUrl != nil && options.privacyUrl != nil {
                        Text("e a")
                    }
                    if let privacy = options.privacyUrl.flatMap({ URL(string: $0) }) {
                        Button("Política de privacidade") { page = WebPage(url: privacy) }
                    }
                }
            }
            .font(.footnote)
            .foregroundStyle(Theme.ink500)
            .tint(Theme.accent)
            .multilineTextAlignment(.center)
        }
    }

    // MARK: - Etapas

    private func start() async {
        errors = FieldErrors()
        existing = nil
        if identity == nil && email.trimmingCharacters(in: .whitespaces).isEmpty {
            errors.values["email"] = "Informe o seu e-mail."
            return
        }
        loading = true
        defer { loading = false }
        do {
            let started = try await app.api.startSignup(email: email.trimmingCharacters(in: .whitespaces), marketing: marketing, identity: identity?.identity)
            signup = started.signup
            email = started.email
            withIdentity = started.identity
            step = .details
        } catch let error as APIError where error.code == "exists" {
            existing = email.trimmingCharacters(in: .whitespaces).lowercased()
        } catch {
            errors = FieldErrors(error)
        }
    }

    private func sendDetails() async {
        guard let signup else { return restart() }
        errors = FieldErrors()
        loading = true
        defer { loading = false }
        do {
            let details = SignupDetails(firstName: firstName, lastName: lastName, company: company.isEmpty ? nil : company, phone: phone, password: withIdentity ? nil : password)
            sent = try await app.api.signupDetails(signup: signup, details: details)
            code = ""
            step = .code
        } catch {
            handle(error)
        }
    }

    private func resend() async {
        guard let signup else { return restart() }
        resending = true
        defer { resending = false }
        do {
            sent = try await app.api.resendSignupCode(signup: signup)
            errors = FieldErrors()
        } catch {
            handle(error)
        }
    }

    private func verify() async {
        guard let signup else { return restart() }
        errors = FieldErrors()
        guard code.count == 6 else {
            errors.values["code"] = "Digite os 6 números do código."
            return
        }
        loading = true
        defer { loading = false }
        do {
            let result = try await app.api.verifySignup(signup: signup, code: code, device: AppConfig.deviceUpdate)
            if let session = result.session {
                await app.finishSignIn(session)
            }
        } catch {
            handle(error)
        }
    }

    /// Cadastro vencido volta ao começo; a confirmação do Google ou da Apple vencida pede uma senha.
    private func handle(_ error: Error) {
        let code = (error as? APIError)?.code
        errors = FieldErrors(error)
        if code == "expired" {
            restart(message: (error as? APIError)?.message)
        } else if code == "identity_expired" {
            withIdentity = false
            step = .details
        }
    }

    private func restart(message: String? = nil) {
        signup = nil
        sent = nil
        step = .email
        errors = FieldErrors()
        errors.general = message ?? "O cadastro expirou. Comece de novo."
    }
}
