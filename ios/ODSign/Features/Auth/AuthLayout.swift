import AuthenticationServices
import ODSignCore
import SwiftUI
import UIKit

// MARK: - Moldura da entrada (o `AuthLayout` do web no celular)

/// O botão do canto das telas de entrada: X fecha, a seta volta à etapa anterior; sem botão nas boas-vindas, no acesso
/// suspenso e no bloqueio.
enum AuthLeading { case close, back, none }

/// Tela de entrada no desenho do `AuthLayout` do web no celular: o cartão de raio 28 no canvas com o logotipo, o ícone
/// num círculo do contêiner do primary, o título 24/32 centrado, o subtítulo (com o e-mail ou o celular em destaque),
/// o conteúdo (campos contornados e as ações no pé) e, abaixo do cartão, os links de navegação.
struct AuthScreen<Content: View, Footer: View>: View {
    let leading: AuthLeading
    let action: () -> Void
    var icon: String?
    let title: String
    var subtitle: String?
    var highlight: String?
    var step: (current: Int, total: Int)?
    @ViewBuilder let content: () -> Content
    @ViewBuilder let footer: () -> Footer

    init(leading: AuthLeading, action: @escaping () -> Void, icon: String? = nil, title: String, subtitle: String? = nil, highlight: String? = nil, step: (current: Int, total: Int)? = nil, @ViewBuilder content: @escaping () -> Content, @ViewBuilder footer: @escaping () -> Footer) {
        self.leading = leading
        self.action = action
        self.icon = icon
        self.title = title
        self.subtitle = subtitle
        self.highlight = highlight
        self.step = step
        self.content = content
        self.footer = footer
    }

    var body: some View {
        ScrollView {
            VStack(spacing: 16) {
                VStack(alignment: .leading, spacing: 24) {
                    head
                    content()
                }
                .padding(.horizontal, 24)
                .padding(.top, 28)
                .padding(.bottom, 24)
                .frame(maxWidth: .infinity, alignment: .leading)
                .background(RoundedRectangle(cornerRadius: Theme.Radius.xl, style: .continuous).fill(Theme.card))
                footer()
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, leading == .none ? 24 : 4)
            .padding(.bottom, 24)
            .frame(maxWidth: 520)
            .frame(maxWidth: .infinity)
        }
        .scrollDismissesKeyboard(.interactively)
        .scrollBounceBehavior(.basedOnSize)
        .background(Theme.canvas.ignoresSafeArea())
        .safeAreaInset(edge: .top, spacing: 0) {
            if leading != .none {
                HStack {
                    IconButton(leading == .close ? "xmark" : "chevron.backward", label: leading == .close ? "Fechar" : "Voltar", identifier: leading == .close ? "auth-close" : "auth-back", action: action)
                    Spacer()
                }
                .padding(.horizontal, 4)
                .frame(height: 56)
                .background(Theme.canvas)
            }
        }
        .toolbar(.hidden, for: .navigationBar)
        .background(PopGestureEnabler())
    }

    private var head: some View {
        VStack(spacing: 12) {
            BrandLogo(height: 28)
                .padding(.bottom, 4)
            if let icon {
                IconCircle(icon, size: 48, background: Theme.primaryContainer, foreground: Theme.onPrimaryContainer)
            }
            if let step {
                HStack(spacing: 12) {
                    Text("Etapa \(step.current) de \(step.total)")
                        .font(.caption.weight(.medium))
                        .foregroundStyle(Theme.onSurfaceVariant)
                    LinearMeter(value: Double(step.current) / Double(max(1, step.total)), label: "Etapa \(step.current) de \(step.total)")
                        .frame(maxWidth: 96)
                }
            }
            Text(title)
                .font(.title2)
                .foregroundStyle(Theme.onSurface)
                .multilineTextAlignment(.center)
                .fixedSize(horizontal: false, vertical: true)
                .accessibilityAddTraits(.isHeader)
            if let subtitle, !subtitle.isEmpty {
                Text(attributed(subtitle))
                    .font(.subheadline)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .multilineTextAlignment(.center)
                    .fixedSize(horizontal: false, vertical: true)
            }
        }
        .frame(maxWidth: .infinity)
    }

    private func attributed(_ text: String) -> AttributedString {
        var result = AttributedString(text)
        if let highlight, !highlight.isEmpty, let range = result.range(of: highlight) {
            result[range].foregroundColor = Theme.onSurface
            result[range].font = Font.subheadline.weight(.semibold)
        }
        return result
    }
}

extension AuthScreen where Footer == EmptyView {
    init(leading: AuthLeading, action: @escaping () -> Void, icon: String? = nil, title: String, subtitle: String? = nil, highlight: String? = nil, step: (current: Int, total: Int)? = nil, @ViewBuilder content: @escaping () -> Content) {
        self.init(leading: leading, action: action, icon: icon, title: title, subtitle: subtitle, highlight: highlight, step: step, content: content, footer: { EmptyView() })
    }
}

/// As ações no pé do cartão, como na entrada do Google: a de apoio em texto à esquerda e a principal preenchida à
/// direita.
struct AuthActions: View {
    let title: String
    var enabled = true
    var loading = false
    var identifier: String?
    let action: () -> Void
    var secondaryTitle: String?
    var secondaryIdentifier: String?
    var secondary: (() -> Void)?

    init(_ title: String, enabled: Bool = true, loading: Bool = false, identifier: String? = nil, action: @escaping () -> Void, secondaryTitle: String? = nil, secondaryIdentifier: String? = nil, secondary: (() -> Void)? = nil) {
        self.title = title
        self.enabled = enabled
        self.loading = loading
        self.identifier = identifier
        self.action = action
        self.secondaryTitle = secondaryTitle
        self.secondaryIdentifier = secondaryIdentifier
        self.secondary = secondary
    }

    var body: some View {
        HStack(spacing: 8) {
            if let secondaryTitle, let secondary {
                Button(secondaryTitle, action: secondary)
                    .pill(.text)
                    .padding(.leading, -12)
                    .accessibilityIdentifier(secondaryIdentifier ?? secondaryTitle)
            }
            Spacer(minLength: 0)
            Button(action: action) {
                ButtonLabel(title, loading: loading)
            }
            .pill(.filled)
            .disabled(!enabled || loading)
            .accessibilityIdentifier(identifier ?? title)
        }
        .padding(.top, 8)
    }
}

/// Abaixo do cartão, o atalho para a outra tela (o slot `below` do `AuthLayout` do web): "Crie uma conta nova",
/// "Entrar em uma conta existente".
struct AuthFooterLink: View {
    let title: String
    var identifier: String?
    let action: () -> Void

    var body: some View {
        Button(title, action: action)
            .pill(.text)
            .frame(maxWidth: .infinity)
            .accessibilityIdentifier(identifier ?? title)
    }
}

/// Botão de texto à esquerda ("Esqueceu a senha?").
struct AuthTextLink: View {
    let title: String
    var identifier: String?
    let action: () -> Void

    var body: some View {
        Button(title, action: action)
            .pill(.text)
            .padding(.leading, -12)
            .frame(maxWidth: .infinity, alignment: .leading)
            .accessibilityIdentifier(identifier ?? title)
    }
}

/// "Ao continuar, você concorda com os Termos de uso e reconhece que leu a Política de privacidade." Os dois nomes
/// abrem a página dentro do app.
struct TermsText: View {
    let options: AuthOptions
    var alignment: TextAlignment = .leading
    let open: (URL) -> Void

    var body: some View {
        if let text {
            Text(text)
                .font(.caption)
                .foregroundStyle(Theme.onSurfaceVariant)
                .tint(Theme.accent)
                .multilineTextAlignment(alignment)
                .fixedSize(horizontal: false, vertical: true)
                .frame(maxWidth: .infinity, alignment: alignment == .center ? .center : .leading)
                .environment(\.openURL, OpenURLAction { url in
                    open(url)
                    return .handled
                })
        }
    }

    private var text: AttributedString? {
        let terms = options.termsUrl.flatMap { URL(string: $0) }
        let privacy = options.privacyUrl.flatMap { URL(string: $0) }
        guard terms != nil || privacy != nil else { return nil }
        var result = AttributedString("Ao continuar, você concorda com ")
        if let terms {
            result += AttributedString("os ") + link("Termos de uso", terms)
        }
        if terms != nil && privacy != nil {
            result += AttributedString(" e reconhece que leu ")
        }
        if let privacy {
            result += AttributedString("a ") + link("Política de privacidade", privacy)
        }
        result += AttributedString(".")
        return result
    }

    private func link(_ name: String, _ url: URL) -> AttributedString {
        var part = AttributedString(name)
        part.link = url
        part.underlineStyle = Text.LineStyle.single
        part.foregroundColor = Theme.accent
        return part
    }
}

// MARK: - Telas de código (as contas do Google)

/// Uma forma alternativa de receber ou digitar o código ("Tentar de outra forma").
struct VerificationAlternative: Identifiable {
    let id: String
    let symbol: String
    let title: String
    var detail: String?
    var enabled = true
    let action: () -> Void
}

/// "Tentar de outra forma" nas linhas da entrada (`.ods-auth-options`): o ícone, o nome, a linha de apoio e a seta, entre
/// linhas em outline-variant.
struct TryAnotherWayList: View {
    let options: [VerificationAlternative]
    var title = "Tentar de outra forma"

    var body: some View {
        if !options.isEmpty {
            VStack(alignment: .leading, spacing: 8) {
                Text(title)
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.onSurface)
                    .accessibilityAddTraits(.isHeader)
                VStack(spacing: 0) {
                    RowDivider(leading: 0)
                    ForEach(options) { option in
                        AuthOptionRow(title: option.title, detail: option.detail, identifier: option.id, action: option.action) {
                            Image(systemName: option.symbol)
                                .font(.system(size: 20))
                                .foregroundStyle(Theme.onSurfaceVariant)
                        }
                        .disabled(!option.enabled)
                        RowDivider(leading: 0)
                    }
                }
                .padding(.horizontal, -24)
            }
        }
    }
}

/// Linha de opção da entrada: a marca ou o ícone, o nome 16 500, o apoio e a seta.
struct AuthOptionRow<Mark: View>: View {
    let title: String
    var detail: String?
    var loading = false
    var identifier: String?
    let action: () -> Void
    @ViewBuilder let mark: () -> Mark

    init(title: String, detail: String? = nil, loading: Bool = false, identifier: String? = nil, action: @escaping () -> Void, @ViewBuilder mark: @escaping () -> Mark) {
        self.title = title
        self.detail = detail
        self.loading = loading
        self.identifier = identifier
        self.action = action
        self.mark = mark
    }

    var body: some View {
        Button(action: action) {
            HStack(spacing: 16) {
                mark()
                    .frame(width: 24, height: 24)
                    .accessibilityHidden(true)
                VStack(alignment: .leading, spacing: 2) {
                    Text(title)
                        .font(.body.weight(.medium))
                        .foregroundStyle(Theme.onSurface)
                    if let detail {
                        Text(detail)
                            .font(.subheadline)
                            .foregroundStyle(Theme.onSurfaceVariant)
                    }
                }
                .multilineTextAlignment(.leading)
                .frame(maxWidth: .infinity, alignment: .leading)
                if loading {
                    ProgressView()
                        .tint(Theme.accent)
                } else {
                    Image(systemName: "chevron.forward")
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .accessibilityHidden(true)
                }
            }
            .padding(.horizontal, 24)
            .padding(.vertical, 12)
            .frame(minHeight: 60)
            .contentShape(Rectangle())
        }
        .buttonStyle(RowButtonStyle())
        .disabled(loading)
        .accessibilityIdentifier(identifier ?? title)
    }
}

/// "Reenviar código" como botão de texto, com a contagem regressiva do servidor (`resend_in`). A contagem recomeça quando
/// `seconds` muda ou a cada envio novo (`round`, que a tela soma a cada código enviado).
struct ResendCodeButton: View {
    let seconds: Int
    let sending: Bool
    var round = 0
    let action: () -> Void
    @State private var left = 0
    @State private var timer: Timer?

    init(seconds: Int, sending: Bool, round: Int = 0, action: @escaping () -> Void) {
        self.seconds = seconds
        self.sending = sending
        self.round = round
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            ButtonLabel(left > 0 ? "Reenviar código em \(left) s" : "Reenviar código", loading: sending)
                .monospacedDigit()
        }
        .pill(.text)
        .padding(.leading, -12)
        .disabled(left > 0 || sending)
        .frame(maxWidth: .infinity, alignment: .leading)
        .accessibilityIdentifier("resend-code")
        .onAppear { restart(seconds) }
        .onChange(of: seconds) { _, value in restart(value) }
        .onChange(of: round) { _, _ in restart(seconds) }
        .onDisappear { timer?.invalidate() }
    }

    private func restart(_ value: Int) {
        timer?.invalidate()
        left = value
        guard value > 0 else { return }
        timer = Timer.scheduledTimer(withTimeInterval: 1, repeats: true) { timer in
            Task { @MainActor in
                left = max(0, left - 1)
                if left == 0 { timer.invalidate() }
            }
        }
    }
}

// MARK: - Iniciar sessão com a Apple

/// Iniciar sessão com a Apple pela linha desenhada aqui (a mesma das outras opções), com o pedido do
/// AuthenticationServices.
@MainActor
final class AppleAuthorization: NSObject, ASAuthorizationControllerDelegate, ASAuthorizationControllerPresentationContextProviding {
    private var continuation: CheckedContinuation<ASAuthorization, Error>?
    private var controller: ASAuthorizationController?
    private var anchor: ASPresentationAnchor?

    func request() async throws -> ASAuthorization {
        let request = ASAuthorizationAppleIDProvider().createRequest()
        request.requestedScopes = [.fullName, .email]
        let controller = ASAuthorizationController(authorizationRequests: [request])
        controller.delegate = self
        controller.presentationContextProvider = self
        self.controller = controller
        anchor = UIApplication.shared.connectedScenes
            .compactMap { $0 as? UIWindowScene }
            .flatMap(\.windows)
            .first { $0.isKeyWindow }
        return try await withCheckedThrowingContinuation { continuation in
            self.continuation = continuation
            controller.performRequests()
        }
    }

    func authorizationController(controller: ASAuthorizationController, didCompleteWithAuthorization authorization: ASAuthorization) {
        continuation?.resume(returning: authorization)
        continuation = nil
        self.controller = nil
    }

    func authorizationController(controller: ASAuthorizationController, didCompleteWithError error: Error) {
        continuation?.resume(throwing: error)
        continuation = nil
        self.controller = nil
    }

    func presentationAnchor(for controller: ASAuthorizationController) -> ASPresentationAnchor {
        anchor ?? ASPresentationAnchor()
    }
}

// MARK: - Erros

/// Erros de campo de uma resposta 422 (o primeiro texto de cada campo).
struct FieldErrors: Equatable {
    var values: [String: String] = [:]
    var general: String?

    subscript(_ field: String) -> String? { values[field] }

    init() {}

    init(_ error: Error) {
        if let error = error as? APIError, case .validation(let message, let errors) = error {
            for (key, list) in errors where key != APIError.codeKey {
                if let first = list.first { values[key] = first }
            }
            general = values.isEmpty ? message : nil
        } else if let error = error as? APIError {
            general = error.message
        } else {
            general = "Algo deu errado. Tente de novo."
        }
    }
}
