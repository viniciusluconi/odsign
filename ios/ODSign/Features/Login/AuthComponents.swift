import AuthenticationServices
import ODSignCore
import SwiftUI
import UIKit

// MARK: - Moldura das telas de e-mail, login, cadastro e nova senha

/// O botão do canto das telas de e-mail: X fecha, a seta volta à etapa anterior.
enum AuthLeading { case close, back }

/// Tela branca das entradas por e-mail: botão redondo no canto (X para fechar ou seta para voltar), símbolo do ODSign,
/// título centrado e, no pé, a linha com o atalho para a outra tela ("Entrar em uma conta existente").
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
                CircleIconButton(icon: leading == .close ? "X" : "ArrowLeft", label: leading == .close ? "Fechar" : "Voltar", action: action)
                Spacer()
            }
            .padding(.horizontal, 20)
            .padding(.top, 8)
            ScrollView {
                VStack(spacing: 20) {
                    Image("Symbol")
                        .resizable()
                        .scaledToFit()
                        .frame(width: 56, height: 56)
                        .accessibilityLabel("ODSign")
                        .padding(.top, 36)
                        .padding(.bottom, 4)
                    content()
                }
                .padding(.horizontal, 20)
                .padding(.bottom, 24)
                .frame(maxWidth: 520)
                .frame(maxWidth: .infinity)
            }
            .scrollDismissesKeyboard(.interactively)
            footer()
        }
        .background(Color.white.ignoresSafeArea())
        .toolbar(.hidden, for: .navigationBar)
        .navigationBarBackButtonHidden(true)
    }
}

extension AuthScreen where Footer == EmptyView {
    init(leading: AuthLeading, action: @escaping () -> Void, @ViewBuilder content: @escaping () -> Content) {
        self.init(leading: leading, action: action, content: content, footer: { EmptyView() })
    }
}

/// Pé das telas de e-mail: linha fina e o atalho centrado.
struct AuthFooterLink: View {
    let title: String
    var identifier: String?
    let action: () -> Void

    var body: some View {
        VStack(spacing: 0) {
            Rectangle().fill(Theme.linha).frame(height: 1)
                .padding(.horizontal, 20)
            Button(title, action: action)
                .font(.headline.weight(.semibold))
                .foregroundStyle(Theme.accent)
                .frame(maxWidth: .infinity, minHeight: 64)
                .accessibilityIdentifier(identifier ?? title)
        }
        .padding(.bottom, 8)
        .background(Color.white)
    }
}

/// Botão redondo de 44 pt com borda fina e sombra leve (fechar ou voltar).
struct CircleIconButton: View {
    let icon: String
    let label: String
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            Icon(icon, size: 24)
                .foregroundStyle(Theme.ink900)
                .frame(width: 48, height: 48)
                .background(Circle().fill(Color.white))
                .overlay(Circle().stroke(Theme.linha, lineWidth: 1))
                .shadow(color: Theme.nanquim.opacity(0.08), radius: 8, y: 2)
        }
        .accessibilityLabel(label)
    }
}

/// Título centrado e o texto de apoio de cada tela.
struct AuthHeading: View {
    let title: String
    var subtitle: String?

    var body: some View {
        VStack(spacing: 12) {
            Text(title)
                .font(.title.weight(.bold))
                .foregroundStyle(Theme.ink900)
            if let subtitle {
                Text(subtitle)
                    .font(.body)
                    .foregroundStyle(Theme.ink700)
            }
        }
        .multilineTextAlignment(.center)
        .fixedSize(horizontal: false, vertical: true)
        .frame(maxWidth: .infinity)
        .padding(.bottom, 8)
    }
}

/// Campo em pílula cinza, sem rótulo por cima: o nome fica dentro do campo e sobe, pequeno, quando há texto. O foco e
/// o erro ganham a borda; o erro do servidor aparece embaixo.
struct AuthField: View {
    let label: String
    @Binding var text: String
    var placeholder: String = ""
    var secure = false
    var error: String?
    var keyboard: UIKeyboardType = .default
    var content: UITextContentType?
    var capitalization: TextInputAutocapitalization = .sentences
    var identifier: String?

    @FocusState private var focused: Bool
    @State private var revealed = false

    init(label: String, text: Binding<String>, placeholder: String = "", secure: Bool = false, error: String? = nil, keyboard: UIKeyboardType = .default, content: UITextContentType? = nil, capitalization: TextInputAutocapitalization = .sentences, identifier: String? = nil) {
        self.label = label
        _text = text
        self.placeholder = placeholder
        self.secure = secure
        self.error = error
        self.keyboard = keyboard
        self.content = content
        self.capitalization = capitalization
        self.identifier = identifier
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            HStack(spacing: 8) {
                VStack(alignment: .leading, spacing: 1) {
                    if !text.isEmpty {
                        Text(label)
                            .font(.caption)
                            .foregroundStyle(Theme.ink500)
                            .accessibilityHidden(true)
                    }
                    Group {
                        if secure && !revealed {
                            SecureField("", text: $text, prompt: prompt)
                        } else {
                            TextField("", text: $text, prompt: prompt)
                                .keyboardType(keyboard)
                                .textInputAutocapitalization(capitalization)
                        }
                    }
                    .textContentType(content)
                    .autocorrectionDisabled(secure || keyboard == .emailAddress)
                    .focused($focused)
                    .font(.body)
                    .foregroundStyle(Theme.ink900)
                    .accessibilityLabel(label)
                    .accessibilityIdentifier(identifier ?? label)
                }
                if secure {
                    Button {
                        revealed.toggle()
                    } label: {
                        Icon("Eye", size: 20)
                            .foregroundStyle(revealed ? Theme.accent : Theme.ink500)
                    }
                    .accessibilityLabel(revealed ? "Esconder a senha" : "Mostrar a senha")
                }
            }
            .padding(.horizontal, 20)
            .frame(minHeight: 58)
            // Campo preenchido do preset: muted a 50%, sem borda até o foco; no foco (ou com erro), borda na cor e halo de
            // 3 pt por fora a 20%.
            .background(Capsule().fill(Theme.field))
            .background(
                Capsule().stroke((error != nil ? Theme.danger600 : Theme.accent).opacity(0.2), lineWidth: 6)
                    .opacity(focused || error != nil ? 1 : 0)
            )
            .overlay(
                Capsule().stroke(error != nil ? Theme.danger600 : Theme.accent, lineWidth: 1)
                    .opacity(focused || error != nil ? 1 : 0)
            )
            .animation(.easeOut(duration: 0.15), value: focused)
            .contentShape(Capsule())
            .onTapGesture { focused = true }
            if let error {
                Text(error)
                    .font(.footnote)
                    .foregroundStyle(Theme.danger600)
                    .fixedSize(horizontal: false, vertical: true)
                    .padding(.horizontal, 20)
            }
        }
    }

    /// O nome do campo dentro dele, como no site em pílula (o `placeholder` antigo não é mais mostrado).
    private var prompt: Text {
        Text(label).foregroundStyle(Theme.ink500)
    }
}

/// Botão principal em pílula: cinza e apagado até a tela estar pronta, ultramar quando dá para seguir.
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
            ZStack {
                if loading {
                    ProgressView().tint(.white)
                } else {
                    Text(title)
                }
            }
            .font(.headline.weight(.medium))
            .foregroundStyle(enabled ? Color.white : Theme.ink300)
            .frame(maxWidth: .infinity, minHeight: 56)
            .background(Capsule().fill(enabled ? Theme.accent : Theme.rascunho))
            .contentShape(Capsule())
        }
        .buttonStyle(PressableStyle())
        .disabled(!enabled || loading)
        .accessibilityIdentifier(identifier ?? title)
    }
}

/// Só a transparência ao tocar, para os botões desenhados aqui.
struct PressableStyle: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label.opacity(configuration.isPressed ? 0.8 : 1)
    }
}

/// Link de texto à esquerda ("Esqueceu a senha?").
struct AuthTextLink: View {
    let title: String
    var identifier: String?
    let action: () -> Void

    var body: some View {
        Button(title, action: action)
            .font(.subheadline.weight(.medium))
            .foregroundStyle(Theme.accent)
            .frame(maxWidth: .infinity, alignment: .leading)
            .padding(.horizontal, 4)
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
            HStack(alignment: .center, spacing: 14) {
                RoundedRectangle(cornerRadius: 6)
                    .stroke(isOn ? Theme.accent : Theme.ink500, lineWidth: 2)
                    .background(RoundedRectangle(cornerRadius: 6).fill(isOn ? Theme.accent : Color.clear))
                    .overlay {
                        if isOn {
                            Icon("Check", size: 16)
                                .foregroundStyle(.white)
                        }
                    }
                    .frame(width: 24, height: 24)
                Text("Quero receber dicas, novidades e ofertas do ODSign por e-mail. Posso cancelar quando quiser.")
                    .font(.subheadline)
                    .foregroundStyle(Theme.ink900)
                    .multilineTextAlignment(.leading)
                    .fixedSize(horizontal: false, vertical: true)
                Spacer(minLength: 0)
            }
            .padding(.horizontal, 8)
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
                .font(.footnote)
                .foregroundStyle(Theme.ink500)
                .tint(Theme.ink900)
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
        part.foregroundColor = Theme.ink900
        return part
    }
}

// MARK: - Boas-vindas e opções de entrada

/// O fundo do topo do site (`.s-hero-dark`): nanquim com o brilho ultramar no canto de cima e o luz embaixo.
struct WelcomeBackground: View {
    var body: some View {
        GeometryReader { proxy in
            let size = proxy.size
            ZStack {
                Theme.nanquim
                RadialGradient(colors: [Theme.ultramar.opacity(0.7), Theme.ultramar.opacity(0)], center: UnitPoint(x: 1, y: -0.04), startRadius: 0, endRadius: max(size.width, 360) * 0.95)
                RadialGradient(colors: [Theme.luz.opacity(0.35), Theme.luz.opacity(0)], center: UnitPoint(x: -0.12, y: 1.04), startRadius: 0, endRadius: max(size.width, 360) * 0.8)
            }
        }
        .ignoresSafeArea()
    }
}

/// Botão das opções de entrada: pílula com contorno, o ícone à esquerda e o texto no meio.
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
                        .frame(width: 24, height: 24)
                        .accessibilityHidden(true)
                    Spacer()
                }
                if loading {
                    ProgressView().tint(Theme.ink900)
                } else {
                    Text(title)
                        .font(.headline.weight(.semibold))
                        .foregroundStyle(Theme.ink900)
                        .lineLimit(1)
                        .minimumScaleFactor(0.8)
                        .padding(.horizontal, 36)
                }
            }
            .padding(.horizontal, 20)
            .frame(maxWidth: .infinity, minHeight: 56)
            .background(Capsule().fill(Color.white))
            .overlay(Capsule().stroke(Theme.ink300, lineWidth: 1))
            .contentShape(Capsule())
        }
        .buttonStyle(PressableStyle())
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

// MARK: - Código e erros

/// "Reenviar código" com a contagem regressiva do servidor (`resend_in`).
struct ResendCodeButton: View {
    let seconds: Int
    let sending: Bool
    let action: () -> Void
    @State private var left = 0
    @State private var timer: Timer?

    init(seconds: Int, sending: Bool, action: @escaping () -> Void) {
        self.seconds = seconds
        self.sending = sending
        self.action = action
    }

    var body: some View {
        Button(left > 0 ? "Reenviar código em \(left) s" : "Reenviar código", action: action)
            .font(.subheadline.weight(.semibold))
            .foregroundStyle(left > 0 || sending ? Theme.ink500 : Theme.accent)
            .disabled(left > 0 || sending)
            .onAppear { restart(seconds) }
            .onChange(of: seconds) { _, value in restart(value) }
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
