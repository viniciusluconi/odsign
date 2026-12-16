import ODSignCore
import SwiftUI

// Botões do app no desenho do web (`UiButton`): pílula de 40 preenchida no primary, tonal no contêiner do primary,
// contornada em outline-control e de texto; os botões de ícone de 40 (48 de toque) do cabeçalho e das barras.

/// Peso do botão em pílula.
enum PillKind {
    /// A ação principal: o primary cheio.
    case filled
    /// Ação de apoio em destaque: o contêiner do primary.
    case tonal
    /// Ação de apoio: o contorno em outline-control.
    case outlined
    /// Ação discreta: só o texto no primary.
    case text
    /// Ação que apaga ou anula: o vermelho cheio.
    case danger
    /// Ação que apaga ou anula, discreta: o texto no vermelho.
    case dangerText
}

struct PillButtonStyle: ButtonStyle {
    var kind: PillKind = .filled
    var fullWidth = false
    var compact = false
    @Environment(\.isEnabled) private var isEnabled

    init(kind: PillKind = .filled, fullWidth: Bool = false, compact: Bool = false) {
        self.kind = kind
        self.fullWidth = fullWidth
        self.compact = compact
    }

    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .font(compact ? .subheadline.weight(.medium) : .callout.weight(.medium))
            .lineLimit(2)
            .multilineTextAlignment(.center)
            .foregroundStyle(foreground)
            .padding(.horizontal, horizontalPadding)
            .padding(.vertical, 6)
            .frame(minHeight: compact ? 32 : 40)
            .frame(maxWidth: fullWidth ? .infinity : nil)
            .background(Capsule().fill(background))
            .overlay(Capsule().strokeBorder(kind == .outlined ? Theme.outlineControl : Color.clear, lineWidth: 1))
            .overlay(Capsule().fill(foreground.opacity(configuration.isPressed ? 0.12 : 0)))
            .contentShape(Capsule())
            .opacity(isEnabled ? 1 : 0.38)
            .animation(.easeOut(duration: 0.12), value: configuration.isPressed)
    }

    private var horizontalPadding: CGFloat {
        switch kind {
        case .text, .dangerText: return 12
        default: return compact ? 16 : 24
        }
    }

    private var background: Color {
        switch kind {
        case .filled: return Theme.primary
        case .tonal: return Theme.primaryContainer
        case .danger: return Theme.danger
        case .outlined, .text, .dangerText: return Color.clear
        }
    }

    private var foreground: Color {
        switch kind {
        case .filled: return Theme.onPrimary
        case .tonal: return Theme.onPrimaryContainer
        case .danger: return Theme.onDanger
        case .outlined, .text: return Theme.accent
        case .dangerText: return Theme.danger
        }
    }
}

extension View {
    /// Botão em pílula: `.pill(.filled, fullWidth: true)`.
    func pill(_ kind: PillKind = .filled, fullWidth: Bool = false, compact: Bool = false) -> some View {
        buttonStyle(PillButtonStyle(kind: kind, fullWidth: fullWidth, compact: compact))
    }
}

/// Rótulo dos botões: o ícone (opcional) e o texto; carregando, o indicador no lugar, sem mudar a largura.
struct ButtonLabel: View {
    let title: String
    var symbol: String?
    var loading = false

    init(_ title: String, symbol: String? = nil, loading: Bool = false) {
        self.title = title
        self.symbol = symbol
        self.loading = loading
    }

    var body: some View {
        ZStack {
            HStack(spacing: 8) {
                if let symbol {
                    SymbolImage(symbol)
                }
                Text(title)
            }
            .opacity(loading ? 0 : 1)
            if loading {
                ProgressView()
                    .tint(Color.primary)
            }
        }
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(title)
        .accessibilityValue(loading ? "Carregando" : "")
    }
}

/// Botão de ícone de 40 (48 de toque), com o ícone de 24 em on-surface-variant e o número opcional (o sino).
struct IconButton: View {
    let symbol: String
    let label: String
    var identifier: String?
    var badge: Int = 0
    var tint: Color = Theme.onSurfaceVariant
    let action: () -> Void

    init(_ symbol: String, label: String, identifier: String? = nil, badge: Int = 0, tint: Color = Theme.onSurfaceVariant, action: @escaping () -> Void) {
        self.symbol = symbol
        self.label = label
        self.identifier = identifier
        self.badge = badge
        self.tint = tint
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            Image(systemName: symbol)
                .font(.system(size: 20, weight: .regular))
                .foregroundStyle(tint)
                .frame(width: 40, height: 40)
                .overlay(alignment: .topTrailing) {
                    if let text = Formatting.badge(badge) {
                        Text(text)
                            .font(.caption2.weight(.semibold))
                            .monospacedDigit()
                            .foregroundStyle(Theme.onDanger)
                            .padding(.horizontal, 4)
                            .frame(minWidth: 16, minHeight: 16)
                            .background(Capsule().fill(Theme.danger))
                            .offset(x: -2, y: 4)
                    }
                }
                .frame(width: 48, height: 48)
                .contentShape(Rectangle())
        }
        .buttonStyle(IconButtonStyle())
        .accessibilityLabel(badge > 0 ? "\(label), \(badge) \(badge == 1 ? "nova" : "novas")" : label)
        .accessibilityIdentifier(identifier ?? label)
    }
}

/// O círculo de 40 que escurece de leve ao tocar (a camada de estado do M3).
struct IconButtonStyle: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .background(
                Circle()
                    .fill(Theme.onSurface.opacity(configuration.isPressed ? 0.1 : 0))
                    .frame(width: 40, height: 40)
            )
            .animation(.easeOut(duration: 0.12), value: configuration.isPressed)
    }
}

/// Toque que encolhe de leve, nos cartões de destaque e na área de envio.
struct PressableStyle: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .scaleEffect(configuration.isPressed ? 0.98 : 1)
            .opacity(configuration.isPressed ? 0.88 : 1)
            .animation(.snappy(duration: 0.18), value: configuration.isPressed)
    }
}

/// Toque das linhas desenhadas pelo app (listas em cartão, gaveta): a camada de estado por trás enquanto pressiona.
struct RowButtonStyle: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .background(Theme.onSurface.opacity(configuration.isPressed ? 0.08 : 0))
            .animation(.easeOut(duration: 0.12), value: configuration.isPressed)
    }
}
