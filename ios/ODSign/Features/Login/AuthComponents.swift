import AuthenticationServices
import ODSignCore
import SwiftUI
import UIKit

// MARK: - Moldura das telas de e-mail, login, cadastro, nova senha e códigos (como a entrada das contas do Google)

/// O botão do canto das telas de e-mail: X fecha, a seta volta à etapa anterior.
enum AuthLeading { case close, back }

/// Tela branca das entradas por e-mail no desenho das contas do Google em M3: botão de ícone no canto (X para fechar
/// ou seta para voltar), símbolo do ODSign, título 24/32 à esquerda, os campos contornados e, no pé, o atalho para a
/// outra tela ("Entrar em uma conta existente").
struct AuthScreen<Content: View, Footer: View>: View {
    let leading: AuthLeading
    let action: () -> Void
    @ViewBuilder let content: () -> Content
    @ViewBuilder let footer: () -> Footer

    init(leading: AuthLeading, action: @escaping () -> Void, @ViewBuilder content: @escaping () -> Content, @ViewBuilder footer: @escaping () -> Footer) {
        self.leading = leading
        self.action = action
        self.content = content
        self.footer = footer
    }

    var body: some View {
        VStack(spacing: 0) {
            HStack {
                IconButton(leading == .close ? "X" : "ArrowLeft", label: leading == .close ? "Fechar" : "Voltar", action: action)
                Spacer()
            }
            .padding(.horizontal, 4)
            .frame(height: 64)
            ScrollView {
                VStack(alignment: .leading, spacing: 24) {
                    Image("Symbol")
                        .resizable()
                        .scaledToFit()
                        .frame(width: 40, height: 40)
                        .accessibilityLabel("ODSign")
                    content()
                }
                .padding(.horizontal, 24)
                .padding(.top, 8)
                .padding(.bottom, 24)
                .frame(maxWidth: 520, alignment: .leading)
                .frame(maxWidth: .infinity)
            }
            .scrollDismissesKeyboard(.interactively)
            footer()
        }
        .background(Theme.surfaceContainerLowest.ignoresSafeArea())
        .environment(\.fieldContainer, Theme.surfaceContainerLowest)
        .toolbar(.hidden, for: .navigationBar)
        .navigationBarBackButtonHidden(true)
    }
}

extension AuthScreen where Footer == EmptyView {
    init(leading: AuthLeading, action: @escaping () -> Void, @ViewBuilder content: @escaping () -> Content) {
        self.init(leading: leading, action: action, content: content, footer: { EmptyView() })
    }
}

/// Pé das telas de e-mail: o atalho para a outra tela como botão de texto.
struct AuthFooterLink: View {
    let title: String
    var identifier: String?
    let action: () -> Void

    var body: some View {
        Button(title, action: action)
            .buttonStyle(.m3(.text))
            .accessibilityIdentifier(identifier ?? title)
            .frame(maxWidth: .infinity)
            .padding(.bottom, 8)
            .background(Theme.surfaceContainerLowest)
    }
}

/// Título (headline-small 24/32) e o texto de apoio de cada tela, à esquerda.
struct AuthHeading: View {
    let title: String
    var subtitle: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            Text(title)
                .textStyle(.headlineSmall)
                .foregroundStyle(Theme.onSurface)
                .accessibilityAddTraits(.isHeader)
            if let subtitle {
                Text(subtitle)
                    .textStyle(.bodyLarge)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
        }
        .multilineTextAlignment(.leading)
        .fixedSize(horizontal: false, vertical: true)
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

/// Campo das telas de entrada: o campo contornado do M3 com rótulo flutuante e o erro do servidor embaixo.
struct AuthField: View {
    let label: String
    @Binding var text: String
    var secure = false
    var error: String?
    var supporting: String?
    var keyboard: UIKeyboardType = .default
    var content: UITextContentType?
    var capitalization: TextInputAutocapitalization = .sentences
    var identifier: String?

    init(label: String, text: Binding<String>, secure: Bool = false, error: String? = nil, supporting: String? = nil, keyboard: UIKeyboardType = .default, content: UITextContentType? = nil, capitalization: TextInputAutocapitalization = .sentences, identifier: String? = nil) {
        self.label = label
        _text = text
        self.secure = secure
        self.error = error
        self.supporting = supporting
        self.keyboard = keyboard
        self.content = content
        self.capitalization = capitalization
        self.identifier = identifier
    }

    var body: some View {
        OutlinedTextField(label, text: $text, supporting: supporting, error: error, secure: secure, keyboard: keyboard, content: content, capitalization: capitalization, identifier: identifier)
    }
}

/// Botão principal preenchido, na largura toda: desativado até a tela estar pronta, com o indicador ao enviar.
struct AuthPrimaryButton: View {
    let title: String
    var enabled = true
    var loading = false
    var identifier: String?
    let action: () -> Void

    init(title: String, enabled: Bool = true, loading: Bool = false, identifier: String? = nil, action: @escaping () -> Void) {
        self.title = title
        self.enabled = enabled
        self.loading = loading
        self.identifier = identifier
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            ButtonLabel(title, loading: loading)
        }
        .buttonStyle(.m3(.filled, fullWidth: true))
        .disabled(!enabled || loading)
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
            .buttonStyle(.m3(.text))
            .padding(.leading, -12)
            .frame(maxWidth: .infinity, alignment: .leading)
            .accessibilityIdentifier(identifier ?? title)
    }
}

/// A caixa das novidades nas telas de começo, com o texto que o servidor guarda como prova do consentimento
/// (`MarketingConsent::emailText`, o mesmo do cadastro do site e do Android).
struct MarketingCheckbox: View {
    @Binding var isOn: Bool

    var body: some View {
        Button {
            isOn.toggle()
        } label: {
            HStack(alignment: .center, spacing: 4) {
                CheckboxMark(isOn: isOn)
                Text("Quero receber dicas, novidades e ofertas do ODSign por e-mail. Posso cancelar quando quiser.")
                    .textStyle(.bodyMedium)
                    .foregroundStyle(Theme.onSurface)
                    .multilineTextAlignment(.leading)
                    .fixedSize(horizontal: false, vertical: true)
                Spacer(minLength: 0)
            }
            .padding(.leading, -11)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(isOn ? .isSelected : [])
        .accessibilityIdentifier("marketing")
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
                .textStyle(.bodySmall)
                .foregroundStyle(Theme.onSurfaceVariant)
                .tint(Theme.onSurface)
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
        part.font = Font.m3(.bodySmall).weight(.medium)
        part.underlineStyle = Text.LineStyle.single
        part.foregroundColor = Theme.onSurface
        return part
    }
}

// MARK: - Telas de verificação (código por SMS, código por e-mail e, quando o app tiver, as duas etapas)

/// Topo das telas de código, como as de verificação do Google: o ícone (Material Symbol), o título 24/32 e a frase com
/// o número ou o e-mail mascarado em destaque.
struct VerificationHeader: View {
    let icon: String
    let title: String
    var message: String?
    /// Parte da frase em destaque (o celular mascarado ou o e-mail).
    var highlight: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 16) {
            Icon(icon, size: 48)
                .foregroundStyle(Theme.primary)
            VStack(alignment: .leading, spacing: 8) {
                Text(title)
                    .textStyle(.headlineSmall)
                    .foregroundStyle(Theme.onSurface)
                    .accessibilityAddTraits(.isHeader)
                if let message {
                    Text(attributed(message))
                        .textStyle(.bodyLarge)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
            }
        }
        .multilineTextAlignment(.leading)
        .fixedSize(horizontal: false, vertical: true)
        .frame(maxWidth: .infinity, alignment: .leading)
    }

    private func attributed(_ message: String) -> AttributedString {
        var text = AttributedString(message)
        if let highlight, !highlight.isEmpty, let range = text.range(of: highlight) {
            text[range].foregroundColor = Theme.onSurface
            text[range].font = Font.m3(.bodyLarge).weight(.medium)
        }
        return text
    }
}

/// Uma forma alternativa de receber ou digitar o código ("Tentar de outra forma").
struct VerificationAlternative: Identifiable {
    let id: String
    let icon: String
    let title: String
    var detail: String?
    let action: () -> Void
}

/// "Tentar de outra forma" como lista do M3: ícone, título, a linha de apoio e a seta. Só as formas que o fluxo da tela
/// aceita.
struct TryAnotherWayList: View {
    let options: [VerificationAlternative]
    var title = "Tentar de outra forma"

    var body: some View {
        if !options.isEmpty {
            VStack(alignment: .leading, spacing: 4) {
                Text(title)
                    .textStyle(.titleSmall)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .accessibilityAddTraits(.isHeader)
                VStack(spacing: 0) {
                    ForEach(options) { option in
                        Button(action: option.action) {
                            ListItem(option.title, supporting: option.detail, icon: option.icon) {
                                ListChevron()
                            }
                        }
                        .buttonStyle(.listRow)
                        .accessibilityIdentifier(option.id)
                        if option.id != options.last?.id {
                            ListDivider(inset: 56)
                        }
                    }
                }
                .padding(.horizontal, -16)
            }
        }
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
        }
        .buttonStyle(.m3(.text))
        .disabled(left > 0 || sending)
        .padding(.leading, -12)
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

// MARK: - Boas-vindas e opções de entrada

/// O fundo do topo do site (`.s-hero-dark`): o escuro da marca com o brilho ultramar no canto de cima e o azul claro
/// embaixo.
struct WelcomeBackground: View {
    var body: some View {
        GeometryReader { proxy in
            let size = proxy.size
            ZStack {
                Theme.ink
                RadialGradient(colors: [Theme.primary.opacity(0.7), Theme.primary.opacity(0)], center: UnitPoint(x: 1, y: -0.04), startRadius: 0, endRadius: max(size.width, 360) * 0.95)
                RadialGradient(colors: [Theme.light.opacity(0.35), Theme.light.opacity(0)], center: UnitPoint(x: -0.12, y: 1.04), startRadius: 0, endRadius: max(size.width, 360) * 0.8)
            }
        }
        .ignoresSafeArea()
    }
}

/// Opção de entrada: botão contornado do M3 na largura toda, com a marca à esquerda e o texto no meio.
struct AuthProviderButton<Mark: View>: View {
    let title: String
    var loading = false
    var identifier: String?
    @ViewBuilder let mark: () -> Mark
    let action: () -> Void

    init(title: String, loading: Bool = false, identifier: String? = nil, @ViewBuilder mark: @escaping () -> Mark, action: @escaping () -> Void) {
        self.title = title
        self.loading = loading
        self.identifier = identifier
        self.mark = mark
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            ZStack {
                HStack {
                    mark()
                        .frame(width: 20, height: 20)
                        .accessibilityHidden(true)
                    Spacer()
                }
                ButtonLabel(title, loading: loading)
                    .foregroundStyle(Theme.onSurface)
                    .lineLimit(1)
                    .minimumScaleFactor(0.8)
                    .padding(.horizontal, 28)
            }
        }
        .buttonStyle(.m3(.outlined, fullWidth: true))
        .disabled(loading)
        .accessibilityIdentifier(identifier ?? title)
    }
}

/// Iniciar sessão com a Apple pelo botão desenhado aqui (o mesmo das outras opções), com o pedido do AuthenticationServices.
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
