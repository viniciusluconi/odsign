import ODSignCore
import SwiftUI

/// Verificação em duas etapas depois da senha, do Google, da Apple ou da nova senha (o `403` com `code: two_factor`;
/// docs/modulos/app-login.md › Verificação em duas etapas), no desenho das telas de código: o código de 6 dígitos do
/// app autenticador ou um código de recuperação em texto livre. "Tentar de outra forma" leva à outra forma.
struct TwoFactorView: View {
    enum Mode: Hashable {
        case authenticator, recovery
    }

    @Environment(AppModel.self) private var app
    let challenge: TwoFactorChallenge
    let leading: AuthLeading
    /// Volta ao login: sem texto pela seta ou o X; com o texto do servidor quando o desafio venceu ou já foi usado.
    let restart: (String?) -> Void

    @State private var mode: Mode = .authenticator
    @State private var code = ""
    @State private var recovery = ""
    @State private var errors = FieldErrors()
    @State private var loading = false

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
            AuthPrimaryButton(title: "Verificar", enabled: ready, loading: loading, identifier: "two-factor-button") {
                Task { await verify() }
            }
            TryAnotherWayList(options: alternatives)
        }
    }

    @ViewBuilder
    private var header: some View {
        switch mode {
        case .authenticator:
            VerificationHeader(symbol: "lock.shield.fill", title: "Verificação em duas etapas", message: "Abra o app autenticador no seu celular e digite o código de 6 dígitos do ODSign.")
        case .recovery:
            VerificationHeader(symbol: "key.fill", title: "Use um código de recuperação", message: "Digite um dos códigos de recuperação que você guardou ao ativar a verificação em duas etapas. Cada código vale uma vez só.")
        }
    }

    /// A outra forma: o app autenticador ou um código de recuperação.
    private var alternatives: [VerificationAlternative] {
        switch mode {
        case .authenticator:
            return [VerificationAlternative(id: "two-factor-recovery-option", symbol: "key", title: "Usar um código de recuperação", detail: "Um dos códigos que você guardou") {
                switchTo(.recovery)
            }]
        case .recovery:
            return [VerificationAlternative(id: "two-factor-authenticator", symbol: "lock.shield", title: "Usar o app autenticador", detail: "O código de 6 dígitos do app") {
                switchTo(.authenticator)
            }]
        }
    }

    private func switchTo(_ next: Mode) {
        mode = next
        code = ""
        recovery = ""
        errors = FieldErrors()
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
    /// código errado embaixo das caixas).
    private func handle(_ error: Error) {
        if case .forbidden(let message) = error as? APIError {
            restart(message)
            return
        }
        errors = FieldErrors(error)
    }
}
