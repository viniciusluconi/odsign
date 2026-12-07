import SwiftUI

// Liquid Glass do iOS 26 nas peças que o app desenha (botões de ação, chips, aviso rápido, barra da conversa), com o
// substituto do iOS 17 e 18: os botões do sistema (preenchido e com borda, em pílula) e o material translúcido. As barras,
// abas, menus, alertas e painéis são os do sistema e já vêm no vidro sozinhos.

/// O vidro de uma peça: o normal, com o tint (vidro colorido) e a resposta ao toque quando é um controle.
@available(iOS 26.0, *)
enum GlassKit {
    static func glass(tint: Color?, interactive: Bool) -> Glass {
        var glass = Glass.regular
        if let tint {
            glass = glass.tint(tint)
        }
        if interactive {
            glass = glass.interactive()
        }
        return glass
    }
}

extension View {
    /// Vidro numa forma, flutuando sobre o conteúdo: no iOS 26, o Liquid Glass (colorido com `tint`, que responde ao
    /// toque com `interactive`); no iOS 17 e 18, o material fino com uma sombra leve (ou a cor cheia, com `tint`).
    @ViewBuilder
    func glass<S: Shape>(in shape: S, tint: Color? = nil, interactive: Bool = false) -> some View {
        if #available(iOS 26.0, *) {
            glassEffect(GlassKit.glass(tint: tint, interactive: interactive), in: shape)
        } else if let tint {
            background(shape.fill(tint))
                .shadow(color: Color.black.opacity(0.12), radius: 10, x: 0, y: 4)
        } else {
            background(.regularMaterial, in: shape)
                .shadow(color: Color.black.opacity(0.12), radius: 10, x: 0, y: 4)
        }
    }
}

/// Grupo de peças de vidro que se fundem quando ficam perto (iOS 26); no iOS 17 e 18, só o conteúdo.
struct GlassGroup<Content: View>: View {
    var spacing: CGFloat = 8
    @ViewBuilder let content: () -> Content

    init(spacing: CGFloat = 8, @ViewBuilder content: @escaping () -> Content) {
        self.spacing = spacing
        self.content = content
    }

    var body: some View {
        if #available(iOS 26.0, *) {
            GlassEffectContainer(spacing: spacing) {
                content()
            }
        } else {
            content()
        }
    }
}

// MARK: - Botões de ação

/// Peso do botão de ação.
enum ActionKind {
    /// A ação principal da tela: o vidro colorido na primária (iOS 26) ou o preenchido em pílula.
    case primary
    /// Ação de apoio: o vidro claro (iOS 26) ou o botão com borda em pílula.
    case secondary
    /// Opção neutra (entrar com o Google, a Apple ou o e-mail): o vidro claro (iOS 26) ou o cinza do sistema.
    case neutral
    /// Ação que apaga, anula ou desconecta: o botão com borda no vermelho.
    case destructive
}

struct ActionButtonModifier: ViewModifier {
    let kind: ActionKind
    var large = true

    @ViewBuilder
    func body(content: Content) -> some View {
        styled(content)
            .controlSize(large ? .large : .regular)
    }

    @ViewBuilder
    private func styled(_ content: Content) -> some View {
        switch kind {
        case .primary:
            if #available(iOS 26.0, *) {
                content.buttonStyle(.glassProminent)
            } else {
                content.buttonStyle(.borderedProminent).buttonBorderShape(.capsule)
            }
        case .secondary:
            if #available(iOS 26.0, *) {
                content.buttonStyle(.glass)
            } else {
                content.buttonStyle(.bordered).buttonBorderShape(.capsule)
            }
        case .neutral:
            if #available(iOS 26.0, *) {
                content.buttonStyle(.glass)
            } else {
                content.buttonStyle(.bordered).buttonBorderShape(.capsule).tint(Color(.systemGray))
            }
        case .destructive:
            content.buttonStyle(.bordered).buttonBorderShape(.capsule).tint(Theme.danger)
        }
    }
}

extension View {
    /// Botão de ação do app: `.actionButton(.primary)`. O rótulo (`ButtonLabel`) ocupa a largura toda.
    func actionButton(_ kind: ActionKind = .primary, large: Bool = true) -> some View {
        modifier(ActionButtonModifier(kind: kind, large: large))
    }

    /// Botão de confirmação da barra (Enviar, Salvar): o vidro colorido no iOS 26; antes, o texto em negrito.
    @ViewBuilder
    func toolbarProminent() -> some View {
        if #available(iOS 26.0, *) {
            buttonStyle(.glassProminent)
        } else {
            fontWeight(.semibold)
        }
    }

    /// A barra de abas recolhe ao rolar para baixo (iOS 26), como no Música e no News.
    @ViewBuilder
    func minimizingTabBar() -> some View {
        if #available(iOS 26.0, *) {
            tabBarMinimizeBehavior(.onScrollDown)
        } else {
            self
        }
    }
}

/// O X de fechar dos painéis sem barra: o círculo de vidro no iOS 26; antes, o círculo cinza do sistema.
struct CloseButton: View {
    var label = "Fechar"
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            Image(systemName: "xmark")
                .font(.system(size: 14, weight: .bold))
                .foregroundStyle(glyph)
                .frame(width: 30, height: 30)
        }
        .modifier(CloseButtonStyle())
        .accessibilityLabel(label)
    }

    /// No vidro, o X em preto ou branco (o estilo .secondary viraria a cor de destaque); antes, o cinza do sistema.
    private var glyph: Color {
        if #available(iOS 26.0, *) {
            return Color.primary
        }
        return Color.secondary
    }
}

private struct CloseButtonStyle: ViewModifier {
    @ViewBuilder
    func body(content: Content) -> some View {
        if #available(iOS 26.0, *) {
            content.buttonStyle(.glass).buttonBorderShape(.circle)
        } else {
            content.buttonStyle(.plain).background(Circle().fill(Color(.tertiarySystemFill)))
        }
    }
}

/// Símbolos da barra que mudam no iOS 26, onde o vidro já desenha o círculo em volta do botão.
enum ToolbarSymbol {
    static var more: String {
        if #available(iOS 26.0, *) {
            return "ellipsis"
        }
        return "ellipsis.circle"
    }
}

/// Rótulo dos botões de ação: o ícone (opcional) e o texto na largura toda; carregando, o indicador no lugar.
struct ButtonLabel: View {
    let title: String
    var symbol: String?
    var loading = false
    var fullWidth = true
    /// Cor do indicador: branco nos botões cheios, a primária nos de vidro claro.
    var spinner: Color = .white

    init(_ title: String, symbol: String? = nil, loading: Bool = false, fullWidth: Bool = true, spinner: Color = .white) {
        self.title = title
        self.symbol = symbol
        self.loading = loading
        self.fullWidth = fullWidth
        self.spinner = spinner
    }

    var body: some View {
        ZStack {
            HStack(spacing: 8) {
                if let symbol {
                    SymbolImage(symbol)
                }
                Text(title)
                    .lineLimit(2)
                    .multilineTextAlignment(.center)
            }
            .opacity(loading ? 0 : 1)
            if loading {
                ProgressView()
                    .tint(spinner)
            }
        }
        .fontWeight(.semibold)
        .frame(maxWidth: fullWidth ? .infinity : nil)
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(title)
        .accessibilityValue(loading ? "Carregando" : "")
    }
}
