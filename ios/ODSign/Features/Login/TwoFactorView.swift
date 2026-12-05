import ODSignCore
import SwiftUI

/// Verificação em duas etapas depois da senha, do Google, da Apple ou da nova senha (o `403` com `code: two_factor`;
/// docs/modulos/app-login.md › Verificação em duas etapas), no desenho das telas de código: o código de 6 dígitos do
/// app autenticador, o código por SMS (pedido ao abrir esse modo, com o Reenviar no `resend_in`) ou um código de
/// recuperação em texto livre. "Tentar de outra forma" lista só as outras formas que o desafio permite.
struct TwoFactorView: View {
    enum Mode: Hashable {
        case authenticator, sms, recovery
    }

    @Environment(AppModel.self) private var app
    let challenge: TwoFactorChallenge
    let leading: AuthLeading
    /// Volta ao login: sem texto pela seta ou o X; com o texto do servidor quando o desafio venceu ou já foi usado.
    let restart: (String?) -> Void

    @State private var mode: Mode
    @State private var code = ""
    @State private var recovery = ""
    @State private var errors = FieldErrors()
    @State private var loading = false
    @State private var sending = false
    @State private var smsSent: TwoFactorSMSSent?
    @State private var smsRounds = 0

    init(challenge: TwoFactorChallenge, leading: AuthLeading, restart: @escaping (String?) -> Void) {
        self.challenge = challenge
        self.leading = leading
        self.restart = restart
        _mode = State(initialValue: challenge.method == .sms ? .sms : .authenticator)
    }

    /// O celular mascarado: o da última resposta do envio ou o do desafio.
    private var phone: String {
        smsSent?.phone ?? challenge.smsPhone ?? ""
    }

    private var ready: Bool {
        mode == .recovery ? !recovery.trimmingCharacters(in: .whitespaces).isEmpty : code.count == 6
    }

    var body: some View {
        AuthScreen(leading: leading, action: { restart(nil) }) {
            header
            if let message = errors.general {
                NoticeBanner(message: message)
            }
            if mode == .recovery {
                AuthField(label: "Código de recuperação", text: $recovery, error: errors["code"], content: .oneTimeCode, capitalization: .never, identifier: "two-factor-recovery")
            } else {
                VerificationCodeField(code: $code, error: errors["code"], identifier: "two-factor-code")
            }
            VStack(alignment: .leading, spacing: 0) {
                AuthPrimaryButton(title: "Verificar", enabled: ready && !sending, loading: loading, identifier: "two-factor-button") {
                    Task { await verify() }
                }
                if mode == .sms {
                    ResendCodeButton(seconds: smsSent?.resendIn ?? 0, sending: sending, round: smsRounds) {
                        Task { await sendSMS() }
                    }
                }
            }
            TryAnotherWayList(options: alternatives)
        }
        .task {
            // No método `sms`, o código só sai quando a tela pede (o login sozinho não gasta SMS).
            if mode == .sms && smsSent == nil {
                await sendSMS()
            }
        }
    }

    @ViewBuilder
    private var header: some View {
        switch mode {
        case .authenticator:
            VerificationHeader(symbol: "lock.shield.fill", title: "Verificação em duas etapas", message: "Abra o app autenticador no seu celular e digite o código de 6 dígitos do ODSign.")
        case .sms:
            VerificationHeader(
                symbol: "message.fill",
                title: "Digite o código",
                message: smsSent == nil
                    ? (phone.isEmpty ? "Enviando um código por SMS para o seu celular." : "Enviando um código por SMS para \(phone).")
                    : (phone.isEmpty ? "Enviamos um código de 6 dígitos por SMS para o seu celular." : "Enviamos um código de 6 dígitos por SMS para \(phone)."),
                highlight: phone
            )
        case .recovery:
            VerificationHeader(symbol: "key.fill", title: "Use um código de recuperação", message: "Digite um dos códigos de recuperação que você guardou ao ativar a verificação em duas etapas. Cada código vale uma vez só.")
        }
    }

    /// As outras formas: o app autenticador só no método `totp`, o SMS no método `sms` ou com a alternativa
    /// (`sms_fallback`) e o código de recuperação sempre.
    private var alternatives: [VerificationAlternative] {
        var options: [VerificationAlternative] = []
        if mode != .authenticator && challenge.method == .totp {
            options.append(VerificationAlternative(id: "two-factor-authenticator", symbol: "lock.shield", title: "Usar o app autenticador", detail: "O código de 6 dígitos do app") {
                switchTo(.authenticator)
            })
        }
        if mode != .sms && challenge.offersSMS {
            options.append(VerificationAlternative(id: "two-factor-sms", symbol: "message", title: "Receber código por SMS", detail: phone.isEmpty ? nil : phone) {
                switchTo(.sms)
                if smsSent == nil {
                    Task { await sendSMS() }
                }
            })
        }
        if mode != .recovery {
            options.append(VerificationAlternative(id: "two-factor-recovery-option", symbol: "key", title: "Usar um código de recuperação", detail: "Um dos códigos que você guardou") {
                switchTo(.recovery)
            })
        }
        return options
    }

    private func switchTo(_ next: Mode) {
        mode = next
        code = ""
        recovery = ""
        errors = FieldErrors()
    }

    private func sendSMS() async {
        guard !sending else { return }
        errors = FieldErrors()
        sending = true
        defer { sending = false }
        do {
            smsSent = try await app.api.sendTwoFactorSMS(challenge: challenge.challenge)
            smsRounds += 1
        } catch {
            handle(error)
        }
    }

    private func verify() async {
        errors = FieldErrors()
        let value = mode == .recovery ? recovery.trimmingCharacters(in: .whitespaces) : code
        guard !value.isEmpty else { return }
        loading = true
        defer { loading = false }
        do {
            if let session = try await app.api.verifyTwoFactor(challenge: challenge.challenge, code: value, device: AppConfig.deviceUpdate).session {
                await app.finishSignIn(session)
            }
        } catch {
            handle(error)
        }
    }

    /// Desafio vencido ou já usado (`403`): volta ao login com o texto do servidor. Os demais erros ficam na tela (o
    /// código errado embaixo das caixas; o envio recusado do SMS no aviso, com as outras formas logo abaixo).
    private func handle(_ error: Error) {
        if case .forbidden(let message) = error as? APIError {
            restart(message)
            return
        }
        errors = FieldErrors(error)
    }
}
