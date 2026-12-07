import ODSignCore
import SwiftUI
import UIKit

// Peças do app sobre os componentes do sistema: selos de situação, andamento, avatar, ícones em quadrado e em círculo,
// títulos de seção, estados vazios, avisos, carregando, o aviso rápido (no vidro, no topo) e as confirmações (alertas
// do sistema). Campos, código, chips e a busca ficam em Controls.swift; o vidro e os botões de ação, em Glass.swift.

// MARK: - Selos (pílula com o fundo claro na cor da situação)

struct ToneBadge: View {
    let text: String
    let tone: Tone
    var symbol: String?
    var accessibilityPrefix = "Situação"

    var body: some View {
        let colors = Theme.colors(tone)
        HStack(spacing: 4) {
            if let symbol {
                SymbolImage(symbol)
                    .imageScale(.small)
            }
            Text(text)
                .lineLimit(1)
        }
        .font(.caption.weight(.semibold))
        .foregroundStyle(colors.foreground)
        .padding(.horizontal, 9)
        .padding(.vertical, 4)
        .background(Capsule().fill(colors.background))
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("\(accessibilityPrefix): \(text)")
    }
}

/// Situação do envelope (Concluído no verde, Rascunho e Anulado em neutro, em curso na primária).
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
        ToneBadge(text: status.label, tone: status.tone, symbol: status.symbol)
    }
}

// MARK: - Rótulo com o símbolo em contorno

/// Rótulo das abas e das ações de deslizar, onde o sistema troca sozinho o símbolo pela versão preenchida: aqui ele fica
/// em contorno, como no resto do app.
struct OutlineLabel: View {
    let title: String
    let symbol: String

    init(_ title: String, symbol: String) {
        self.title = title
        self.symbol = symbol
    }

    var body: some View {
        Label {
            Text(title)
        } icon: {
            Image(systemName: symbol)
        }
        .environment(\.symbolVariants, .none)
    }
}

// MARK: - Andamento

/// Símbolo e texto juntos numa linha de texto, sem a coluna de ícone que o `Label` ganha nas listas (que também
/// puxaria o começo do separador da linha para o texto dele).
struct InlineLabel: View {
    let text: String
    let symbol: String

    init(_ text: String, symbol: String) {
        self.text = text
        self.symbol = symbol
    }

    var body: some View {
        HStack(alignment: .firstTextBaseline, spacing: 5) {
            Image(systemName: symbol)
                .accessibilityHidden(true)
            Text(text)
        }
    }
}

/// Barra de andamento do sistema na primária (no verde quando completa).
struct ProgressBar: View {
    let value: Double
    var color: Color?

    var body: some View {
        let ratio = max(0, min(1, value))
        ProgressView(value: ratio)
            .tint(color ?? (ratio >= 1 ? Theme.seal : Theme.accent))
            .accessibilityLabel("Andamento")
            .accessibilityValue("\(Int((ratio * 100).rounded())) por cento")
    }
}

// MARK: - Avatar (iniciais em branco sobre a cor, como nos Contatos)

struct AvatarView: View {
    let name: String
    var colorIndex: Int = 0
    var size: CGFloat = 40

    static let palette: [Color] = [
        Theme.ultramarine,
        Color(hex: Theme.sealHex),
        Color(hex: Theme.mixHex(Theme.primaryHex, Theme.lightHex, 0.5)),
        Color(.systemGray),
    ]

    var initials: String {
        let parts = name.split(separator: " ").filter { !$0.isEmpty }
        let letters = [parts.first, parts.count > 1 ? parts.last : nil].compactMap { $0?.first }
        return letters.map { String($0).uppercased() }.joined()
    }

    var body: some View {
        let color = Self.palette[abs(colorIndex) % Self.palette.count]
        Text(initials.isEmpty ? "?" : initials)
            .font(.system(size: size * 0.38, weight: .semibold, design: .rounded))
            .foregroundStyle(.white)
            .frame(width: size, height: size)
            .background(Circle().fill(LinearGradient(colors: [color.opacity(0.78), color], startPoint: .top, endPoint: .bottom)))
            .accessibilityHidden(true)
    }
}

// MARK: - Ícones em quadrado (como os dos Ajustes) e em círculo

/// Símbolo branco num quadrado de cantos contínuos na cor cheia do tom, como os itens dos Ajustes do iPhone.
struct IconTile: View {
    let symbol: String
    var tone: Tone = .accent
    var color: Color?
    @ScaledMetric(relativeTo: .body) private var size: CGFloat = 30

    init(_ symbol: String, tone: Tone = .accent, color: Color? = nil) {
        self.symbol = symbol
        self.tone = tone
        self.color = color
    }

    var body: some View {
        SymbolImage(symbol)
            .font(.system(size: size * 0.5, weight: .semibold))
            .foregroundStyle(.white)
            .frame(width: size, height: size)
            .background(RoundedRectangle(cornerRadius: size * 0.26, style: .continuous).fill(color ?? Theme.solid(tone)))
    }
}

/// Símbolo na cor do tom sobre o círculo de fundo claro (avisos, situação, blocos da Visão geral).
struct TonalIcon: View {
    let symbol: String
    var tone: Tone = .accent
    var size: CGFloat = 40

    var body: some View {
        let colors = Theme.colors(tone)
        SymbolImage(symbol)
            .font(.system(size: size * 0.44, weight: .semibold))
            .foregroundStyle(colors.foreground)
            .frame(width: size, height: size)
            .background(Circle().fill(colors.background))
    }
}

/// Símbolo do ODSign (o ultramar no claro e o azul claro no escuro, pelo catálogo).
struct BrandSymbol: View {
    var size: CGFloat = 40

    var body: some View {
        Image("Symbol")
            .resizable()
            .scaledToFit()
            .frame(width: size, height: size)
            .accessibilityLabel("ODSign")
    }
}

// MARK: - Títulos de seção

/// Título de uma seção da lista, sem caixa alta, com uma ação opcional à direita ("Ver todos").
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
        HStack(alignment: .firstTextBaseline) {
            Text(text)
                .textCase(nil)
                .accessibilityAddTraits(.isHeader)
            Spacer(minLength: 8)
            if let trailing, let action {
                Button(trailing, action: action)
                    .font(.subheadline.weight(.semibold))
                    .textCase(nil)
                    .buttonStyle(.borderless)
            }
        }
    }
}

// MARK: - Estados: vazio, aviso, carregando

/// Estado vazio do sistema (ícone, título, texto e a ação).
struct EmptyStateView: View {
    let symbol: String
    let title: String
    var message: String?
    var actionTitle: String?
    var action: (() -> Void)?

    var body: some View {
        ContentUnavailableView {
            Label(title, systemImage: symbol)
        } description: {
            if let message {
                Text(message)
            }
        } actions: {
            if let actionTitle, let action {
                Button(actionTitle, action: action)
                    .actionButton(.primary, large: false)
            }
        }
    }
}

/// Aviso dentro da tela: o fundo claro na cor, o símbolo, o texto e a ação à direita.
struct NoticeBanner: View {
    let message: String
    var tone: Tone = .danger
    var actionTitle: String?
    var action: (() -> Void)?

    var body: some View {
        let colors = Theme.colors(tone)
        HStack(alignment: .top, spacing: 12) {
            SymbolImage(Self.symbol(tone))
                .font(.body.weight(.semibold))
                .foregroundStyle(colors.foreground)
            VStack(alignment: .leading, spacing: 6) {
                Text(message)
                    .font(.subheadline)
                    .foregroundStyle(.primary)
                    .fixedSize(horizontal: false, vertical: true)
                    .frame(maxWidth: .infinity, alignment: .leading)
                if let actionTitle, let action {
                    Button(actionTitle, action: action)
                        .font(.subheadline.weight(.semibold))
                        .buttonStyle(.borderless)
                        .tint(tone == .neutral ? Theme.accent : colors.foreground)
                }
            }
        }
        .padding(14)
        .background(RoundedRectangle(cornerRadius: Theme.Radius.field, style: .continuous).fill(colors.background))
        .accessibilityElement(children: .combine)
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

extension View {
    /// Linha da lista sem fundo nem margens, para cartões e avisos desenhados pelo app dentro dela.
    func bareRow(top: CGFloat = 0, bottom: CGFloat = 0, horizontal: CGFloat = 0) -> some View {
        listRowInsets(EdgeInsets(top: top, leading: horizontal, bottom: bottom, trailing: horizontal))
            .listRowBackground(Color.clear)
            .listRowSeparator(.hidden)
    }
}

extension View {
    /// Lista de Envelopes e de Notificações no desenho dos Últimos envelopes do Início: as linhas num cartão sobre o fundo
    /// agrupado do sistema, com os filtros logo acima.
    func cardList() -> some View {
        listStyle(.insetGrouped)
            .listSectionSpacing(.compact)
            .contentMargins(.top, 4, for: .scrollContent)
    }
}

struct LoadingView: View {
    var text = "Carregando…"

    var body: some View {
        VStack(spacing: 12) {
            ProgressView()
                .controlSize(.large)
            Text(text)
                .font(.subheadline)
                .foregroundStyle(.secondary)
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .accessibilityElement(children: .combine)
    }
}

// MARK: - Aviso rápido (no vidro, no topo, como os avisos do sistema)

struct ToastView: View {
    let toast: Toast

    var body: some View {
        HStack(spacing: 10) {
            Image(systemName: toast.symbol ?? (toast.isError ? "exclamationmark.circle" : "checkmark.circle"))
                .font(.title3)
                .symbolRenderingMode(.hierarchical)
                .foregroundStyle(toast.isError ? Theme.danger : (toast.symbol == nil ? Theme.seal : Theme.accent))
            Text(toast.message)
                .font(.subheadline.weight(.medium))
                .foregroundStyle(.primary)
                .multilineTextAlignment(.leading)
                .fixedSize(horizontal: false, vertical: true)
        }
        .padding(.horizontal, 18)
        .padding(.vertical, 13)
        .glass(in: RoundedRectangle(cornerRadius: 26, style: .continuous))
        .padding(.horizontal, 16)
        .accessibilityElement(children: .combine)
        .accessibilityLabel(toast.isError ? "Erro: \(toast.message)" : toast.message)
    }
}

struct ToastModifier: ViewModifier {
    @Binding var toast: Toast?

    func body(content: Content) -> some View {
        content.overlay(alignment: .top) {
            if let toast {
                ToastView(toast: toast)
                    .padding(.top, 6)
                    .transition(.move(edge: .top).combined(with: .opacity))
                    .onTapGesture {
                        withAnimation(.easeOut(duration: 0.2)) { self.toast = nil }
                    }
                    .gesture(DragGesture(minimumDistance: 8).onEnded { value in
                        if value.translation.height < 0 {
                            withAnimation(.easeOut(duration: 0.2)) { self.toast = nil }
                        }
                    })
                    .task(id: toast.id) {
                        UIAccessibility.post(notification: .announcement, argument: toast.message)
                        try? await Task.sleep(nanoseconds: 4_000_000_000)
                        if self.toast?.id == toast.id {
                            withAnimation(.easeOut(duration: 0.25)) { self.toast = nil }
                        }
                    }
            }
        }
        .animation(.spring(response: 0.42, dampingFraction: 0.82), value: toast)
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

// MARK: - Confirmações (alerta do sistema, no vidro no iOS 26)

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
}
