import ODSignCore
import SwiftUI

/// O código para entrar com o número de telefone (POST /api/app/auth/phone/code e /verify), pelo WhatsApp ou por SMS, sem
/// senha. A tela é a mesma com e sem conta, então nunca diz se o código saiu (docs/modulos/login-telefone.md).
struct PhoneCodeView: View {
    @Environment(AppModel.self) private var app
    /// O número com o "+" e o código do país.
    let phone: String
    let back: () -> Void
    let twoFactor: (TwoFactorChallenge) -> Void

    @State private var sent: PhoneCodeSent
    @State private var code = ""
    @State private var errors = FieldErrors()
    @State private var loading = false
    @State private var sending: PhoneChannel?
    @State private var rounds = 0
    /// O intervalo é de cada canal: ao trocar, o do canal anterior continua contando.
    @State private var ready: [PhoneChannel: Date]

    init(phone: String, sent: PhoneCodeSent, back: @escaping () -> Void, twoFactor: @escaping (TwoFactorChallenge) -> Void) {
        self.phone = phone
        self.back = back
        self.twoFactor = twoFactor
        _sent = State(initialValue: sent)
        _ready = State(initialValue: [sent.channel: Date().addingTimeInterval(TimeInterval(sent.resendIn))])
    }

    var body: some View {
        AuthScreen(leading: .back, action: back, icon: symbol(sent.channel), title: "Digite o código", subtitle: sent.message, highlight: sent.phone) {
            if let message = errors.general {
                Callout(message)
            }
            VerificationCodeField(code: $code, error: errors["code"] ?? errors["phone"], identifier: "phone-code")
            VStack(spacing: 4) {
                ResendCodeButton(seconds: sent.resendIn, sending: sending == sent.channel, round: rounds) {
                    Task { await request(sent.channel) }
                }
                AuthActions("Entrar", enabled: code.count == 6 && sending == nil, loading: loading, identifier: "phone-code-button") {
                    Task { await verify() }
                }
            }
            TimelineView(.periodic(from: .now, by: 1)) { context in
                TryAnotherWayList(options: alternatives(at: context.date))
            }
            Text("Não chegou? Entre com o e-mail e confirme o celular em Meu perfil.")
                .font(.caption)
                .foregroundStyle(Theme.onSurfaceVariant)
                .fixedSize(horizontal: false, vertical: true)
        }
    }

    private func symbol(_ channel: PhoneChannel) -> String {
        channel == .sms ? "text.bubble" : "message"
    }

    private func alternatives(at now: Date) -> [VerificationAlternative] {
        var options: [VerificationAlternative] = []
        if let other = sent.other {
            let wait = max(0, Int((ready[other] ?? now).timeIntervalSince(now).rounded(.up)))
            options.append(VerificationAlternative(id: "phone-code-other", symbol: symbol(other), title: other == .sms ? "Receber por SMS" : "Receber pelo WhatsApp", detail: wait > 0 ? "Disponível em \(wait) s" : nil, enabled: wait == 0 && sending == nil) {
                Task { await request(other) }
            })
        }
        options.append(VerificationAlternative(id: "phone-code-email", symbol: "envelope", title: "Entrar com o e-mail") {
            back()
        })
        return options
    }

    /// Outro código, pelo mesmo canal ou pelo outro (só o último vale).
    private func request(_ channel: PhoneChannel) async {
        guard sending == nil else { return }
        errors = FieldErrors()
        sending = channel
        defer { sending = nil }
        do {
            let next = try await app.api.requestPhoneCode(phone: phone, channel: channel)
            if next.channel != sent.channel { code = "" }
            sent = next
            ready[next.channel] = Date().addingTimeInterval(TimeInterval(next.resendIn))
            rounds += 1
        } catch {
            errors = FieldErrors(error)
        }
    }

    private func verify() async {
        errors = FieldErrors()
        loading = true
        defer { loading = false }
        do {
            switch try await app.api.verifyPhoneCode(phone: phone, code: code, device: AppConfig.deviceUpdate) {
            case .signedIn(let session):
                await app.finishSignIn(session)
            case .twoFactor(let challenge):
                code = ""
                twoFactor(challenge)
            case .confirm, .signup:
                break
            }
        } catch {
            errors = FieldErrors(error)
        }
    }
}
