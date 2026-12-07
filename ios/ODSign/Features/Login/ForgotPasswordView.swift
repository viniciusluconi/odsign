import ODSignCore
import SwiftUI

/// Esqueci minha senha nas telas do app: o código de 6 dígitos chega no e-mail e, com ele, a pessoa cria a nova senha e
/// já entra (POST /api/app/auth/password/code e /reset).
struct ForgotPasswordView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.dismiss) private var dismiss
    @State private var email: String
    @State private var code = ""
    @State private var password = ""
    @State private var sent: CodeSent?
    @State private var errors = FieldErrors()
    @State private var loading = false
    @State private var resending = false
    @State private var resends = 0
    /// A conta usa a verificação em duas etapas: a senha nova já valeu e o login termina na tela do código.
    let twoFactor: (TwoFactorChallenge) -> Void

    init(initialEmail: String, twoFactor: @escaping (TwoFactorChallenge) -> Void) {
        _email = State(initialValue: initialEmail.trimmingCharacters(in: .whitespaces))
        self.twoFactor = twoFactor
    }

    var body: some View {
        AuthScreen(leading: .back, action: back) {
            if let sent {
                // Código por e-mail no desenho das telas de verificação do Google.
                VerificationHeader(symbol: "envelope.open.fill", title: "Digite o código", message: "\(sent.message) Ele vale por \(sent.ttl) minutos. Confira também a caixa de spam.", highlight: sent.masked ?? email)
                if let message = errors.general {
                    NoticeBanner(message: message)
                }
                VerificationCodeField(code: $code, error: errors["code"], identifier: "reset-code")
                AuthField(label: "Nova senha (pelo menos \(app.authOptions.passwordMin) caracteres)", text: $password, secure: true, error: errors["password"], content: .newPassword, identifier: "reset-password")
                VStack(alignment: .leading, spacing: 0) {
                    AuthPrimaryButton(title: "Criar senha e entrar", enabled: code.count == 6 && !password.isEmpty, loading: loading, identifier: "reset-button") {
                        Task { await reset() }
                    }
                    ResendCodeButton(seconds: sent.resendIn, sending: resending, round: resends) {
                        Task { await requestCode(resend: true) }
                    }
                }
                TryAnotherWayList(options: [
                    VerificationAlternative(id: "reset-change-email", symbol: "envelope", title: "Usar outro e-mail") {
                        back()
                    },
                ])
            } else {
                AuthHeading(title: "Esqueceu a senha?", subtitle: "Digite o e-mail da sua conta. Enviamos um código para você criar uma nova senha.")
                if let message = errors.general {
                    NoticeBanner(message: message)
                }
                AuthField(label: "E-mail", text: $email, error: errors["email"], keyboard: .emailAddress, content: .username, capitalization: .never, identifier: "forgot-email")
                AuthPrimaryButton(title: "Enviar código", enabled: !email.trimmingCharacters(in: .whitespaces).isEmpty, loading: loading, identifier: "forgot-button") {
                    Task { await requestCode(resend: false) }
                }
                .padding(.top, 8)
            }
        }
    }

    /// Com o código pedido, a seta volta ao e-mail; antes, ao login.
    private func back() {
        if sent != nil {
            sent = nil
            code = ""
            errors = FieldErrors()
        } else {
            dismiss()
        }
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
            if resend { resends += 1 }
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
            switch result {
            case .signedIn(let session):
                await app.finishSignIn(session)
            case .twoFactor(let challenge):
                twoFactor(challenge)
            case .confirm, .signup:
                break
            }
        } catch {
            errors = FieldErrors(error)
        }
    }
}
