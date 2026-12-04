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
    @Binding var marketing: Bool
    let close: () -> Void
    /// E-mail que já tem conta (ou o atalho do pé): vai ao login com ele preenchido.
    let goToLogin: (String) -> Void

    @State private var step: Step = .email
    @State private var email: String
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
    @State private var resends = 0
    @State private var page: WebPage?

    init(initialEmail: String, identity: SignupIdentity?, marketing: Binding<Bool>, close: @escaping () -> Void, goToLogin: @escaping (String) -> Void) {
        self.identity = identity
        _marketing = marketing
        self.close = close
        self.goToLogin = goToLogin
        _email = State(initialValue: identity?.email ?? initialEmail.trimmingCharacters(in: .whitespaces))
        _firstName = State(initialValue: identity?.firstName ?? "")
        _lastName = State(initialValue: identity?.lastName ?? "")
    }

    var body: some View {
        AuthScreen(leading: leading, action: back) {
            switch step {
            case .email:
                if identity != nil {
                    if signup == nil && (loading || (errors.general == nil && existing == nil)) {
                        CircularProgress()
                            .frame(maxWidth: .infinity)
                            .padding(.top, 40)
                    } else {
                        banners
                        AuthPrimaryButton(title: "Tentar de novo", identifier: "signup-retry") {
                            Task { await start() }
                        }
                    }
                } else {
                    emailStep
                }
            case .details: detailsStep
            case .code: codeStep
            }
        } footer: {
            if step == .email && identity == nil {
                AuthFooterLink(title: "Entrar em uma conta existente", identifier: "signup-login") {
                    goToLogin(email.trimmingCharacters(in: .whitespaces))
                }
            }
        }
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

    private var leading: AuthLeading {
        switch step {
        case .email: return .close
        case .details: return identity == nil ? .back : .close
        case .code: return .back
        }
    }

    private func back() {
        errors = FieldErrors()
        switch step {
        case .email: close()
        case .details: if identity == nil { step = .email } else { close() }
        case .code: step = .details
        }
    }

    /// "Etapa 2 de 3" acima do título, em label-large na primária.
    private func stepHint(_ number: Int) -> some View {
        Text("Etapa \(number) de 3")
            .textStyle(.labelLarge)
            .foregroundStyle(Theme.primary)
            .padding(.bottom, -16)
    }

    @ViewBuilder
    private var banners: some View {
        if let existing {
            NoticeBanner(message: "O e-mail \(existing) já tem conta no ODSign.", tone: .info, actionTitle: "Entrar com ele") {
                goToLogin(existing)
            }
        } else if let message = errors.general {
            NoticeBanner(message: message)
        }
    }

    private var emailStep: some View {
        VStack(alignment: .leading, spacing: 24) {
            AuthHeading(title: "Olá! Boas-vindas ao ODSign", subtitle: "Insira seu e-mail para começar")
            banners
            AuthField(label: "E-mail", text: $email, error: errors["email"], keyboard: .emailAddress, content: .emailAddress, capitalization: .never, identifier: "signup-email")
            MarketingCheckbox(isOn: $marketing)
            AuthPrimaryButton(title: "Continuar", enabled: !email.trimmingCharacters(in: .whitespaces).isEmpty, loading: loading, identifier: "signup-continue") {
                Task { await start() }
            }
            TermsText(options: app.authOptions) { url in page = WebPage(url: url) }
        }
    }

    private var detailsStep: some View {
        VStack(alignment: .leading, spacing: 24) {
            stepHint(2)
            AuthHeading(title: "Seus dados", subtitle: "Vamos enviar um código por SMS para confirmar o seu celular.")
            banners
            // O e-mail da etapa 1, como o chip da conta nas telas do Google.
            HStack(spacing: 8) {
                Icon("Mail", size: 18).foregroundStyle(Theme.onSurfaceVariant)
                Text(email)
                    .textStyle(.labelLarge)
                    .foregroundStyle(Theme.onSurface)
                    .lineLimit(1)
            }
            .padding(.horizontal, 12)
            .frame(minHeight: 32)
            .overlay(Capsule().strokeBorder(Theme.outlineVariant, lineWidth: 1))
            AuthField(label: "Nome", text: $firstName, error: errors["first_name"], content: .givenName, capitalization: .words, identifier: "signup-first-name")
            AuthField(label: "Sobrenome", text: $lastName, error: errors["last_name"], content: .familyName, capitalization: .words, identifier: "signup-last-name")
            AuthField(label: "Empresa (opcional)", text: $company, error: errors["company"], content: .organizationName, capitalization: .words, identifier: "signup-company")
            AuthField(label: "Celular com DDD", text: Binding(get: { phone }, set: { phone = PhoneNumber.typing($0) }), error: errors["phone"], keyboard: .phonePad, content: .telephoneNumber, identifier: "signup-phone")
            if !withIdentity {
                AuthField(label: "Senha (pelo menos \(app.authOptions.passwordMin) caracteres)", text: $password, secure: true, error: errors["password"], content: .newPassword, identifier: "signup-password")
            }
            AuthPrimaryButton(title: "Enviar código por SMS", enabled: detailsReady, loading: loading, identifier: "signup-send-code") {
                Task { await sendDetails() }
            }
            .padding(.top, 8)
            TermsText(options: app.authOptions) { url in page = WebPage(url: url) }
        }
    }

    private var detailsReady: Bool {
        let filled = [firstName, lastName, phone].allSatisfy { !$0.trimmingCharacters(in: .whitespaces).isEmpty }
        return filled && (withIdentity || !password.isEmpty)
    }

    /// Código por SMS no desenho das telas de verificação do Google: ícone, título, a frase com o celular mascarado,
    /// as seis caixas, Criar conta, Reenviar código com a contagem e, em "Tentar de outra forma", voltar aos dados.
    private var codeStep: some View {
        VStack(alignment: .leading, spacing: 24) {
            stepHint(3)
            VerificationHeader(icon: "MessageSquareText", title: "Confirme o seu celular", message: sent.map { "\($0.message) Ele vale por \($0.ttl) minutos." }, highlight: sent?.masked)
            banners
            VerificationCodeField(code: $code, error: errors["code"], identifier: "signup-code")
            VStack(alignment: .leading, spacing: 0) {
                AuthPrimaryButton(title: "Criar conta", enabled: code.count == 6, loading: loading, identifier: "signup-verify") {
                    Task { await verify() }
                }
                ResendCodeButton(seconds: sent?.resendIn ?? 60, sending: resending, round: resends) {
                    Task { await resend() }
                }
            }
            TryAnotherWayList(options: [
                VerificationAlternative(id: "signup-change-phone", icon: "PenLine", title: "Alterar o celular ou os dados") {
                    errors = FieldErrors()
                    step = .details
                },
            ])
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
            resends += 1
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
