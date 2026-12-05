import ODSignCore
import SwiftUI
import UIKit

// Controles desenhados pelo app: o campo das telas de entrada, as caixas do código de verificação e os chips de filtro
// (no vidro no iOS 26). Interruptores, seleção, menus e o controle segmentado são os do sistema.

// MARK: - Campo (rótulo acima, caixa preenchida de cantos contínuos, erro embaixo)

struct InputField: View {
    let label: String
    @Binding var text: String
    var placeholder: String?
    var supporting: String?
    var error: String?
    var secure = false
    var keyboard: UIKeyboardType = .default
    var content: UITextContentType?
    var capitalization: TextInputAutocapitalization = .sentences
    /// Linhas do campo de várias linhas (nil = uma linha).
    var lines: ClosedRange<Int>?
    var identifier: String?

    @FocusState private var focused: Bool
    @State private var revealed = false

    init(_ label: String, text: Binding<String>, placeholder: String? = nil, supporting: String? = nil, error: String? = nil, secure: Bool = false, keyboard: UIKeyboardType = .default, content: UITextContentType? = nil, capitalization: TextInputAutocapitalization = .sentences, lines: ClosedRange<Int>? = nil, identifier: String? = nil) {
        self.label = label
        _text = text
        self.placeholder = placeholder
        self.supporting = supporting
        self.error = error
        self.secure = secure
        self.keyboard = keyboard
        self.content = content
        self.capitalization = capitalization
        self.lines = lines
        self.identifier = identifier
    }

    private var borderColor: Color {
        error != nil ? Theme.danger : Theme.accent
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            Text(label)
                .font(.subheadline.weight(.medium))
                .foregroundStyle(.secondary)
                .accessibilityHidden(true)
            HStack(alignment: lines == nil ? .center : .top, spacing: 8) {
                input
                    .frame(maxWidth: .infinity, alignment: .leading)
                if secure {
                    Button {
                        revealed.toggle()
                    } label: {
                        Image(systemName: revealed ? "eye.slash" : "eye")
                            .foregroundStyle(.secondary)
                            .frame(width: 36, height: 36)
                            .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(revealed ? "Esconder a senha" : "Mostrar a senha")
                } else if error != nil {
                    Image(systemName: "exclamationmark.circle.fill")
                        .foregroundStyle(Theme.danger)
                        .accessibilityHidden(true)
                }
            }
            .padding(.leading, 16)
            .padding(.trailing, secure ? 8 : 16)
            .padding(.vertical, lines == nil ? 0 : 14)
            .frame(minHeight: 52)
            .background(RoundedRectangle(cornerRadius: Theme.Radius.field, style: .continuous).fill(Color(.tertiarySystemFill)))
            .overlay(
                RoundedRectangle(cornerRadius: Theme.Radius.field, style: .continuous)
                    .strokeBorder(borderColor, lineWidth: 1.5)
                    .opacity(focused || error != nil ? 1 : 0)
            )
            .contentShape(Rectangle())
            .onTapGesture { focused = true }
            .animation(.easeOut(duration: 0.15), value: focused)
            if let message = error ?? supporting {
                Text(message)
                    .font(.footnote)
                    .foregroundStyle(error != nil ? Theme.danger : Color.secondary)
                    .fixedSize(horizontal: false, vertical: true)
                    .accessibilityHidden(true)
            }
        }
    }

    @ViewBuilder
    private var input: some View {
        Group {
            if secure && !revealed {
                SecureField(placeholder ?? "", text: $text)
            } else if let lines {
                TextField(placeholder ?? "", text: $text, axis: .vertical)
                    .lineLimit(lines)
            } else {
                TextField(placeholder ?? "", text: $text)
            }
        }
        .keyboardType(keyboard)
        .textInputAutocapitalization(secure ? .never : capitalization)
        .textContentType(content)
        .autocorrectionDisabled(secure || keyboard == .emailAddress || content == .oneTimeCode)
        .focused($focused)
        .font(.body)
        .accessibilityLabel(label)
        .accessibilityHint(error ?? supporting ?? "")
        .accessibilityIdentifier(identifier ?? label)
    }
}

// MARK: - Caixas do código de verificação

/// Seis caixas do código num campo só: o teclado numérico, o preenchimento automático do código do SMS
/// (`.oneTimeCode`) e o Colar entram no campo invisível por baixo, que fica só com os dígitos.
struct VerificationCodeField: View {
    @Binding var code: String
    var length = 6
    var error: String?
    var identifier: String?
    var autofocus = true

    @FocusState private var focused: Bool
    @ScaledMetric(relativeTo: .title2) private var boxHeight: CGFloat = 58

    init(code: Binding<String>, length: Int = 6, error: String? = nil, identifier: String? = nil, autofocus: Bool = true) {
        _code = code
        self.length = length
        self.error = error
        self.identifier = identifier
        self.autofocus = autofocus
    }

    private var digits: Binding<String> {
        Binding(get: { code }, set: { code = String($0.filter(\.isNumber).prefix(length)) })
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            ZStack {
                TextField("", text: digits)
                    .keyboardType(.numberPad)
                    .textContentType(.oneTimeCode)
                    .autocorrectionDisabled()
                    .focused($focused)
                    .foregroundStyle(Color.clear)
                    .tint(Color.clear)
                    .frame(maxWidth: .infinity, minHeight: boxHeight)
                    .opacity(0.02)
                    .accessibilityLabel("Código de \(length) números")
                    .accessibilityValue(code.isEmpty ? "vazio" : code.map(String.init).joined(separator: " "))
                    .accessibilityHint(error ?? "")
                    .accessibilityIdentifier(identifier ?? "code")
                HStack(spacing: 8) {
                    ForEach(0..<length, id: \.self) { index in
                        box(index)
                    }
                }
                .allowsHitTesting(false)
                .accessibilityHidden(true)
            }
            if let error {
                Text(error)
                    .font(.footnote)
                    .foregroundStyle(Theme.danger)
                    .fixedSize(horizontal: false, vertical: true)
                    .accessibilityHidden(true)
            }
        }
        .onAppear {
            if autofocus {
                focused = true
            }
        }
    }

    private func box(_ index: Int) -> some View {
        let characters = Array(code)
        let digit = index < characters.count ? String(characters[index]) : ""
        let active = focused && index == min(characters.count, length - 1)
        let shape = RoundedRectangle(cornerRadius: 12, style: .continuous)
        return ZStack {
            shape.fill(Color(.tertiarySystemFill))
            shape
                .strokeBorder(error != nil ? Theme.danger : Theme.accent, lineWidth: 2)
                .opacity(active || error != nil ? 1 : 0)
            if digit.isEmpty && active {
                Capsule()
                    .fill(Theme.accent)
                    .frame(width: 2, height: boxHeight * 0.4)
            } else {
                Text(digit)
                    .font(.title2.weight(.semibold).monospacedDigit())
                    .foregroundStyle(.primary)
                    .contentTransition(.numericText())
            }
        }
        .frame(minWidth: 36, maxWidth: 52)
        .frame(height: boxHeight)
        .animation(.snappy(duration: 0.18), value: active)
        .animation(.snappy(duration: 0.18), value: digit)
    }
}

// MARK: - Chips de filtro (vidro no iOS 26; antes, a pílula cheia na primária ou o preenchimento do sistema)

/// Toque que encolhe de leve, nos chips e nos blocos da Visão geral.
struct PressableStyle: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .scaleEffect(configuration.isPressed ? 0.96 : 1)
            .opacity(configuration.isPressed ? 0.9 : 1)
            .animation(.snappy(duration: 0.18), value: configuration.isPressed)
    }
}

/// Toque de linha desenhada pelo app fora da lista do sistema: o cinza do sistema por trás enquanto pressiona.
struct RowButtonStyle: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .background(Color(.systemFill).opacity(configuration.isPressed ? 1 : 0))
            .animation(.easeOut(duration: 0.12), value: configuration.isPressed)
    }
}

struct FilterChip: View {
    let title: String
    let selected: Bool
    var count: Int?
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 6) {
                Text(title)
                    .font(.subheadline.weight(selected ? .semibold : .medium))
                    .lineLimit(1)
                if let count, count > 0 {
                    Text(Formatting.badge(count) ?? "")
                        .font(.caption2.weight(.bold))
                        .monospacedDigit()
                        .foregroundStyle(selected ? Theme.accent : Color.white)
                        .padding(.horizontal, 6)
                        .frame(minWidth: 18, minHeight: 18)
                        .background(Capsule().fill(selected ? Color.white : Theme.danger))
                }
            }
            .foregroundStyle(selected ? Color.white : Color.primary)
            .padding(.horizontal, 15)
            .frame(minHeight: 36)
            .modifier(ChipBackground(selected: selected))
            .contentShape(Capsule())
        }
        .buttonStyle(PressableStyle())
        .accessibilityAddTraits(selected ? .isSelected : [])
        .accessibilityLabel(count.map { $0 > 0 ? "\(title), \($0)" : title } ?? title)
    }
}

private struct ChipBackground: ViewModifier {
    let selected: Bool

    @ViewBuilder
    func body(content: Content) -> some View {
        if #available(iOS 26.0, *) {
            content.glassEffect(GlassKit.glass(tint: selected ? Theme.accent : nil, interactive: true), in: .capsule)
        } else {
            content.background(Capsule().fill(selected ? Theme.accent : Color(.secondarySystemFill)))
        }
    }
}

/// Faixa rolável de chips de filtro (listas de envelopes, contas, usuários e as filas do Atendimento).
struct ChipBar<Option: Hashable & Identifiable>: View {
    let options: [Option]
    @Binding var selection: Option
    let label: (Option) -> String
    var count: (Option) -> Int? = { _ in nil }

    init(options: [Option], selection: Binding<Option>, label: @escaping (Option) -> String, count: @escaping (Option) -> Int? = { _ in nil }) {
        self.options = options
        _selection = selection
        self.label = label
        self.count = count
    }

    var body: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            GlassGroup(spacing: 8) {
                HStack(spacing: 8) {
                    ForEach(options) { option in
                        FilterChip(title: label(option), selected: option == selection, count: count(option)) {
                            withAnimation(.snappy) { selection = option }
                        }
                    }
                }
                .padding(.horizontal, Theme.margin)
                .padding(.vertical, 6)
            }
        }
        .scrollClipDisabled()
        .sensoryFeedback(.selection, trigger: selection)
    }
}
