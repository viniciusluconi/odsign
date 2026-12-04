import ODSignCore
import SwiftUI
import UIKit

// Controles do Material Design 3: campo contornado, caixas do código de verificação, interruptor, caixa de seleção,
// opção (radio), chips de filtro, botões segmentados e a barra de navegação de baixo.

// MARK: - Campo contornado (56 pt, raio 4, rótulo flutuante, contorno 1 pt → 2 pt na primária no foco)

private struct FieldContainerKey: EnvironmentKey {
    static let defaultValue: Color = Theme.surfaceContainerLowest
}

extension EnvironmentValues {
    /// Cor do que fica atrás dos campos: o rótulo flutuante corta o contorno com ela.
    var fieldContainer: Color {
        get { self[FieldContainerKey.self] }
        set { self[FieldContainerKey.self] = newValue }
    }
}

struct OutlinedTextField: View {
    let label: String
    @Binding var text: String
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
    @Environment(\.fieldContainer) private var container
    @Environment(\.isEnabled) private var isEnabled

    init(_ label: String, text: Binding<String>, supporting: String? = nil, error: String? = nil, secure: Bool = false, keyboard: UIKeyboardType = .default, content: UITextContentType? = nil, capitalization: TextInputAutocapitalization = .sentences, lines: ClosedRange<Int>? = nil, identifier: String? = nil) {
        self.label = label
        _text = text
        self.supporting = supporting
        self.error = error
        self.secure = secure
        self.keyboard = keyboard
        self.content = content
        self.capitalization = capitalization
        self.lines = lines
        self.identifier = identifier
    }

    private var floated: Bool { focused || !text.isEmpty }

    private var outlineColor: Color {
        if !isEnabled { return Theme.disabledContent }
        if error != nil { return Theme.error }
        return focused ? Theme.primary : Theme.outline
    }

    private var labelColor: Color {
        if !isEnabled { return Theme.disabledContent }
        if error != nil { return Theme.error }
        return focused ? Theme.primary : Theme.onSurfaceVariant
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            HStack(alignment: lines == nil ? .center : .top, spacing: 4) {
                input
                    .frame(maxWidth: .infinity, alignment: .leading)
                if secure {
                    IconButton("Eye", label: revealed ? "Esconder a senha" : "Mostrar a senha", tint: revealed ? Theme.primary : nil, target: 40) {
                        revealed.toggle()
                    }
                    .padding(.vertical, lines == nil ? 0 : -8)
                } else if error != nil {
                    Icon("CircleAlert", size: 24)
                        .foregroundStyle(Theme.error)
                        .padding(.trailing, 8)
                }
            }
            .padding(.leading, 16)
            .padding(.trailing, secure || error != nil ? 4 : 16)
            .padding(.vertical, lines == nil ? 0 : 16)
            .frame(minHeight: Theme.fieldHeight)
            .background(RoundedRectangle(cornerRadius: Theme.Shape.extraSmall).fill(container))
            .overlay(
                RoundedRectangle(cornerRadius: Theme.Shape.extraSmall)
                    .strokeBorder(outlineColor, lineWidth: focused || error != nil ? 2 : 1)
            )
            .overlay(alignment: .topLeading) { floatingLabel }
            .contentShape(Rectangle())
            .onTapGesture { focused = true }
            .animation(Theme.motionStandard, value: floated)
            .animation(Theme.motionStandard, value: focused)
            if let message = error ?? supporting {
                Text(message)
                    .textStyle(.bodySmall)
                    .foregroundStyle(error != nil ? Theme.error : Theme.onSurfaceVariant)
                    .fixedSize(horizontal: false, vertical: true)
                    .padding(.horizontal, 16)
                    .accessibilityHidden(true)
            }
        }
    }

    @ViewBuilder
    private var input: some View {
        Group {
            if secure && !revealed {
                SecureField("", text: $text)
            } else if let lines {
                TextField("", text: $text, axis: .vertical)
                    .lineLimit(lines)
                    .keyboardType(keyboard)
                    .textInputAutocapitalization(capitalization)
            } else {
                TextField("", text: $text)
                    .keyboardType(keyboard)
                    .textInputAutocapitalization(capitalization)
            }
        }
        .textContentType(content)
        .autocorrectionDisabled(secure || keyboard == .emailAddress || content == .oneTimeCode)
        .focused($focused)
        .textStyle(.bodyLarge)
        .foregroundStyle(isEnabled ? Theme.onSurface : Theme.disabledContent)
        .tint(Theme.primary)
        .accessibilityLabel(label)
        .accessibilityHint(error ?? supporting ?? "")
        .accessibilityIdentifier(identifier ?? label)
    }

    /// O rótulo dentro do campo vira o rótulo pequeno (body-small) sobre o contorno, com o fundo do que está atrás
    /// cortando a linha.
    private var floatingLabel: some View {
        Text(label)
            .textStyle(.bodyLarge)
            .foregroundStyle(labelColor)
            .lineLimit(1)
            .padding(.horizontal, 4)
            .background(container.opacity(floated ? 1 : 0))
            .scaleEffect(floated ? 0.75 : 1, anchor: .leading)
            .frame(height: Theme.fieldHeight, alignment: .leading)
            .offset(x: 12, y: floated ? -Theme.fieldHeight / 2 : 0)
            .allowsHitTesting(false)
            .accessibilityHidden(true)
    }
}

// MARK: - Caixas do código de verificação (48 × 56, raio 8, dígito 24/32, foco 2 pt na primária)

/// Seis caixas do código num campo só: o teclado numérico, o preenchimento automático do código do SMS
/// (`.oneTimeCode`) e o Colar entram no campo invisível por baixo, que fica só com os dígitos.
struct VerificationCodeField: View {
    @Binding var code: String
    var length = 6
    var error: String?
    var identifier: String?
    var autofocus = true

    @FocusState private var focused: Bool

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
                    .frame(maxWidth: .infinity, minHeight: 56)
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
                    .textStyle(.bodySmall)
                    .foregroundStyle(Theme.error)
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
        let color: Color = error != nil ? Theme.error : (active ? Theme.primary : Theme.outline)
        return ZStack {
            RoundedRectangle(cornerRadius: Theme.Shape.small)
                .fill(Theme.surfaceContainerLowest)
            RoundedRectangle(cornerRadius: Theme.Shape.small)
                .strokeBorder(color, lineWidth: active || error != nil ? 2 : 1)
            if digit.isEmpty && active {
                Rectangle()
                    .fill(Theme.primary)
                    .frame(width: 2, height: 24)
            } else {
                Text(digit)
                    .textStyle(.headlineSmall)
                    .foregroundStyle(Theme.onSurface)
            }
        }
        .frame(minWidth: 36, maxWidth: 48)
        .frame(height: 56)
        .animation(Theme.motionStandard, value: active)
    }
}

// MARK: - Interruptor do M3 (trilho 52 × 32; bolinha de 16 desligado e de 24 ligado, com o check)

struct M3SwitchStyle: ToggleStyle {
    @Environment(\.isEnabled) private var isEnabled

    func makeBody(configuration: Configuration) -> some View {
        HStack(spacing: 16) {
            configuration.label
                .frame(maxWidth: .infinity, alignment: .leading)
            SwitchTrack(isOn: configuration.isOn, enabled: isEnabled)
        }
        .contentShape(Rectangle())
        .onTapGesture {
            guard isEnabled else { return }
            withAnimation(Theme.motionStandard) { configuration.isOn.toggle() }
        }
        .accessibilityRepresentation {
            Toggle(isOn: configuration.$isOn) { configuration.label }
        }
    }
}

extension ToggleStyle where Self == M3SwitchStyle {
    static var m3: M3SwitchStyle { M3SwitchStyle() }
}

struct SwitchTrack: View {
    let isOn: Bool
    var enabled = true

    var body: some View {
        ZStack(alignment: isOn ? .trailing : .leading) {
            Capsule()
                .fill(isOn ? Theme.primary : Theme.surfaceContainerHighest)
                .overlay(Capsule().strokeBorder(isOn ? Color.clear : Theme.outline, lineWidth: 2))
            Circle()
                .fill(isOn ? Theme.onPrimary : Theme.outline)
                .frame(width: isOn ? 24 : 16, height: isOn ? 24 : 16)
                .overlay {
                    if isOn {
                        Icon("Check", size: 16)
                            .foregroundStyle(Theme.onPrimaryContainer)
                    }
                }
                .padding(.horizontal, isOn ? 4 : 8)
        }
        .frame(width: 52, height: 32)
        .opacity(enabled ? 1 : 0.38)
        .accessibilityHidden(true)
    }
}

// MARK: - Caixa de seleção e opção (radio) do M3

/// Caixa de 18 com raio 2 e borda de 2 em on-surface-variant; marcada, preenchida na primária com o check.
struct CheckboxMark: View {
    let isOn: Bool

    var body: some View {
        RoundedRectangle(cornerRadius: 2)
            .strokeBorder(isOn ? Theme.primary : Theme.onSurfaceVariant, lineWidth: 2)
            .background(RoundedRectangle(cornerRadius: 2).fill(isOn ? Theme.primary : Color.clear))
            .overlay {
                if isOn {
                    Icon("Check", size: 16)
                        .foregroundStyle(Theme.onPrimary)
                }
            }
            .frame(width: 18, height: 18)
            .frame(width: 40, height: 40)
            .accessibilityHidden(true)
    }
}

/// Opção de 20: anel de 2 e, escolhida, o miolo de 10 na primária.
struct RadioMark: View {
    let selected: Bool
    var enabled = true

    var body: some View {
        let color = enabled ? (selected ? Theme.primary : Theme.onSurfaceVariant) : Theme.disabledContent
        Circle()
            .strokeBorder(color, lineWidth: 2)
            .overlay {
                if selected {
                    Circle().fill(color).frame(width: 10, height: 10)
                }
            }
            .frame(width: 20, height: 20)
            .frame(width: 40, height: 40)
            .accessibilityHidden(true)
    }
}

// MARK: - Chips de filtro (32 pt, raio 8; escolhido em primary-container com o check)

struct FilterChip: View {
    let title: String
    let selected: Bool
    var count: Int?
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 8) {
                if selected {
                    Icon("Check", size: 18)
                }
                Text(title)
                    .textStyle(.labelLarge)
                    .lineLimit(1)
                if let count, count > 0 {
                    Text(Formatting.badge(count) ?? "")
                        .monospacedDigit()
                        .textStyle(.labelSmall)
                        .foregroundStyle(Theme.onError)
                        .padding(.horizontal, 5)
                        .frame(minWidth: 16, minHeight: 16)
                        .background(Capsule().fill(Theme.error))
                }
            }
            .foregroundStyle(selected ? Theme.onPrimaryContainer : Theme.onSurfaceVariant)
            .padding(.leading, selected ? 8 : 16)
            .padding(.trailing, 16)
            .frame(height: 32)
            .background(RoundedRectangle(cornerRadius: Theme.Shape.small).fill(selected ? Theme.primaryContainer : Theme.surfaceContainerLowest))
            .overlay(RoundedRectangle(cornerRadius: Theme.Shape.small).strokeBorder(selected ? Color.clear : Theme.outlineVariant, lineWidth: 1))
            .frame(minHeight: Theme.touchTarget)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(selected ? .isSelected : [])
        .accessibilityLabel(count.map { $0 > 0 ? "\(title), \($0)" : title } ?? title)
    }
}

/// Faixa rolável de chips de filtro (filtros das listas e filas do Atendimento).
struct ChipPicker<Option: Hashable & Identifiable>: View {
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
            HStack(spacing: 8) {
                ForEach(options) { option in
                    FilterChip(title: label(option), selected: option == selection, count: count(option)) {
                        withAnimation(Theme.motionStandard) { selection = option }
                    }
                }
            }
            .padding(.horizontal, Theme.margin)
        }
    }
}

// MARK: - Botões segmentados (40 pt, contorno, escolhido em primary-container com o check)

struct SegmentedButtons<Option: Hashable>: View {
    let options: [Option]
    @Binding var selection: Option
    let label: (Option) -> String

    init(options: [Option], selection: Binding<Option>, label: @escaping (Option) -> String) {
        self.options = options
        _selection = selection
        self.label = label
    }

    var body: some View {
        HStack(spacing: 0) {
            ForEach(Array(options.enumerated()), id: \.offset) { index, option in
                let selected = option == selection
                Button {
                    withAnimation(Theme.motionStandard) { selection = option }
                } label: {
                    HStack(spacing: 8) {
                        if selected {
                            Icon("Check", size: 18)
                        }
                        Text(label(option))
                            .textStyle(.labelLarge)
                            .lineLimit(1)
                            .minimumScaleFactor(0.8)
                    }
                    .foregroundStyle(selected ? Theme.onPrimaryContainer : Theme.onSurface)
                    .padding(.horizontal, 12)
                    .frame(maxWidth: .infinity, minHeight: Theme.buttonHeight)
                    .background(selected ? Theme.primaryContainer : Color.clear)
                    .overlay(alignment: .trailing) {
                        if index < options.count - 1 {
                            Rectangle().fill(Theme.outline).frame(width: 1)
                        }
                    }
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityAddTraits(selected ? .isSelected : [])
            }
        }
        .clipShape(Capsule())
        .overlay(Capsule().strokeBorder(Theme.outline, lineWidth: 1))
        .padding(.vertical, (Theme.touchTarget - Theme.buttonHeight) / 2)
    }
}

// MARK: - Barra de navegação de baixo (80 pt, indicador em pílula de 64 × 32 no primary-container)

struct NavigationBarItem: Identifiable {
    let id: AppTab
    let title: String
    let icon: String
    var badge = 0
    let identifier: String
}

struct BottomNavigationBar: View {
    let items: [NavigationBarItem]
    let selected: AppTab
    let select: (AppTab) -> Void

    var body: some View {
        HStack(spacing: 8) {
            ForEach(items) { item in
                let isSelected = item.id == selected
                Button {
                    select(item.id)
                } label: {
                    VStack(spacing: 4) {
                        ZStack {
                            Capsule()
                                .fill(isSelected ? Theme.primaryContainer : Color.clear)
                                .frame(width: 64, height: 32)
                            Icon(item.icon, size: 24)
                                .foregroundStyle(isSelected ? Theme.onPrimaryContainer : Theme.onSurfaceVariant)
                        }
                        .overlay(alignment: .topTrailing) {
                            if item.badge > 0 {
                                Text(Formatting.badge(item.badge) ?? "")
                                    .monospacedDigit()
                                    .textStyle(.labelSmall)
                                    .foregroundStyle(Theme.onError)
                                    .padding(.horizontal, 4)
                                    .frame(minWidth: 16, minHeight: 16)
                                    .background(Capsule().fill(Theme.error))
                                    .offset(x: -8, y: 0)
                            }
                        }
                        Text(item.title)
                            .textStyle(.labelMedium)
                            .foregroundStyle(isSelected ? Theme.onSurface : Theme.onSurfaceVariant)
                            .lineLimit(1)
                            .minimumScaleFactor(0.8)
                    }
                    .frame(maxWidth: .infinity, minHeight: 64)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityElement(children: .ignore)
                .accessibilityLabel(item.title)
                .accessibilityValue(item.badge > 0 ? "\(item.badge) novas" : "")
                .accessibilityAddTraits(isSelected ? [.isButton, .isSelected] : .isButton)
                .accessibilityIdentifier(item.identifier)
            }
        }
        .padding(.horizontal, 8)
        .padding(.top, 12)
        .padding(.bottom, 4)
        .frame(minHeight: Theme.navigationBarHeight, alignment: .top)
        .animation(Theme.motionStandard, value: selected)
        .dynamicTypeSize(...DynamicTypeSize.xxLarge)
        .background(Theme.surfaceContainer.ignoresSafeArea(edges: .bottom))
    }
}
