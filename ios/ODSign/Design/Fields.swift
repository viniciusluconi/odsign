import ODSignCore
import SwiftUI
import UIKit

// Controles no desenho do web: o campo contornado de 56 (raio 4, o rótulo que sobe para a borda e o foco de 2 no
// primary), as caixas do código, a busca em pílula, os botões segmentados, as abas de página, a escolha única em lista e
// o interruptor em linha. Os seletores do sistema (arquivos, fotos, contatos, câmera) ficam como são.

// MARK: - Campo contornado

struct OutlinedField: View {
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
    /// A cor de trás do rótulo quando ele sobe para a borda (a da superfície onde o campo está).
    var background: Color = Theme.card

    @FocusState private var focused: Bool
    @State private var revealed = false

    init(_ label: String, text: Binding<String>, placeholder: String? = nil, supporting: String? = nil, error: String? = nil, secure: Bool = false, keyboard: UIKeyboardType = .default, content: UITextContentType? = nil, capitalization: TextInputAutocapitalization = .sentences, lines: ClosedRange<Int>? = nil, identifier: String? = nil, background: Color = Theme.card) {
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
        self.background = background
    }

    private var raised: Bool { focused || !text.isEmpty }

    private var borderColor: Color {
        if error != nil { return Theme.danger }
        return focused ? Theme.accent : Theme.outline
    }

    private var labelColor: Color {
        if error != nil { return Theme.danger }
        return focused ? Theme.accent : Theme.onSurfaceVariant
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            ZStack(alignment: .topLeading) {
                HStack(alignment: lines == nil ? .center : .top, spacing: 8) {
                    input
                        .frame(maxWidth: .infinity, alignment: .leading)
                    if secure {
                        Button {
                            revealed.toggle()
                        } label: {
                            Image(systemName: revealed ? "eye.slash" : "eye")
                                .foregroundStyle(Theme.onSurfaceVariant)
                                .frame(width: 40, height: 40)
                                .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                        .accessibilityLabel(revealed ? "Esconder a senha" : "Mostrar a senha")
                    } else if error != nil {
                        Image(systemName: "exclamationmark.circle")
                            .foregroundStyle(Theme.danger)
                            .accessibilityHidden(true)
                    }
                }
                .padding(.leading, 16)
                .padding(.trailing, secure ? 4 : 16)
                .padding(.vertical, lines == nil ? 4 : 16)
                .frame(minHeight: 56)
                Text(label)
                    .font(raised ? .caption : .body)
                    .foregroundStyle(labelColor)
                    .lineLimit(1)
                    .padding(.horizontal, 4)
                    .background(background)
                    .padding(.leading, 12)
                    .offset(y: raised ? -8 : 16)
                    .allowsHitTesting(false)
                    .accessibilityHidden(true)
            }
            .background(
                RoundedRectangle(cornerRadius: Theme.Radius.xs, style: .continuous)
                    .strokeBorder(borderColor, lineWidth: focused || error != nil ? 2 : 1)
            )
            .contentShape(Rectangle())
            .onTapGesture { focused = true }
            .animation(.easeOut(duration: 0.15), value: raised)
            .animation(.easeOut(duration: 0.15), value: focused)
            if let message = error ?? supporting {
                Text(message)
                    .font(.caption)
                    .foregroundStyle(error != nil ? Theme.danger : Theme.onSurfaceVariant)
                    .fixedSize(horizontal: false, vertical: true)
                    .padding(.horizontal, 16)
                    .accessibilityHidden(true)
            }
        }
        .padding(.top, 8)
    }

    @ViewBuilder
    private var input: some View {
        let prompt = raised ? (placeholder ?? "") : ""
        Group {
            if secure && !revealed {
                SecureField(prompt, text: $text)
            } else if let lines {
                TextField(prompt, text: $text, axis: .vertical)
                    .lineLimit(lines)
            } else {
                TextField(prompt, text: $text)
            }
        }
        .keyboardType(keyboard)
        .textInputAutocapitalization(secure ? .never : capitalization)
        .textContentType(content)
        .autocorrectionDisabled(secure || keyboard == .emailAddress || content == .oneTimeCode)
        .focused($focused)
        .font(.body)
        .foregroundStyle(Theme.onSurface)
        .tint(Theme.accent)
        .accessibilityLabel(label)
        .accessibilityHint(error ?? supporting ?? "")
        .accessibilityIdentifier(identifier ?? label)
    }
}

// MARK: - Caixas do código de verificação

/// Seis caixas contornadas do código num campo só: o teclado numérico, o preenchimento automático do código
/// (`.oneTimeCode`) e o Colar entram no campo invisível por baixo, que fica só com os dígitos.
struct VerificationCodeField: View {
    @Binding var code: String
    var length = 6
    var error: String?
    var identifier: String?
    var autofocus = true

    @FocusState private var focused: Bool
    @ScaledMetric(relativeTo: .title2) private var boxHeight: CGFloat = 56

    init(code: Binding<String>, length: Int = 6, error: String? = nil, identifier: String? = nil, autofocus: Bool = true) {
        _code = code
        self.length = length
        self.error = error
        self.identifier = identifier
        self.autofocus = autofocus
    }

    private var digits: Binding<String> {
        Binding(get: { code }, set: { code = OneTimeCode.typed($0, previous: code, length: length) })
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
                    .font(.caption)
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
        let shape = RoundedRectangle(cornerRadius: Theme.Radius.xs, style: .continuous)
        let stroke: Color = error != nil ? Theme.danger : (active ? Theme.accent : Theme.outline)
        return ZStack {
            shape.strokeBorder(stroke, lineWidth: active || error != nil ? 2 : 1)
            if digit.isEmpty && active {
                Capsule()
                    .fill(Theme.accent)
                    .frame(width: 2, height: boxHeight * 0.4)
            } else {
                Text(digit)
                    .font(.title2.monospacedDigit())
                    .foregroundStyle(Theme.onSurface)
                    .contentTransition(.numericText())
            }
        }
        .frame(minWidth: 36, maxWidth: 52)
        .frame(height: boxHeight)
        .animation(.snappy(duration: 0.18), value: active)
        .animation(.snappy(duration: 0.18), value: digit)
    }
}

// MARK: - Busca em pílula

/// Busca em pílula de 40 (surface-container-high, a lupa à direita), como a da barra do web.
struct SearchPill: View {
    @Binding var text: String
    var prompt = "Buscar envelopes"
    var identifier = "search-field"
    var autofocus = false
    @FocusState private var focused: Bool

    init(text: Binding<String>, prompt: String = "Buscar envelopes", identifier: String = "search-field", autofocus: Bool = false) {
        _text = text
        self.prompt = prompt
        self.identifier = identifier
        self.autofocus = autofocus
    }

    var body: some View {
        HStack(spacing: 8) {
            TextField(prompt, text: $text)
                .font(.body)
                .foregroundStyle(Theme.onSurface)
                .tint(Theme.accent)
                .textInputAutocapitalization(.never)
                .autocorrectionDisabled()
                .submitLabel(.search)
                .focused($focused)
                .accessibilityIdentifier(identifier)
            if !text.isEmpty {
                Button {
                    text = ""
                } label: {
                    Image(systemName: "xmark")
                        .font(.system(size: 14, weight: .medium))
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .frame(width: 32, height: 32)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel("Limpar a busca")
            }
            Image(systemName: "magnifyingglass")
                .font(.system(size: 18))
                .foregroundStyle(Theme.onSurfaceVariant)
                .accessibilityHidden(true)
        }
        .padding(.leading, 16)
        .padding(.trailing, 12)
        .frame(minHeight: 44)
        .background(Capsule().fill(Theme.surfaceHigh))
        .contentShape(Capsule())
        .onTapGesture { focused = true }
        .onAppear {
            if autofocus {
                focused = true
            }
        }
    }
}

// MARK: - Botões segmentados

/// Botões segmentados do M3: a pílula contornada, o escolhido no contêiner do primary com o visto.
struct SegmentedButtons<Option: Hashable>: View {
    let options: [Option]
    @Binding var selection: Option
    let label: (Option) -> String
    var identifier: (Option) -> String

    init(options: [Option], selection: Binding<Option>, label: @escaping (Option) -> String, identifier: @escaping (Option) -> String = { _ in "" }) {
        self.options = options
        _selection = selection
        self.label = label
        self.identifier = identifier
    }

    var body: some View {
        HStack(spacing: 0) {
            ForEach(Array(options.enumerated()), id: \.offset) { index, option in
                let selected = option == selection
                Button {
                    selection = option
                } label: {
                    HStack(spacing: 6) {
                        if selected {
                            Image(systemName: "checkmark")
                                .font(.system(size: 13, weight: .semibold))
                        }
                        Text(label(option))
                            .lineLimit(1)
                            .minimumScaleFactor(0.8)
                    }
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(selected ? Theme.onPrimaryContainer : Theme.onSurface)
                    .padding(.horizontal, 8)
                    .frame(maxWidth: .infinity, minHeight: 40)
                    .background(selected ? Theme.primaryContainer : Color.clear)
                    .overlay(alignment: .leading) {
                        if index > 0 {
                            Rectangle()
                                .fill(Theme.outline)
                                .frame(width: 1)
                        }
                    }
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityAddTraits(selected ? .isSelected : [])
                .accessibilityIdentifier(identifier(option))
            }
        }
        .clipShape(Capsule())
        .overlay(Capsule().strokeBorder(Theme.outline, lineWidth: 1))
        .sensoryFeedback(.selection, trigger: selection)
    }
}

// MARK: - Abas de página do M3

/// Abas de página (`UiPageTabs`): só o texto, alinhadas à margem, o indicador de 3 no primary embaixo da escolhida e a
/// linha em outline-variant na largura toda.
struct PageTabs<Option: Hashable & Identifiable>: View {
    let options: [Option]
    @Binding var selection: Option
    let label: (Option) -> String
    var count: (Option) -> Int?

    init(options: [Option], selection: Binding<Option>, label: @escaping (Option) -> String, count: @escaping (Option) -> Int? = { _ in nil }) {
        self.options = options
        _selection = selection
        self.label = label
        self.count = count
    }

    var body: some View {
        HStack(spacing: 24) {
            ForEach(options) { option in
                let selected = option == selection
                Button {
                    selection = option
                } label: {
                    HStack(spacing: 6) {
                        Text(label(option))
                        if let value = count(option), let text = Formatting.badge(value) {
                            Text(text)
                                .font(.caption2.weight(.semibold))
                                .monospacedDigit()
                                .foregroundStyle(Theme.onPrimary)
                                .padding(.horizontal, 5)
                                .frame(minWidth: 18, minHeight: 18)
                                .background(Capsule().fill(Theme.primary))
                        }
                    }
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(selected ? Theme.accent : Theme.onSurfaceVariant)
                    .padding(.vertical, 13)
                    .overlay(alignment: .bottom) {
                        UnevenRoundedRectangle(topLeadingRadius: 3, topTrailingRadius: 3)
                            .fill(Theme.accent)
                            .frame(height: 3)
                            .opacity(selected ? 1 : 0)
                    }
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityAddTraits(selected ? [.isSelected, .isButton] : .isButton)
                .accessibilityIdentifier("tab-\(option.id)")
            }
            Spacer(minLength: 0)
        }
        .padding(.horizontal, Theme.pageMargin)
        .overlay(alignment: .bottom) {
            Rectangle()
                .fill(Theme.outlineVariant)
                .frame(height: 1)
        }
        .animation(.snappy(duration: 0.2), value: selection)
        .sensoryFeedback(.selection, trigger: selection)
    }
}

// MARK: - Escolha única em lista

/// Uma opção da escolha única: o ícone, o nome, a explicação e o botão de opção do M3 à direita.
struct ChoiceRow: View {
    let title: String
    var detail: String?
    var symbol: String?
    let selected: Bool
    var identifier: String?
    let action: () -> Void

    init(_ title: String, detail: String? = nil, symbol: String? = nil, selected: Bool, identifier: String? = nil, action: @escaping () -> Void) {
        self.title = title
        self.detail = detail
        self.symbol = symbol
        self.selected = selected
        self.identifier = identifier
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            HStack(spacing: 16) {
                if let symbol {
                    SymbolImage(symbol)
                        .font(.system(size: 20))
                        .foregroundStyle(selected ? Theme.accent : Theme.onSurfaceVariant)
                        .frame(width: 24)
                }
                VStack(alignment: .leading, spacing: 2) {
                    Text(title)
                        .font(.body)
                        .foregroundStyle(Theme.onSurface)
                    if let detail {
                        Text(detail)
                            .font(.caption)
                            .foregroundStyle(Theme.onSurfaceVariant)
                            .fixedSize(horizontal: false, vertical: true)
                    }
                }
                .multilineTextAlignment(.leading)
                .frame(maxWidth: .infinity, alignment: .leading)
                ZStack {
                    Circle()
                        .strokeBorder(selected ? Theme.accent : Theme.onSurfaceVariant, lineWidth: 2)
                        .frame(width: 20, height: 20)
                    if selected {
                        Circle()
                            .fill(Theme.accent)
                            .frame(width: 10, height: 10)
                    }
                }
                .accessibilityHidden(true)
            }
            .padding(.horizontal, 16)
            .padding(.vertical, 12)
            .frame(minHeight: 56)
            .contentShape(Rectangle())
        }
        .buttonStyle(RowButtonStyle())
        .accessibilityAddTraits(selected ? .isSelected : [])
        .accessibilityIdentifier(identifier ?? title)
    }
}

/// Interruptor em linha: o ícone, o nome, a explicação e o interruptor do sistema no primary.
struct SwitchRow: View {
    let title: String
    var detail: String?
    var symbol: String?
    @Binding var isOn: Bool
    var identifier: String?

    init(_ title: String, detail: String? = nil, symbol: String? = nil, isOn: Binding<Bool>, identifier: String? = nil) {
        self.title = title
        self.detail = detail
        self.symbol = symbol
        _isOn = isOn
        self.identifier = identifier
    }

    var body: some View {
        Toggle(isOn: $isOn) {
            HStack(spacing: 16) {
                if let symbol {
                    SymbolImage(symbol)
                        .font(.system(size: 20))
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .frame(width: 24)
                }
                VStack(alignment: .leading, spacing: 2) {
                    Text(title)
                        .font(.body)
                        .foregroundStyle(Theme.onSurface)
                    if let detail {
                        Text(detail)
                            .font(.caption)
                            .foregroundStyle(Theme.onSurfaceVariant)
                            .fixedSize(horizontal: false, vertical: true)
                    }
                }
            }
        }
        .tint(Theme.primary)
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .frame(minHeight: 56)
        .accessibilityIdentifier(identifier ?? title)
    }
}

/// Linha de navegação das listas em cartão: o ícone, o nome, a explicação e a seta (ou o ↗ do que abre fora).
struct NavigationRow: View {
    let title: String
    var detail: String?
    var symbol: String?
    var external = false
    /// Sair e Excluir minha conta: o nome e o ícone no vermelho.
    var destructive = false
    var identifier: String?
    let action: () -> Void

    init(_ title: String, detail: String? = nil, symbol: String? = nil, external: Bool = false, destructive: Bool = false, identifier: String? = nil, action: @escaping () -> Void) {
        self.title = title
        self.detail = detail
        self.symbol = symbol
        self.external = external
        self.destructive = destructive
        self.identifier = identifier
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            HStack(spacing: 16) {
                if let symbol {
                    SymbolImage(symbol)
                        .font(.system(size: 20))
                        .foregroundStyle(destructive ? Theme.danger : Theme.onSurfaceVariant)
                        .frame(width: 24)
                }
                VStack(alignment: .leading, spacing: 2) {
                    Text(title)
                        .font(.body)
                        .foregroundStyle(destructive ? Theme.danger : Theme.onSurface)
                    if let detail {
                        Text(detail)
                            .font(.caption)
                            .foregroundStyle(Theme.onSurfaceVariant)
                            .fixedSize(horizontal: false, vertical: true)
                    }
                }
                .multilineTextAlignment(.leading)
                .frame(maxWidth: .infinity, alignment: .leading)
                Image(systemName: external ? "arrow.up.forward" : "chevron.forward")
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .accessibilityHidden(true)
            }
            .padding(.horizontal, 16)
            .padding(.vertical, 12)
            .frame(minHeight: 56)
            .contentShape(Rectangle())
        }
        .buttonStyle(RowButtonStyle())
        .accessibilityHint(external ? "Abre a página" : "")
        .accessibilityIdentifier(identifier ?? title)
    }
}
