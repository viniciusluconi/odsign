import ODSignCore
import SwiftUI

/// Esqueci minha senha nas telas do app: o código de 6 dígitos chega no e-mail e, com ele, a pessoa cria a nova senha e
/// já entra (POST /api/app/auth/password/code e /reset).
struct ForgotPasswordView: View {
    @Environment(AppModel.self) private var app
    @State private var email: String
    @State private var code = ""
    @State private var password = ""
    @State private var sent: CodeSent?
    @State private var errors = FieldErrors()
    @State private var loading = false
    @State private var resending = false

    init(initialEmail: String) {
        _email = State(initialValue: initialEmail.trimmingCharacters(in: .whitespaces))
    }

    var body: some View {
        ScrollView {
            VStack(spacing: 16) {
                AuthLogo()
                if let sent {
                    AuthHeading(title: "Digite o código", subtitle: "\(sent.message) Ele vale por \(sent.ttl) minutos. Confira também a caixa de spam.")
                    if let message = errors.general {
                        NoticeBanner(message: message)
                    }
                    AuthField(label: "Código", text: Binding(get: { code }, set: { code = String($0.filter(\.isNumber).prefix(6)) }), placeholder: "000000", error: errors["code"], keyboard: .numberPad, content: .oneTimeCode, identifier: "reset-code")
                    AuthField(label: "Nova senha", text: $password, placeholder: "Pelo menos \(app.authOptions.passwordMin) caracteres", secure: true, error: errors["password"], content: .newPassword, identifier: "reset-password")
                    AuthPrimaryButton(title: "Criar senha e entrar", loading: loading, identifier: "reset-button") {
                        Task { await reset() }
                    }
                    ResendCodeButton(seconds: sent.resendIn, sending: resending) {
                        Task { await requestCode(resend: true) }
                    }
                    Button("Usar outro e-mail") {
                        self.sent = nil
                        code = ""
                        errors = FieldErrors()
                    }
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.accent)
                } else {
                    AuthHeading(title: "Esqueceu a senha?", subtitle: "Digite o e-mail da sua conta. Enviamos um código para você criar uma nova senha.")
                    if let message = errors.general {
                        NoticeBanner(message: message)
                    }
                    AuthField(label: "E-mail", text: $email, placeholder: "voce@empresa.com.br", error: errors["email"], keyboard: .emailAddress, content: .username, capitalization: .never, identifier: "forgot-email")
                    AuthPrimaryButton(title: "Enviar código", loading: loading, identifier: "forgot-button") {
                        Task { await requestCode(resend: false) }
                    }
                }
            }
            .padding(24)
            .frame(maxWidth: 520)
            .frame(maxWidth: .infinity)
        }
        .scrollDismissesKeyboard(.interactively)
        .background(Color.white.ignoresSafeArea())
        .navigationTitle("Nova senha")
        .navigationBarTitleDisplayMode(.inline)
    }

    private func requestCode(resend: Bool) async {
        errors = FieldErrors()
        guard !email.trimmingCharacters(in: .whitespaces).isEmpty else {
            errors.values["email"] = "Informe o e-mail da sua conta."
            return
        }
        if resend { resending = true } else { loading = true }
        defer { loading = false; resending = false }
        do {
            sent = try await app.api.requestPasswordCode(email: email.trimmingCharacters(in: .whitespaces))
        } catch {
            errors = FieldErrors(error)
        }
    }

    private func reset() async {
        errors = FieldErrors()
        guard code.count == 6 else {
            errors.values["code"] = "Digite os 6 números do código."
            return
        }
        loading = true
        defer { loading = false }
        do {
            let result = try await app.api.resetPassword(email: email.trimmingCharacters(in: .whitespaces), code: code, password: password, device: AppConfig.deviceUpdate)
            if let session = result.session {
                await app.finishSignIn(session)
            }
        } catch {
            errors = FieldErrors(error)
        }
    }
}
