import ODSignCore
import SwiftUI

/// Campo das telas de entrar, cadastro e nova senha: rótulo em cima, borda de 1 pt que fica na cor de destaque com o
/// foco, e o erro do servidor embaixo (o mesmo desenho dos campos do site).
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
            Text(label)
                .font(.subheadline.weight(.medium))
                .foregroundStyle(Theme.ink900)
            HStack(spacing: 8) {
                Group {
                    if secure && !revealed {
                        SecureField(placeholder, text: $text)
                    } else {
                        TextField(placeholder, text: $text)
                            .keyboardType(keyboard)
                            .textInputAutocapitalization(capitalization)
                    }
                }
                .textContentType(content)
                .autocorrectionDisabled(secure || keyboard == .emailAddress)
                .focused($focused)
                .font(.body)
                .accessibilityIdentifier(identifier ?? label)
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
            .padding(.horizontal, 12)
            .frame(minHeight: 48)
            .background(RoundedRectangle(cornerRadius: Theme.radiusControl).fill(Color.white))
            .overlay(
                RoundedRectangle(cornerRadius: Theme.radiusControl)
                    .stroke(error != nil ? Theme.danger600 : (focused ? Theme.accent : Theme.linha), lineWidth: focused || error != nil ? 1.5 : 1)
            )
            if let error {
                Text(error)
                    .font(.footnote)
                    .foregroundStyle(Theme.danger600)
                    .fixedSize(horizontal: false, vertical: true)
            }
        }
    }
}

/// Título e texto de apoio de cada etapa.
struct AuthHeading: View {
    let title: String
    var subtitle: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            Text(title)
                .font(.title2.weight(.semibold))
                .foregroundStyle(Theme.ink900)
            if let subtitle {
                Text(subtitle)
                    .font(.body)
                    .foregroundStyle(Theme.ink700)
                    .fixedSize(horizontal: false, vertical: true)
            }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

/// Logotipo do ODSign no topo das telas públicas (entrar, criar conta, nova senha e confirmação), em tamanho grande.
struct AuthLogo: View {
    var body: some View {
        Image("LogoHorizontal")
            .resizable()
            .scaledToFit()
            .frame(height: 48)
            .frame(maxWidth: .infinity)
            .accessibilityLabel("ODSign")
            .padding(.top, 8)
            .padding(.bottom, 4)
    }
}

/// Botão principal com o indicador de carregamento.
struct AuthPrimaryButton: View {
    let title: String
    var loading = false
    var identifier: String?
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            if loading {
                ProgressView().tint(.white)
            } else {
                Text(title)
            }
        }
        .buttonStyle(PillButtonStyle())
        .disabled(loading)
        .accessibilityIdentifier(identifier ?? title)
    }
}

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
