import ODSignCore
import SwiftUI
import UIKit

// Componentes do Material Design 3 desenhados aqui (o SwiftUI não tem uma biblioteca M3): botões, botões de ícone,
// cartões, itens de lista, selos, indicadores de progresso, avatar, estados vazios, avisos, aviso rápido (snackbar) e
// janela (diálogo). Campos, caixas do código, seleção, chips e a barra de navegação ficam em Controls.swift.

// MARK: - Botões (pílula de 40 pt, alvo de toque de 48, rótulo label-large)

enum M3ButtonKind {
    /// Preenchido na primária: a ação principal da tela.
    case filled
    /// Tonal (primary-container): ação de destaque que não é a principal.
    case tonal
    /// Contornado: ação secundária.
    case outlined
    /// Texto: ações de menor peso (Reenviar código, Cancelar, Ver todos).
    case text
}

struct M3ButtonStyle: ButtonStyle {
    var kind: M3ButtonKind = .filled
    var destructive = false
    var fullWidth = false
    @Environment(\.isEnabled) private var isEnabled

    private var content: Color {
        guard isEnabled else { return Theme.disabledContent }
        switch kind {
        case .filled: return destructive ? Theme.onError : Theme.onPrimary
        case .tonal: return destructive ? Theme.onErrorContainer : Theme.onPrimaryContainer
        case .outlined, .text: return destructive ? Theme.error : Theme.primary
        }
    }

    private var container: Color {
        switch kind {
        case .filled: return isEnabled ? (destructive ? Theme.error : Theme.primary) : Theme.disabledContainer
        case .tonal: return isEnabled ? (destructive ? Theme.errorContainer : Theme.primaryContainer) : Theme.disabledContainer
        case .outlined, .text: return .clear
        }
    }

    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .textStyle(.labelLarge)
            .multilineTextAlignment(.center)
            .foregroundStyle(content)
            .padding(.horizontal, kind == .text ? 12 : 24)
            .padding(.vertical, 10)
            .frame(maxWidth: fullWidth ? .infinity : nil, minHeight: Theme.buttonHeight)
            .background(Capsule().fill(container))
            .overlay {
                if kind == .outlined {
                    Capsule().strokeBorder(isEnabled ? Theme.outlineVariant : Theme.disabledContainer, lineWidth: 1)
                }
            }
            .overlay(Capsule().fill(content.opacity(configuration.isPressed ? Theme.statePressed : 0)))
            .padding(.vertical, (Theme.touchTarget - Theme.buttonHeight) / 2)
            .contentShape(Rectangle())
            .animation(Theme.motionStandard, value: configuration.isPressed)
    }
}

extension ButtonStyle where Self == M3ButtonStyle {
    /// Botão do M3: `.buttonStyle(.m3(.filled, fullWidth: true))`.
    static func m3(_ kind: M3ButtonKind, fullWidth: Bool = false, destructive: Bool = false) -> M3ButtonStyle {
        M3ButtonStyle(kind: kind, destructive: destructive, fullWidth: fullWidth)
    }
}

/// Rótulo dos botões: o ícone de 18 à esquerda (opcional) e o texto; carregando, o indicador circular no lugar.
struct ButtonLabel: View {
    let title: String
    var icon: String?
    var loading = false

    init(_ title: String, icon: String? = nil, loading: Bool = false) {
        self.title = title
        self.icon = icon
        self.loading = loading
    }

    var body: some View {
        ZStack {
            HStack(spacing: 8) {
                if let icon {
                    Icon(icon, size: 18)
                }
                Text(title)
            }
            .opacity(loading ? 0 : 1)
            if loading {
                CircularProgress(size: 20, lineWidth: 2.5, color: nil)
            }
        }
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(title)
        .accessibilityValue(loading ? "Carregando" : "")
    }
}

// MARK: - Botão de ícone (40 × 40 redondo, ícone de 24 em on-surface-variant, alvo de 48)

struct IconButtonStyle: ButtonStyle {
    enum Kind { case standard, filled, tonal, outlined }

    var kind: Kind = .standard
    var tint: Color?
    var target: CGFloat = Theme.touchTarget
    @Environment(\.isEnabled) private var isEnabled

    private var content: Color {
        guard isEnabled else { return Theme.disabledContent }
        switch kind {
        case .standard, .outlined: return tint ?? Theme.onSurfaceVariant
        case .filled: return Theme.onPrimary
        case .tonal: return Theme.onPrimaryContainer
        }
    }

    private var container: Color {
        switch kind {
        case .standard, .outlined: return .clear
        case .filled: return isEnabled ? Theme.primary : Theme.disabledContainer
        case .tonal: return isEnabled ? Theme.primaryContainer : Theme.disabledContainer
        }
    }

    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .foregroundStyle(content)
            .frame(width: 40, height: 40)
            .background(Circle().fill(container))
            .overlay {
                if kind == .outlined {
                    Circle().strokeBorder(Theme.outlineVariant, lineWidth: 1)
                }
            }
            .overlay(Circle().fill(content.opacity(configuration.isPressed ? Theme.statePressed : 0)))
            .frame(width: max(40, target), height: max(40, target))
            .contentShape(Rectangle())
            .animation(Theme.motionStandard, value: configuration.isPressed)
    }
}

struct IconButton: View {
    let icon: String
    let label: String
    var kind: IconButtonStyle.Kind = .standard
    var tint: Color?
    var target: CGFloat = Theme.touchTarget
    let action: () -> Void

    init(_ icon: String, label: String, kind: IconButtonStyle.Kind = .standard, tint: Color? = nil, target: CGFloat = Theme.touchTarget, action: @escaping () -> Void) {
        self.icon = icon
        self.label = label
        self.kind = kind
        self.tint = tint
        self.target = target
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            Icon(icon, size: 24)
        }
        .buttonStyle(IconButtonStyle(kind: kind, tint: tint, target: target))
        .accessibilityLabel(label)
    }
}

// MARK: - Linhas tocáveis (camada de estado do M3, sem raio, como as linhas do Firebase)

struct ListRowButtonStyle: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .contentShape(Rectangle())
            .background(Theme.onSurface.opacity(configuration.isPressed ? Theme.statePressed : 0))
            .animation(Theme.motionStandard, value: configuration.isPressed)
    }
}

extension ButtonStyle where Self == ListRowButtonStyle {
    static var listRow: ListRowButtonStyle { ListRowButtonStyle() }
}

// MARK: - Cartões (raio 12, branco, elevação 1, sem borda)

enum CardStyle {
    /// Cartão elevado (o do Firebase): branco com a elevação 1.
    case elevated
    /// Cartão preenchido (surface-container-high), sem sombra: blocos de destaque neutros.
    case filled
    /// Cartão contornado (outline-variant), sem sombra.
    case outlined
    /// Cartão tonal (primary-container), sem sombra.
    case tonal
}

struct CardModifier: ViewModifier {
    var padding: CGFloat = 16
    var style: CardStyle = .elevated

    func body(content: Content) -> some View {
        let shape = RoundedRectangle(cornerRadius: Theme.Shape.medium)
        content
            .padding(padding)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background {
                switch style {
                case .elevated: ElevatedBackground(shape: shape, fill: Theme.surfaceContainerLowest, elevation: .level1)
                case .filled: shape.fill(Theme.surfaceContainerHigh)
                case .outlined: shape.fill(Theme.surfaceContainerLowest).overlay(shape.strokeBorder(Theme.outlineVariant, lineWidth: 1))
                case .tonal: shape.fill(Theme.primaryContainer)
                }
            }
    }
}

extension View {
    /// Cartão do M3: `.m3Card()` (elevado, 16 de respiro) ou `.m3Card(padding: 0)` para listas dentro do cartão.
    func m3Card(padding: CGFloat = 16, style: CardStyle = .elevated) -> some View {
        modifier(CardModifier(padding: padding, style: style))
    }
}

/// Rótulo acima de um cartão (title-small em on-surface-variant, como no Firebase), com uma ação de texto opcional.
struct SectionHeader: View {
    let text: String
    var trailing: String?
    var action: (() -> Void)?

    init(_ text: String, trailing: String? = nil, action: (() -> Void)? = nil) {
        self.text = text
        self.trailing = trailing
        self.action = action
    }

    var body: some View {
        HStack(alignment: .center) {
            Text(text)
                .textStyle(.titleSmall)
                .foregroundStyle(Theme.onSurfaceVariant)
                .accessibilityAddTraits(.isHeader)
            Spacer(minLength: 8)
            if let trailing, let action {
                Button(trailing, action: action)
                    .buttonStyle(.m3(.text))
                    .padding(.vertical, -(Theme.touchTarget - 20) / 2)
            }
        }
        .padding(.horizontal, 4)
        .frame(minHeight: 24)
    }
}

/// Divisória de 1 pt em outline-variant (com o recuo do texto dos itens de lista, quando pedido).
struct ListDivider: View {
    var inset: CGFloat = 0

    var body: some View {
        Rectangle()
            .fill(Theme.outlineVariant)
            .frame(height: 1)
            .padding(.leading, inset)
    }
}

// MARK: - Item de lista (56 pt com uma linha, 72 com duas)

struct ListItem<Leading: View, Trailing: View>: View {
    let headline: String
    var supporting: String?
    var headlineColor: Color
    var supportingLines: Int?
    let leading: Leading
    let trailing: Trailing

    init(_ headline: String, supporting: String? = nil, headlineColor: Color = Theme.onSurface, supportingLines: Int? = 2, @ViewBuilder leading: () -> Leading, @ViewBuilder trailing: () -> Trailing) {
        self.headline = headline
        self.supporting = supporting
        self.headlineColor = headlineColor
        self.supportingLines = supportingLines
        self.leading = leading()
        self.trailing = trailing()
    }

    var body: some View {
        HStack(spacing: 16) {
            leading
            VStack(alignment: .leading, spacing: 0) {
                Text(headline)
                    .textStyle(.bodyLarge)
                    .foregroundStyle(headlineColor)
                    .multilineTextAlignment(.leading)
                if let supporting, !supporting.isEmpty {
                    Text(supporting)
                        .textStyle(.bodyMedium)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .multilineTextAlignment(.leading)
                        .lineLimit(supportingLines)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            trailing
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 8)
        .frame(minHeight: supporting?.isEmpty == false ? 72 : 56)
        .contentShape(Rectangle())
    }
}

extension ListItem where Leading == ListItemIcon?, Trailing == EmptyView {
    init(_ headline: String, supporting: String? = nil, icon: String? = nil, iconTint: Color = Theme.onSurfaceVariant, headlineColor: Color = Theme.onSurface) {
        self.init(headline, supporting: supporting, headlineColor: headlineColor, leading: { icon.map { ListItemIcon(name: $0, tint: iconTint) } }, trailing: { EmptyView() })
    }
}

extension ListItem where Leading == ListItemIcon? {
    init(_ headline: String, supporting: String? = nil, icon: String? = nil, iconTint: Color = Theme.onSurfaceVariant, headlineColor: Color = Theme.onSurface, @ViewBuilder trailing: () -> Trailing) {
        self.init(headline, supporting: supporting, headlineColor: headlineColor, leading: { icon.map { ListItemIcon(name: $0, tint: iconTint) } }, trailing: trailing)
    }
}

/// Ícone de 24 à esquerda do item de lista.
struct ListItemIcon: View {
    let name: String
    var tint: Color = Theme.onSurfaceVariant

    var body: some View {
        Icon(name, size: 24)
            .foregroundStyle(tint)
    }
}

/// Seta do fim das linhas que abrem outra tela.
struct ListChevron: View {
    var body: some View {
        Icon("ChevronRight", size: 24)
            .foregroundStyle(Theme.onSurfaceVariant)
    }
}

// MARK: - Selos (24 pt em pílula, label-medium, fundo claro na cor da situação)

struct ToneBadge: View {
    let text: String
    let tone: Tone
    var icon: String?
    var accessibilityPrefix = "Situação"

    var body: some View {
        let colors = Theme.colors(tone)
        HStack(spacing: 4) {
            if let icon {
                Icon(icon, size: 16)
            }
            Text(text)
                .textStyle(.labelMedium)
                .lineLimit(1)
        }
        .foregroundStyle(colors.foreground)
        .padding(.horizontal, 8)
        .frame(minHeight: 24)
        .background(Capsule().fill(colors.background))
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("\(accessibilityPrefix): \(text)")
    }
}

/// Situação do envelope (Concluído no verde do selo, Rascunho e Anulado em neutro, em curso na primária).
struct StatusPill: View {
    let status: EnvelopeStatus
    var label: String?

    var body: some View {
        ToneBadge(text: label ?? status.label, tone: Self.tone(status))
    }

    static func tone(_ status: EnvelopeStatus) -> Tone {
        switch status {
        case .completed: return .success
        case .created, .voided, .unknown: return .neutral
        case .sent, .delivered, .correct: return .accent
        case .declined: return .danger
        case .expired: return .warning
        }
    }
}

struct RecipientStatusBadge: View {
    let status: RecipientStatus

    var body: some View {
        ToneBadge(text: status.label, tone: status.tone, icon: status.icon)
    }
}

// MARK: - Indicadores de progresso do M3

/// Linear de 4 pt: trilho no primary-container e o indicador na primária (no verde do selo quando completo).
struct LinearProgress: View {
    let value: Double
    var color: Color?

    var body: some View {
        GeometryReader { proxy in
            let ratio = max(0, min(1, value))
            ZStack(alignment: .leading) {
                Capsule().fill(Theme.primaryContainer)
                Capsule().fill(color ?? (ratio >= 1 ? Theme.seal : Theme.primary))
                    .frame(width: ratio * proxy.size.width)
            }
        }
        .frame(height: 4)
        .accessibilityElement()
        .accessibilityLabel("Andamento")
        .accessibilityValue("\(Int((value * 100).rounded())) por cento")
    }
}

/// Circular indeterminado do M3: o arco cresce e encolhe enquanto gira. Sem cor, usa a do texto em volta (dentro dos
/// botões).
struct CircularProgress: View {
    var size: CGFloat = 40
    var lineWidth: CGFloat = 4
    var color: Color? = Theme.primary

    var body: some View {
        TimelineView(.animation) { context in
            let time = context.date.timeIntervalSinceReferenceDate
            let cycle = 1.333
            let phase = time.truncatingRemainder(dividingBy: cycle) / cycle
            let round = (time / cycle).rounded(.down)
            let growing = phase < 0.5
            let arc = 0.1 + 0.65 * (growing ? phase * 2 : (1 - phase) * 2)
            let catchUp = growing ? 0 : (0.75 - arc) * 360
            let spin = time.truncatingRemainder(dividingBy: 1.568) / 1.568 * 360
            let angle = (spin + round * 234 + catchUp).truncatingRemainder(dividingBy: 360)
            Circle()
                .trim(from: 0, to: arc)
                .stroke(color.map { AnyShapeStyle($0) } ?? AnyShapeStyle(.foreground), style: StrokeStyle(lineWidth: lineWidth, lineCap: .round))
                .rotationEffect(.degrees(angle - 90))
                .padding(lineWidth / 2)
        }
        .frame(width: size, height: size)
        .accessibilityElement()
        .accessibilityLabel("Carregando")
    }
}

// MARK: - Avatar (iniciais, cor pelo id como no site)

struct AvatarView: View {
    let name: String
    var colorIndex: Int = 0
    var size: CGFloat = 40

    static let palette: [(Color, Color)] = [
        (Theme.primaryContainer, Theme.primary),
        (Theme.successContainer, Theme.seal),
        (Theme.light, Theme.ink),
        (Theme.outlineVariant, Theme.onSurfaceVariant),
    ]

    var initials: String {
        let parts = name.split(separator: " ").filter { !$0.isEmpty }
        let letters = [parts.first, parts.count > 1 ? parts.last : nil].compactMap { $0?.first }
        return letters.map { String($0).uppercased() }.joined()
    }

    var body: some View {
        let colors = Self.palette[abs(colorIndex) % Self.palette.count]
        Text(initials.isEmpty ? "?" : initials)
            .font(Font.custom(TypeRole.fontName, fixedSize: size * 0.4).weight(.medium))
            .foregroundStyle(colors.1)
            .frame(width: size, height: size)
            .background(Circle().fill(colors.0))
            .accessibilityHidden(true)
    }
}

// MARK: - Estados: vazio, aviso, carregando

/// Estado vazio do Firebase: ícone de 48 em on-surface-variant, título title-medium, texto e a ação.
struct EmptyStateView: View {
    let icon: String
    let title: String
    var message: String?
    var actionTitle: String?
    var action: (() -> Void)?

    var body: some View {
        VStack(spacing: 8) {
            Icon(icon, size: 48)
                .foregroundStyle(Theme.onSurfaceVariant)
                .padding(.bottom, 8)
            Text(title)
                .textStyle(.titleMedium)
                .foregroundStyle(Theme.onSurface)
                .multilineTextAlignment(.center)
            if let message {
                Text(message)
                    .textStyle(.bodyMedium)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .multilineTextAlignment(.center)
            }
            if let actionTitle, let action {
                Button(actionTitle, action: action)
                    .buttonStyle(.m3(.filled))
                    .padding(.top, 8)
            }
        }
        .padding(.horizontal, 24)
        .padding(.vertical, 32)
        .frame(maxWidth: .infinity)
    }
}

/// Aviso (callout do Firebase): fundo claro na cor, raio 8, ícone de 20 na cor, texto body-medium e a ação de texto à
/// direita.
struct NoticeBanner: View {
    let message: String
    var tone: Tone = .danger
    var actionTitle: String?
    var action: (() -> Void)?

    var body: some View {
        let colors = Theme.colors(tone)
        VStack(alignment: .trailing, spacing: 4) {
            HStack(alignment: .top, spacing: 12) {
                Icon(Self.icon(tone), size: 20)
                    .foregroundStyle(colors.foreground)
                Text(message)
                    .textStyle(.bodyMedium)
                    .foregroundStyle(Theme.onSurface)
                    .fixedSize(horizontal: false, vertical: true)
                    .frame(maxWidth: .infinity, alignment: .leading)
            }
            if let actionTitle, let action {
                Button(actionTitle, action: action)
                    .buttonStyle(.m3(.text))
                    .padding(.vertical, -4)
            }
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .background(RoundedRectangle(cornerRadius: Theme.Shape.small).fill(colors.background))
    }

    static func icon(_ tone: Tone) -> String {
        switch tone {
        case .danger: return "CircleAlert"
        case .warning: return "TriangleAlert"
        case .success: return "CircleCheck"
        default: return "Info"
        }
    }
}

struct LoadingView: View {
    var text = "Carregando…"

    var body: some View {
        VStack(spacing: 16) {
            CircularProgress()
            Text(text)
                .textStyle(.bodyMedium)
                .foregroundStyle(Theme.onSurfaceVariant)
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
    }
}

// MARK: - Aviso rápido (snackbar do M3: inverso, raio 4, 48 pt, embaixo)

struct ToastView: View {
    let toast: Toast

    var body: some View {
        Text(toast.message)
            .textStyle(.bodyMedium)
            .foregroundStyle(Theme.inverseOnSurface)
            .fixedSize(horizontal: false, vertical: true)
            .frame(maxWidth: .infinity, alignment: .leading)
            .padding(.horizontal, 16)
            .padding(.vertical, 14)
            .frame(minHeight: 48)
            .elevated(RoundedRectangle(cornerRadius: Theme.Shape.extraSmall), .level3, fill: Theme.inverseSurface)
            .padding(.horizontal, 16)
            .accessibilityElement(children: .combine)
            .accessibilityLabel(toast.isError ? "Erro: \(toast.message)" : toast.message)
    }
}

struct ToastModifier: ViewModifier {
    @Binding var toast: Toast?
    /// Distância do pé (acima da barra de navegação, quando há uma).
    var bottomInset: CGFloat = 16

    func body(content: Content) -> some View {
        content.overlay(alignment: .bottom) {
            if let toast {
                ToastView(toast: toast)
                    .padding(.bottom, bottomInset)
                    .transition(.move(edge: .bottom).combined(with: .opacity))
                    .onTapGesture { self.toast = nil }
                    .task(id: toast.id) {
                        UIAccessibility.post(notification: .announcement, argument: toast.message)
                        try? await Task.sleep(nanoseconds: 4_000_000_000)
                        if self.toast?.id == toast.id {
                            withAnimation(Theme.motionExit) { self.toast = nil }
                        }
                    }
            }
        }
        .animation(Theme.motionEmphasized, value: toast)
    }
}

extension View {
    func toast(_ toast: Binding<Toast?>, bottomInset: CGFloat = 16) -> some View {
        modifier(ToastModifier(toast: toast, bottomInset: bottomInset))
    }
}

// MARK: - Janela (diálogo do M3: raio 28, branco, elevação 3, título 24/32, ações à direita)

/// Pedido de confirmação mostrado na janela do M3 (no lugar dos alertas e das folhas de ação do iOS).
struct DialogRequest: Identifiable {
    let id = UUID()
    let title: String
    var message: String?
    var icon: String?
    let confirmTitle: String
    var destructive = false
    var cancelTitle: String? = "Cancelar"
    let action: () -> Void

    init(title: String, message: String? = nil, icon: String? = nil, confirmTitle: String, destructive: Bool = false, cancelTitle: String? = "Cancelar", action: @escaping () -> Void) {
        self.title = title
        self.message = message
        self.icon = icon
        self.confirmTitle = confirmTitle
        self.destructive = destructive
        self.cancelTitle = cancelTitle
        self.action = action
    }
}

struct DialogCard: View {
    let request: DialogRequest
    let finish: (Bool) -> Void

    var body: some View {
        VStack(alignment: request.icon == nil ? .leading : .center, spacing: 16) {
            if let icon = request.icon {
                Icon(icon, size: 24)
                    .foregroundStyle(request.destructive ? Theme.error : Theme.onSurfaceVariant)
            }
            Text(request.title)
                .textStyle(.headlineSmall)
                .foregroundStyle(Theme.onSurface)
                .multilineTextAlignment(request.icon == nil ? .leading : .center)
                .fixedSize(horizontal: false, vertical: true)
                .accessibilityAddTraits(.isHeader)
            if let message = request.message {
                Text(message)
                    .textStyle(.bodyMedium)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .fixedSize(horizontal: false, vertical: true)
                    .frame(maxWidth: .infinity, alignment: .leading)
            }
            HStack(spacing: 8) {
                Spacer(minLength: 0)
                if let cancel = request.cancelTitle {
                    Button(cancel) { finish(false) }
                        .buttonStyle(.m3(.text))
                        .accessibilityIdentifier("dialog-cancel")
                }
                Button(request.confirmTitle) { finish(true) }
                    .buttonStyle(.m3(.filled, destructive: request.destructive))
                    .accessibilityIdentifier("dialog-confirm")
            }
            .padding(.top, 8)
            .padding(.bottom, -4)
        }
        .padding(24)
        .frame(minWidth: 280, maxWidth: 560)
        .elevated(RoundedRectangle(cornerRadius: Theme.Shape.extraLarge), .level3)
        .padding(.horizontal, 24)
        .accessibilityElement(children: .contain)
        .accessibilityAddTraits(.isModal)
    }
}

struct DialogHost: ViewModifier {
    @Binding var request: DialogRequest?

    func body(content: Content) -> some View {
        content.overlay {
            ZStack {
                if let request {
                    Theme.scrim
                        .ignoresSafeArea()
                        .onTapGesture { self.request = nil }
                        .accessibilityHidden(true)
                        .transition(.opacity)
                    DialogCard(request: request) { confirmed in
                        self.request = nil
                        if confirmed {
                            request.action()
                        }
                    }
                    .transition(.scale(scale: 0.92).combined(with: .opacity))
                }
            }
            .animation(Theme.motionEmphasized, value: request?.id)
        }
    }
}

extension View {
    /// Mostra a janela do M3 por cima desta tela enquanto houver um pedido.
    func dialogHost(_ request: Binding<DialogRequest?>) -> some View {
        modifier(DialogHost(request: request))
    }
}

// MARK: - Painel de baixo (bottom sheet do M3: raio 28, alça de 32 × 4, título 24/32)

struct BottomSheet<Content: View>: View {
    let title: String
    @ViewBuilder let content: () -> Content

    init(title: String, @ViewBuilder content: @escaping () -> Content) {
        self.title = title
        self.content = content
    }

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                Capsule()
                    .fill(Theme.onSurfaceVariant.opacity(0.4))
                    .frame(width: 32, height: 4)
                    .frame(maxWidth: .infinity)
                    .padding(.top, 16)
                    .padding(.bottom, 4)
                    .accessibilityHidden(true)
                Text(title)
                    .textStyle(.headlineSmall)
                    .foregroundStyle(Theme.onSurface)
                    .accessibilityAddTraits(.isHeader)
                content()
            }
            .padding(.horizontal, 24)
            .padding(.bottom, 16)
        }
        .scrollBounceBehavior(.basedOnSize)
        .background(Theme.surfaceContainerLowest.ignoresSafeArea())
        .environment(\.fieldContainer, Theme.surfaceContainerLowest)
        .presentationDragIndicator(.hidden)
        .presentationCornerRadius(Theme.Shape.extraLarge)
        .font(.m3(.bodyLarge))
    }
}
