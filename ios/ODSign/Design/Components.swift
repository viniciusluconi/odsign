import ODSignCore
import SwiftUI
import UIKit

// Peças das páginas no desenho do web: o título da página (`UiPageHeader`), os cartões de conteúdo (`UiCard`) e de
// destaque (`.ods-feature-card`), chips de situação, avisos (callouts), avatares, ícones em círculo, estados vazios,
// carregando, o indicador de andamento, o aviso rápido (snackbar) e as confirmações (alerta do sistema).

// MARK: - Título da página

/// O título da página no conteúdo (24/32 com o Dynamic Type do `.title2`), a descrição em on-surface-variant e, na
/// altura do título, o que fica à direita (o ⋮ do envelope, o Enviar documento de Envelopes).
struct PageHeader<Trailing: View>: View {
    let title: String
    var description: String?
    @ViewBuilder let trailing: () -> Trailing

    init(_ title: String, description: String? = nil, @ViewBuilder trailing: @escaping () -> Trailing) {
        self.title = title
        self.description = description
        self.trailing = trailing
    }

    var body: some View {
        HStack(alignment: .top, spacing: 12) {
            VStack(alignment: .leading, spacing: 4) {
                Text(title)
                    .font(.title2)
                    .foregroundStyle(Theme.onSurface)
                    .fixedSize(horizontal: false, vertical: true)
                    .accessibilityAddTraits(.isHeader)
                if let description, !description.isEmpty {
                    Text(description)
                        .font(.subheadline)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .fixedSize(horizontal: false, vertical: true)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            trailing()
        }
    }
}

extension PageHeader where Trailing == EmptyView {
    init(_ title: String, description: String? = nil) {
        self.init(title, description: description, trailing: { EmptyView() })
    }
}

/// Título de seção da página com o ícone de 24 (Visão geral, Acesso rápido), 20/28.
struct SectionTitle: View {
    let title: String
    var symbol: String?

    init(_ title: String, symbol: String? = nil) {
        self.title = title
        self.symbol = symbol
    }

    var body: some View {
        HStack(spacing: 8) {
            if let symbol {
                Image(systemName: symbol)
                    .font(.system(size: 20))
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .accessibilityHidden(true)
            }
            Text(title)
                .font(.title3)
                .foregroundStyle(Theme.onSurface)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
        .accessibilityElement(children: .combine)
        .accessibilityAddTraits(.isHeader)
    }
}

// MARK: - Cartões

/// Cartão de conteúdo (`UiCard`): o card com contorno de 1 em outline-variant e raio 12, sem sombra; o título 16/24 500 e
/// a ação à direita dele. Sem `padded`, o conteúdo vai até as bordas (listas com as linhas do cartão).
struct ContentCard<Content: View, Trailing: View>: View {
    var title: String?
    var padded = true
    @ViewBuilder let trailing: () -> Trailing
    @ViewBuilder let content: () -> Content

    init(_ title: String? = nil, padded: Bool = true, @ViewBuilder trailing: @escaping () -> Trailing, @ViewBuilder content: @escaping () -> Content) {
        self.title = title
        self.padded = padded
        self.trailing = trailing
        self.content = content
    }

    var body: some View {
        let shape = RoundedRectangle(cornerRadius: Theme.Radius.md, style: .continuous)
        VStack(alignment: .leading, spacing: 0) {
            if let title {
                HStack(alignment: .center, spacing: 8) {
                    Text(title)
                        .font(.body.weight(.medium))
                        .foregroundStyle(Theme.onSurface)
                        .accessibilityAddTraits(.isHeader)
                        .frame(maxWidth: .infinity, alignment: .leading)
                    trailing()
                }
                .padding(.horizontal, 16)
                .padding(.top, 12)
                .padding(.bottom, padded ? 0 : 4)
                .frame(minHeight: 48)
            }
            content()
                .padding(.horizontal, padded ? 16 : 0)
                .padding(.top, padded ? (title == nil ? 16 : 8) : 0)
                .padding(.bottom, padded ? 16 : 0)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(shape.fill(Theme.card))
        .clipShape(shape)
        .overlay(shape.strokeBorder(Theme.outlineVariant, lineWidth: 1))
    }
}

extension ContentCard where Trailing == EmptyView {
    init(_ title: String? = nil, padded: Bool = true, @ViewBuilder content: @escaping () -> Content) {
        self.init(title, padded: padded, trailing: { EmptyView() }, content: content)
    }
}

/// Linha divisória das listas em cartão (outline-variant), com o começo opcional depois do ícone ou do avatar.
struct RowDivider: View {
    var leading: CGFloat = 16

    var body: some View {
        Rectangle()
            .fill(Theme.outlineVariant)
            .frame(height: 1)
            .padding(.leading, leading)
    }
}

/// Cartão de destaque (`.ods-feature-card`): o contêiner do primary, sem contorno, raio 12, o ícone de 20 num círculo
/// de 40 no card, o nome 14/20 600 e o número à direita; abre a lista ou a página.
struct FeatureCard: View {
    let title: String
    let symbol: String
    var value: Int?
    var identifier: String?
    let action: () -> Void

    init(_ title: String, symbol: String, value: Int? = nil, identifier: String? = nil, action: @escaping () -> Void) {
        self.title = title
        self.symbol = symbol
        self.value = value
        self.identifier = identifier
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            HStack(spacing: 12) {
                Image(systemName: symbol)
                    .font(.system(size: 17))
                    .foregroundStyle(Theme.accent)
                    .frame(width: 40, height: 40)
                    .background(Circle().fill(Theme.card))
                    .accessibilityHidden(true)
                Text(title)
                    .font(.subheadline.weight(.semibold))
                    .foregroundStyle(Theme.onPrimaryContainer)
                    .multilineTextAlignment(.leading)
                    .frame(maxWidth: .infinity, alignment: .leading)
                if let value {
                    Text("\(value)")
                        .font(.title3.weight(.semibold))
                        .monospacedDigit()
                        .foregroundStyle(Theme.onPrimaryContainer)
                        .contentTransition(.numericText())
                }
            }
            .padding(12)
            .frame(minHeight: 64)
            .background(RoundedRectangle(cornerRadius: Theme.Radius.md, style: .continuous).fill(Theme.primaryContainer))
            .contentShape(RoundedRectangle(cornerRadius: Theme.Radius.md, style: .continuous))
        }
        .buttonStyle(PressableStyle())
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(value.map { "\(title): \($0)" } ?? title)
        .accessibilityAddTraits(.isButton)
        .accessibilityIdentifier(identifier ?? title)
    }
}

// MARK: - Chips de situação

/// Chip da situação em pílula de 24, com o contêiner e a tinta da situação.
struct StatusChip: View {
    let text: String
    let tone: Tone
    var symbol: String?
    var accessibilityPrefix = "Situação"

    var body: some View {
        let colors = Theme.tone(tone)
        HStack(spacing: 4) {
            if let symbol {
                SymbolImage(symbol)
                    .imageScale(.small)
            }
            Text(text)
                .lineLimit(1)
        }
        .font(.caption.weight(.medium))
        .foregroundStyle(colors.ink)
        .padding(.horizontal, 10)
        .frame(minHeight: 24)
        .background(Capsule().fill(colors.container))
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("\(accessibilityPrefix): \(text)")
    }
}

extension StatusChip {
    /// Situação do envelope.
    init(status: EnvelopeStatus, label: String? = nil) {
        self.init(text: label ?? status.label, tone: status.tone)
    }

    /// Situação do destinatário.
    init(recipient status: RecipientStatus) {
        self.init(text: status.label, tone: status.tone, symbol: status.symbol)
    }
}

// MARK: - Avisos (callouts)

/// Aviso dentro da página: raio 8, o contêiner e a tinta do tom, o ícone, o título opcional, o texto e a ação.
struct Callout: View {
    let message: String
    var title: String?
    var tone: Tone = .danger
    var symbol: String?
    var actionTitle: String?
    var action: (() -> Void)?

    init(_ message: String, title: String? = nil, tone: Tone = .danger, symbol: String? = nil, actionTitle: String? = nil, action: (() -> Void)? = nil) {
        self.message = message
        self.symbol = symbol
        self.title = title
        self.tone = tone
        self.actionTitle = actionTitle
        self.action = action
    }

    var body: some View {
        let colors = Theme.tone(tone)
        HStack(alignment: .top, spacing: 12) {
            Image(systemName: symbol ?? Self.symbol(tone))
                .font(.system(size: 18))
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 4) {
                if let title {
                    Text(title)
                        .font(.subheadline.weight(.semibold))
                }
                Text(message)
                    .font(.subheadline)
                    .fixedSize(horizontal: false, vertical: true)
                if let actionTitle, let action {
                    Button(actionTitle, action: action)
                        .font(.subheadline.weight(.semibold))
                        .buttonStyle(.borderless)
                        .tint(colors.ink)
                        .underline()
                        .padding(.top, 2)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
        .foregroundStyle(colors.ink)
        .padding(12)
        .background(RoundedRectangle(cornerRadius: Theme.Radius.sm, style: .continuous).fill(colors.container))
        .accessibilityElement(children: action == nil ? .combine : .contain)
    }

    static func symbol(_ tone: Tone) -> String {
        switch tone {
        case .danger: return "exclamationmark.circle"
        case .warning: return "exclamationmark.triangle"
        case .success: return "checkmark.circle"
        default: return "info.circle"
        }
    }
}

// MARK: - Avatar e ícones em círculo

/// Avatar com as iniciais nas quatro cores do web (o índice escolhe a cor).
struct Avatar: View {
    let name: String
    var colorIndex: Int = 0
    var size: CGFloat = 40

    init(_ name: String, colorIndex: Int = 0, size: CGFloat = 40) {
        self.name = name
        self.colorIndex = colorIndex
        self.size = size
    }

    static func initials(_ name: String) -> String {
        let parts = name.split(separator: " ").filter { !$0.isEmpty }
        let letters = [parts.first, parts.count > 1 ? parts.last : nil].compactMap { $0?.first }
        return letters.map { String($0).uppercased() }.joined()
    }

    /// Índice de cor estável para um nome (a mesma pessoa, a mesma cor).
    static func colorIndex(for name: String) -> Int {
        name.unicodeScalars.reduce(0) { ($0 + Int($1.value)) % 997 }
    }

    var body: some View {
        let palette = Theme.avatars[((colorIndex % Theme.avatars.count) + Theme.avatars.count) % Theme.avatars.count]
        let initials = Self.initials(name)
        Text(initials.isEmpty ? "?" : initials)
            .font(.system(size: size * 0.38, weight: .medium))
            .foregroundStyle(palette.ink)
            .frame(width: size, height: size)
            .background(Circle().fill(palette.background))
            .accessibilityHidden(true)
    }
}

/// Ícone num círculo: o cinza-claro padrão (avisos) ou outra cor (o contêiner do primary na entrada).
struct IconCircle: View {
    let symbol: String
    var size: CGFloat = 40
    var background: Color = Theme.surfaceHigh
    var foreground: Color = Theme.onSurfaceVariant

    init(_ symbol: String, size: CGFloat = 40, background: Color = Theme.surfaceHigh, foreground: Color = Theme.onSurfaceVariant) {
        self.symbol = symbol
        self.size = size
        self.background = background
        self.foreground = foreground
    }

    var body: some View {
        SymbolImage(symbol)
            .font(.system(size: size * 0.45))
            .foregroundStyle(foreground)
            .frame(width: size, height: size)
            .background(Circle().fill(background))
            .accessibilityHidden(true)
    }
}

/// Símbolo do ODSign (o ultramar no claro e o azul claro no escuro, pelo catálogo).
struct BrandSymbol: View {
    var size: CGFloat = 28

    var body: some View {
        Image("Symbol")
            .resizable()
            .scaledToFit()
            .frame(width: size, height: size)
            .accessibilityLabel("ODSign")
    }
}

/// O logotipo horizontal do ODSign (o colorido no claro e o negativo no escuro).
struct BrandLogo: View {
    var height: CGFloat = 28
    @Environment(\.colorScheme) private var colorScheme

    init(height: CGFloat = 28) {
        self.height = height
    }

    var body: some View {
        Image(colorScheme == .dark ? "LogoHorizontalNegativo" : "LogoHorizontal")
            .resizable()
            .scaledToFit()
            .frame(height: height)
            .accessibilityLabel("ODSign")
    }
}

// MARK: - Andamento

/// Indicador linear do M3 (4 de altura, em pílula): o trilho na cor a 20% e o andamento na cor.
struct LinearMeter: View {
    let value: Double
    var color: Color = Theme.primary
    var label = "Andamento"

    var body: some View {
        let ratio = max(0, min(1, value))
        GeometryReader { proxy in
            ZStack(alignment: .leading) {
                Capsule().fill(color.opacity(0.2))
                Capsule()
                    .fill(color)
                    .frame(width: ratio > 0 ? max(4, proxy.size.width * ratio) : 0)
            }
        }
        .frame(height: 4)
        .accessibilityElement()
        .accessibilityLabel(label)
        .accessibilityValue("\(Int((ratio * 100).rounded())) por cento")
    }
}

// MARK: - Estados: vazio e carregando

/// Estado vazio (`UiEmptyState`): o ícone no círculo, o título, o texto e a ação.
struct EmptyState: View {
    let symbol: String
    let title: String
    var message: String?
    var actionTitle: String?
    var action: (() -> Void)?

    init(symbol: String, title: String, message: String? = nil, actionTitle: String? = nil, action: (() -> Void)? = nil) {
        self.symbol = symbol
        self.title = title
        self.message = message
        self.actionTitle = actionTitle
        self.action = action
    }

    var body: some View {
        VStack(spacing: 12) {
            IconCircle(symbol, size: 56)
            Text(title)
                .font(.body.weight(.medium))
                .foregroundStyle(Theme.onSurface)
            if let message {
                Text(message)
                    .font(.subheadline)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
            if let actionTitle, let action {
                Button(actionTitle, action: action)
                    .pill(.tonal)
                    .padding(.top, 4)
            }
        }
        .multilineTextAlignment(.center)
        .fixedSize(horizontal: false, vertical: true)
        .padding(.horizontal, 24)
        .padding(.vertical, 32)
        .frame(maxWidth: .infinity)
        .accessibilityElement(children: .combine)
    }
}

struct LoadingView: View {
    var text = "Carregando…"

    var body: some View {
        VStack(spacing: 12) {
            ProgressView()
                .controlSize(.large)
                .tint(Theme.accent)
            Text(text)
                .font(.subheadline)
                .foregroundStyle(Theme.onSurfaceVariant)
        }
        .frame(maxWidth: .infinity, minHeight: 200)
        .accessibilityElement(children: .combine)
    }
}

// MARK: - Linha de informação (rótulo e valor)

/// Rótulo em on-surface-variant e o valor embaixo (Meu perfil, Provas).
struct InfoRow: View {
    let label: String
    let value: String
    var monospaced = false

    var body: some View {
        VStack(alignment: .leading, spacing: 2) {
            Text(label)
                .font(.caption)
                .foregroundStyle(Theme.onSurfaceVariant)
            Text(value)
                .font(monospaced ? .footnote.monospaced() : .body)
                .foregroundStyle(Theme.onSurface)
                .textSelection(.enabled)
                .fixedSize(horizontal: false, vertical: true)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
        .accessibilityElement(children: .combine)
    }
}

// MARK: - Aviso rápido (o snackbar do M3, embaixo)

struct ToastView: View {
    let toast: Toast

    var body: some View {
        HStack(spacing: 12) {
            Image(systemName: toast.symbol ?? (toast.isError ? "exclamationmark.circle" : "checkmark.circle"))
                .font(.system(size: 18))
                .foregroundStyle(toast.isError ? Theme.inverseOnSurface : Theme.inversePrimary)
                .accessibilityHidden(true)
            Text(toast.message)
                .font(.subheadline)
                .foregroundStyle(Theme.inverseOnSurface)
                .multilineTextAlignment(.leading)
                .fixedSize(horizontal: false, vertical: true)
                .frame(maxWidth: .infinity, alignment: .leading)
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 14)
        .background(RoundedRectangle(cornerRadius: Theme.Radius.xs, style: .continuous).fill(Theme.inverseSurface))
        .shadow(color: Color.black.opacity(0.18), radius: 6, x: 0, y: 3)
        .padding(.horizontal, 16)
        .accessibilityElement(children: .combine)
        .accessibilityLabel(toast.isError ? "Erro: \(toast.message)" : toast.message)
    }
}

struct ToastModifier: ViewModifier {
    @Binding var toast: Toast?

    func body(content: Content) -> some View {
        content.overlay(alignment: .bottom) {
            if let toast {
                ToastView(toast: toast)
                    .padding(.bottom, 12)
                    .transition(.move(edge: .bottom).combined(with: .opacity))
                    .onTapGesture {
                        withAnimation(.easeOut(duration: 0.2)) { self.toast = nil }
                    }
                    .task(id: toast.id) {
                        UIAccessibility.post(notification: .announcement, argument: toast.message)
                        try? await Task.sleep(nanoseconds: 4_000_000_000)
                        if self.toast?.id == toast.id {
                            withAnimation(.easeOut(duration: 0.25)) { self.toast = nil }
                        }
                    }
            }
        }
        .animation(.spring(response: 0.4, dampingFraction: 0.85), value: toast)
        .sensoryFeedback(trigger: toast) { _, new in
            guard let new else { return nil }
            return new.isError ? .error : .success
        }
    }
}

extension View {
    func toast(_ toast: Binding<Toast?>) -> some View {
        modifier(ToastModifier(toast: toast))
    }
}

// MARK: - Confirmações (alerta do sistema)

/// Pedido de confirmação mostrado no alerta do sistema.
struct DialogRequest: Identifiable {
    let id = UUID()
    let title: String
    var message: String?
    let confirmTitle: String
    var destructive = false
    var cancelTitle = "Cancelar"
    let action: () -> Void

    init(title: String, message: String? = nil, confirmTitle: String, destructive: Bool = false, cancelTitle: String = "Cancelar", action: @escaping () -> Void) {
        self.title = title
        self.message = message
        self.confirmTitle = confirmTitle
        self.destructive = destructive
        self.cancelTitle = cancelTitle
        self.action = action
    }
}

extension View {
    /// Mostra o alerta de confirmação enquanto houver um pedido.
    func dialogAlert(_ request: Binding<DialogRequest?>) -> some View {
        alert(
            request.wrappedValue?.title ?? "",
            isPresented: Binding(get: { request.wrappedValue != nil }, set: { if !$0 { request.wrappedValue = nil } }),
            presenting: request.wrappedValue
        ) { pending in
            Button(pending.confirmTitle, role: pending.destructive ? .destructive : nil) {
                pending.action()
            }
            Button(pending.cancelTitle, role: .cancel) {}
        } message: { pending in
            if let message = pending.message {
                Text(message)
            }
        }
    }

    /// Página da conta: o canvas atrás, sem a barra do sistema (o cabeçalho único fica por cima da pilha), com o gesto
    /// da borda para voltar.
    func workspacePage() -> some View {
        background(Theme.canvas.ignoresSafeArea())
            .background(PopGestureEnabler())
            .toolbar(.hidden, for: .navigationBar)
    }
}

/// Com a barra do sistema escondida, o UIKit desliga o gesto da borda para voltar: este controlador sem tela o liga de
/// novo, só quando há para onde voltar (na página da gaveta, a borda abre a gaveta).
struct PopGestureEnabler: UIViewControllerRepresentable {
    func makeUIViewController(context: Context) -> Controller {
        Controller()
    }

    func updateUIViewController(_ controller: Controller, context: Context) {}

    final class Controller: UIViewController, UIGestureRecognizerDelegate {
        private weak var stack: UINavigationController?

        override func viewDidAppear(_ animated: Bool) {
            super.viewDidAppear(animated)
            guard let navigation = navigationController, let gesture = navigation.interactivePopGestureRecognizer else { return }
            stack = navigation
            gesture.delegate = self
            gesture.isEnabled = true
        }

        func gestureRecognizerShouldBegin(_ gestureRecognizer: UIGestureRecognizer) -> Bool {
            (stack?.viewControllers.count ?? 0) > 1
        }
    }
}
