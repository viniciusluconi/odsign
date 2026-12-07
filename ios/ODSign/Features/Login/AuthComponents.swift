import AuthenticationServices
import ODSignCore
import SwiftUI
import UIKit

// MARK: - Moldura das telas de e-mail, login, cadastro, nova senha e códigos

/// O botão do canto das telas de e-mail: X fecha, a seta volta à etapa anterior.
enum AuthLeading { case close, back }

/// Tela das entradas por e-mail: a barra do sistema (transparente, com o X ou a seta no vidro), o símbolo do ODSign, o
/// título, os campos e, no pé, o atalho para a outra tela em pílula de vidro ("Entrar em uma conta existente").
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
        ScrollView {
            VStack(alignment: .leading, spacing: 24) {
                BrandSymbol(size: 44)
                content()
            }
            .padding(.horizontal, 24)
            .padding(.top, 4)
            .padding(.bottom, 32)
            .frame(maxWidth: 520, alignment: .leading)
            .frame(maxWidth: .infinity)
        }
        .scrollDismissesKeyboard(.interactively)
        .scrollBounceBehavior(.basedOnSize)
        .safeAreaInset(edge: .bottom, spacing: 0) {
            footer()
        }
        .navigationBarTitleDisplayMode(.inline)
        .navigationBarBackButtonHidden(true)
        .toolbar {
            ToolbarItem(placement: .topBarLeading) {
                Button(action: action) {
                    Image(systemName: leading == .close ? "xmark" : "chevron.backward")
                }
                .accessibilityLabel(leading == .close ? "Fechar" : "Voltar")
                .accessibilityIdentifier(leading == .close ? "auth-close" : "auth-back")
            }
        }
    }
}

extension AuthScreen where Footer == EmptyView {
    init(leading: AuthLeading, action: @escaping () -> Void, @ViewBuilder content: @escaping () -> Content) {
        self.init(leading: leading, action: action, content: content, footer: { EmptyView() })
    }
}

/// Pé das telas de e-mail: o atalho para a outra tela, na pílula de vidro flutuando no fim da tela.
struct AuthFooterLink: View {
    let title: String
    var identifier: String?
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            ButtonLabel(title, fullWidth: false, spinner: Theme.accent)
                .padding(.horizontal, 6)
        }
        .actionButton(.secondary, large: false)
        .accessibilityIdentifier(identifier ?? title)
        .frame(maxWidth: .infinity)
        .padding(.top, 8)
        .padding(.bottom, 8)
    }
}

/// Título e o texto de apoio de cada tela, à esquerda.
struct AuthHeading: View {
    let title: String
    var subtitle: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            Text(title)
                .font(.title.bold())
                .foregroundStyle(.primary)
                .accessibilityAddTraits(.isHeader)
            if let subtitle {
                Text(subtitle)
                    .font(.body)
                    .foregroundStyle(.secondary)
            }
        }
        .multilineTextAlignment(.leading)
        .fixedSize(horizontal: false, vertical: true)
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

/// Campo das telas de entrada (o `InputField`: rótulo acima, a caixa preenchida e o erro do servidor embaixo).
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
        InputField(label, text: $text, supporting: supporting, error: error, secure: secure, keyboard: keyboard, content: content, capitalization: capitalization, identifier: identifier)
    }
}

/// Botão principal (o vidro colorido no iOS 26), na largura toda: desativado até a tela estar pronta, com o indicador
/// ao enviar.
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
        .actionButton(.primary)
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
            .font(.subheadline.weight(.semibold))
            .buttonStyle(.borderless)
            .frame(maxWidth: .infinity, alignment: .leading)
            .accessibilityIdentifier(identifier ?? title)
    }
}

/// A opção das novidades nas telas de começo, com o texto que o servidor guarda como prova do consentimento
/// (`MarketingConsent::emailText`, o mesmo do cadastro do site e do Android), no círculo de marcar do Lembretes.
struct MarketingCheckbox: View {
    @Binding var isOn: Bool

    var body: some View {
        Button {
            isOn.toggle()
        } label: {
            HStack(alignment: .top, spacing: 10) {
                Image(systemName: isOn ? "checkmark.circle.fill" : "circle")
                    .font(.title3)
                    .foregroundStyle(isOn ? Theme.accent : Color.secondary)
                    .contentTransition(.symbolEffect(.replace))
                Text("Quero receber dicas, novidades e ofertas do ODSign por e-mail. Posso cancelar quando quiser.")
                    .font(.subheadline)
                    .foregroundStyle(.primary)
                    .multilineTextAlignment(.leading)
                    .fixedSize(horizontal: false, vertical: true)
                Spacer(minLength: 0)
            }
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .sensoryFeedback(.selection, trigger: isOn)
        .accessibilityAddTraits(.isToggle)
        .accessibilityValue(isOn ? "Marcado" : "Desmarcado")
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
                .font(.footnote)
                .foregroundStyle(.secondary)
                .tint(.primary)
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
        part.font = Font.footnote.weight(.semibold)
        part.underlineStyle = Text.LineStyle.single
        part.foregroundColor = Color.primary
        return part
    }
}

// MARK: - Telas de verificação (código por SMS, código por e-mail e as duas etapas)

/// Topo das telas de código: o símbolo grande na primária, o título e a frase com o número ou o e-mail mascarado em
/// destaque.
struct VerificationHeader: View {
    let symbol: String
    let title: String
    var message: String?
    /// Parte da frase em destaque (o celular mascarado ou o e-mail).
    var highlight: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 16) {
            Image(systemName: symbol)
                .font(.system(size: 40, weight: .regular))
                .symbolRenderingMode(.hierarchical)
                .foregroundStyle(Theme.accent)
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 8) {
                Text(title)
                    .font(.title.bold())
                    .foregroundStyle(.primary)
                    .accessibilityAddTraits(.isHeader)
                if let message {
                    Text(attributed(message))
                        .font(.body)
                        .foregroundStyle(.secondary)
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
            text[range].foregroundColor = Color.primary
            text[range].font = Font.body.weight(.semibold)
        }
        return text
    }
}

/// Uma forma alternativa de receber ou digitar o código ("Tentar de outra forma").
struct VerificationAlternative: Identifiable {
    let id: String
    let symbol: String
    let title: String
    var detail: String?
    let action: () -> Void
}

/// "Tentar de outra forma" no cartão agrupado do sistema: o símbolo, o título, a linha de apoio e a seta. Só as formas
/// que o fluxo da tela aceita.
struct TryAnotherWayList: View {
    let options: [VerificationAlternative]
    var title = "Tentar de outra forma"

    var body: some View {
        if !options.isEmpty {
            VStack(alignment: .leading, spacing: 8) {
                Text(title)
                    .font(.subheadline.weight(.semibold))
                    .foregroundStyle(.secondary)
                    .accessibilityAddTraits(.isHeader)
                VStack(spacing: 0) {
                    ForEach(options) { option in
                        Button(action: option.action) {
                            HStack(spacing: 14) {
                                Image(systemName: option.symbol)
                                    .font(.body.weight(.medium))
                                    .foregroundStyle(Theme.accent)
                                    .frame(width: 26)
                                VStack(alignment: .leading, spacing: 2) {
                                    Text(option.title)
                                        .foregroundStyle(Color.primary)
                                    if let detail = option.detail {
                                        Text(detail)
                                            .font(.footnote)
                                            .foregroundStyle(Color.secondary)
                                    }
                                }
                                .multilineTextAlignment(.leading)
                                Spacer(minLength: 8)
                                Image(systemName: "chevron.forward")
                                    .font(.footnote.weight(.semibold))
                                    .foregroundStyle(Color(.tertiaryLabel))
                            }
                            .padding(.horizontal, 16)
                            .padding(.vertical, 12)
                            .frame(minHeight: 52)
                            .contentShape(Rectangle())
                        }
                        .buttonStyle(RowButtonStyle())
                        .accessibilityIdentifier(option.id)
                        if option.id != options.last?.id {
                            Divider()
                                .padding(.leading, 56)
                        }
                    }
                }
                .background(Color(.secondarySystemBackground))
                .clipShape(RoundedRectangle(cornerRadius: Theme.Radius.tile, style: .continuous))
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
            ButtonLabel(left > 0 ? "Reenviar código em \(left) s" : "Reenviar código", loading: sending, fullWidth: false, spinner: Theme.accent)
                .monospacedDigit()
        }
        .font(.subheadline)
        .buttonStyle(.borderless)
        .disabled(left > 0 || sending)
        .frame(maxWidth: .infinity, alignment: .leading)
        .frame(minHeight: 44)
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
            Theme.brandNight(proxy.size)
        }
        .ignoresSafeArea()
    }
}

/// Aparência escolhida no iPhone (clara ou escura). As boas-vindas são sempre escuras; os painéis e as telas de e-mail
/// que abrem por cima seguem o iPhone.
@MainActor
func systemColorScheme() -> ColorScheme {
    // A tela, e não a cena: o escuro forçado das boas-vindas também muda os traços da cena.
    let scene = UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }.first
    let style = scene?.screen.traitCollection.userInterfaceStyle ?? UITraitCollection.current.userInterfaceStyle
    return style == .dark ? .dark : .light
}

/// Opção de entrada: o botão de vidro na largura toda, com a marca à esquerda e o texto no meio.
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
                // Color.primary (e não o estilo .primary, que no botão de vidro vira a cor de destaque): o texto e as
                // marcas ficam em preto ou branco, como pedem as regras do Iniciar sessão com a Apple.
                ButtonLabel(title, loading: loading, spinner: Color.primary)
                    .foregroundStyle(Color.primary)
                    .lineLimit(1)
                    .minimumScaleFactor(0.8)
                    .padding(.horizontal, 28)
            }
        }
        .actionButton(.neutral)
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
