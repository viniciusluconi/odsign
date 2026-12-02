import ODSignCore
import SwiftUI
import UIKit

// MARK: - Botões em pílula (preset Luma: altura mínima de toque 44, rótulo em peso médio, sem caixa-alta)

struct PrimaryButtonStyle: ButtonStyle {
    var tone: Color = Theme.accent
    @Environment(\.isEnabled) var isEnabled

    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .font(.headline.weight(.medium))
            .foregroundStyle(.white)
            .frame(maxWidth: .infinity, minHeight: Theme.controlHeight + 4)
            .padding(.horizontal, 16)
            .background(Capsule().fill(tone.opacity(isEnabled ? 1 : 0.45)))
            .opacity(configuration.isPressed ? 0.85 : 1)
            .contentShape(Capsule())
    }
}

/// Secundário do preset: fundo secondary, sem borda.
struct SecondaryButtonStyle: ButtonStyle {
    var tone: Color = Theme.ink900
    @Environment(\.isEnabled) var isEnabled

    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .font(.headline.weight(.medium))
            .foregroundStyle(tone.opacity(isEnabled ? 1 : 0.45))
            .frame(maxWidth: .infinity, minHeight: Theme.controlHeight + 4)
            .padding(.horizontal, 16)
            .background(Capsule().fill(configuration.isPressed ? Theme.linha : Theme.secondary))
            .contentShape(Capsule())
    }
}

// MARK: - Botões em pílula (login e telas públicas): Liquid Glass no iOS 26; antes dele, a mesma pílula preenchida

struct PillButtonStyle: ButtonStyle {
    enum Kind { case prominent, secondary }

    var kind: Kind = .prominent
    var tone: Color = Theme.accent
    var weight: Font.Weight = .medium
    @Environment(\.isEnabled) var isEnabled

    func makeBody(configuration: Configuration) -> some View {
        let label = configuration.label
            .font(.headline.weight(weight))
            .foregroundStyle(kind == .prominent ? Color.white : Theme.ink900.opacity(isEnabled ? 1 : 0.45))
            .frame(maxWidth: .infinity, minHeight: Theme.controlHeight + 4)
            .padding(.horizontal, 20)
            .contentShape(Capsule())
        return Group {
            if #available(iOS 26.0, *) {
                if kind == .prominent {
                    label.glassEffect(.regular.tint(tone.opacity(isEnabled ? 1 : 0.45)).interactive(), in: Capsule())
                } else {
                    label
                        .glassEffect(.regular.interactive(), in: Capsule())
                        .overlay(Capsule().stroke(Theme.linha, lineWidth: 1))
                }
            } else if kind == .prominent {
                label.background(Capsule().fill(tone.opacity(isEnabled ? 1 : 0.45)))
            } else {
                label
                    .background(Capsule().fill(Theme.card))
                    .overlay(Capsule().stroke(Theme.linha, lineWidth: 1))
            }
        }
        .opacity(configuration.isPressed ? 0.85 : 1)
    }
}

// MARK: - Situação em pílula (Concluído em selo, Rascunho/Anulado em rascunho, em curso em névoa)

struct StatusPill: View {
    let status: EnvelopeStatus
    var label: String?

    var body: some View {
        let colors = Self.colors(status)
        Text(label ?? status.label)
            .font(.caption.weight(.medium))
            .foregroundStyle(colors.foreground)
            .padding(.horizontal, 10)
            .padding(.vertical, 4)
            .background(Capsule().fill(colors.background))
            .accessibilityLabel("Situação: \(label ?? status.label)")
    }

    static func colors(_ status: EnvelopeStatus) -> (foreground: Color, background: Color) {
        switch status {
        case .completed: return (.white, Theme.selo)
        case .created, .voided, .unknown: return (Theme.grafite, Theme.rascunho)
        case .sent, .delivered, .correct: return (Theme.ultramar, Theme.nevoa)
        case .declined: return (Theme.danger600, Theme.danger100)
        case .expired: return (Theme.warning600, Theme.warning100)
        }
    }
}

struct RecipientStatusBadge: View {
    let status: RecipientStatus

    var body: some View {
        let colors = Theme.colors(status.tone)
        HStack(spacing: 4) {
            Icon(status.icon, size: 16)
            Text(status.label)
                .font(.caption.weight(.medium))
        }
        .foregroundStyle(colors.foreground)
        .padding(.horizontal, 8)
        .padding(.vertical, 3)
        .background(Capsule().fill(colors.background))
    }
}

// MARK: - Cartão, títulos, barra de progresso

/// Cartão do preset: branco, raio 20, borda de 1 px e sombra leve.
struct CardModifier: ViewModifier {
    var padding: CGFloat = 16
    var fill: Color = Theme.card
    var stroke: Color = Theme.linha

    func body(content: Content) -> some View {
        content
            .padding(padding)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(
                RoundedRectangle(cornerRadius: Theme.radiusCard, style: .continuous)
                    .fill(fill)
                    .shadow(color: Theme.shadowColor, radius: Theme.shadowRadius, x: 0, y: Theme.shadowY)
            )
            .overlay(RoundedRectangle(cornerRadius: Theme.radiusCard, style: .continuous).stroke(stroke, lineWidth: 1))
    }
}

extension View {
    func card(padding: CGFloat = 16, fill: Color = Theme.card, stroke: Color = Theme.linha) -> some View {
        modifier(CardModifier(padding: padding, fill: fill, stroke: stroke))
    }
}

struct SectionTitle: View {
    let text: String
    var trailing: String?
    var action: (() -> Void)?

    var body: some View {
        HStack(alignment: .firstTextBaseline) {
            Text(text)
                .font(.headline.weight(.semibold))
                .foregroundStyle(Theme.ink900)
                .accessibilityAddTraits(.isHeader)
            Spacer()
            if let trailing, let action {
                Button(trailing, action: action)
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.accent)
            }
        }
    }
}

struct ProgressBar: View {
    let value: Double

    var body: some View {
        GeometryReader { proxy in
            ZStack(alignment: .leading) {
                Capsule().fill(Theme.muted)
                Capsule().fill(value >= 1 ? Theme.selo : Theme.ultramar)
                    .frame(width: max(0, min(1, value)) * proxy.size.width)
            }
        }
        .frame(height: 6)
        .accessibilityElement()
        .accessibilityLabel("Andamento")
        .accessibilityValue("\(Int((value * 100).rounded())) por cento")
    }
}

// MARK: - Avatar (iniciais, cor pelo id como no site)

struct AvatarView: View {
    let name: String
    var colorIndex: Int = 0
    var size: CGFloat = 40

    static let palette: [(Color, Color)] = [(Theme.nevoa, Theme.ultramar), (Theme.success100, Theme.selo), (Theme.luz, Theme.nanquim), (Theme.linha, Theme.grafite)]

    var initials: String {
        let parts = name.split(separator: " ").filter { !$0.isEmpty }
        let letters = [parts.first, parts.count > 1 ? parts.last : nil].compactMap { $0?.first }
        return letters.map { String($0).uppercased() }.joined()
    }

    var body: some View {
        let colors = Self.palette[abs(colorIndex) % Self.palette.count]
        Text(initials.isEmpty ? "?" : initials)
            .font(.system(size: size * 0.38, weight: .semibold))
            .foregroundStyle(colors.1)
            .frame(width: size, height: size)
            .background(Circle().fill(colors.0))
            .accessibilityHidden(true)
    }
}

// MARK: - Estados: vazio, erro, carregando, aviso rápido

struct EmptyStateView: View {
    let icon: String
    let title: String
    var message: String?
    var actionTitle: String?
    var action: (() -> Void)?

    var body: some View {
        VStack(spacing: 12) {
            Icon(icon, size: 28)
                .foregroundStyle(Theme.ink500)
                .frame(width: 56, height: 56)
                .background(Circle().fill(Theme.muted))
            Text(title)
                .font(.headline.weight(.medium))
                .foregroundStyle(Theme.ink900)
                .multilineTextAlignment(.center)
            if let message {
                Text(message)
                    .font(.subheadline)
                    .foregroundStyle(Theme.ink700)
                    .multilineTextAlignment(.center)
            }
            if let actionTitle, let action {
                Button(actionTitle, action: action)
                    .buttonStyle(PrimaryButtonStyle())
                    .frame(maxWidth: 260)
                    .padding(.top, 4)
            }
        }
        .padding(32)
        .frame(maxWidth: .infinity)
    }
}

/// Alerta nas cores de feedback, com o raio das linhas (cabe dentro de um cartão sem passar o raio dele).
struct NoticeBanner: View {
    let message: String
    var tone: Tone = .danger
    var actionTitle: String?
    var action: (() -> Void)?

    var body: some View {
        let colors = Theme.colors(tone)
        HStack(alignment: .top, spacing: 10) {
            Icon(tone == .danger ? "CircleAlert" : (tone == .warning ? "TriangleAlert" : "Info"), size: 20)
                .foregroundStyle(colors.foreground)
            VStack(alignment: .leading, spacing: 6) {
                Text(message)
                    .font(.subheadline)
                    .foregroundStyle(Theme.ink900)
                    .fixedSize(horizontal: false, vertical: true)
                if let actionTitle, let action {
                    Button(actionTitle, action: action)
                        .font(.subheadline.weight(.semibold))
                        .foregroundStyle(colors.foreground)
                }
            }
            Spacer(minLength: 0)
        }
        .padding(12)
        .background(RoundedRectangle(cornerRadius: Theme.radiusRow, style: .continuous).fill(colors.background))
    }
}

struct LoadingView: View {
    var text = "Carregando…"

    var body: some View {
        VStack(spacing: 12) {
            ProgressView()
            Text(text)
                .font(.subheadline.weight(.medium))
                .foregroundStyle(Theme.ink700)
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
    }
}

struct ToastView: View {
    let toast: Toast

    var body: some View {
        HStack(spacing: 10) {
            Icon(toast.isError ? "CircleAlert" : "CircleCheck", size: 20)
                .foregroundStyle(toast.isError ? Theme.danger600 : Theme.success600)
            Text(toast.message)
                .font(.subheadline.weight(.medium))
                .foregroundStyle(.white)
                .fixedSize(horizontal: false, vertical: true)
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .background(RoundedRectangle(cornerRadius: Theme.radiusCard).fill(Theme.nanquim))
        .padding(.horizontal, 16)
        .accessibilityElement(children: .combine)
    }
}

struct ToastModifier: ViewModifier {
    @Binding var toast: Toast?

    func body(content: Content) -> some View {
        content.overlay(alignment: .top) {
            if let toast {
                ToastView(toast: toast)
                    .padding(.top, 8)
                    .transition(.move(edge: .top).combined(with: .opacity))
                    .onTapGesture { self.toast = nil }
                    .task(id: toast.id) {
                        try? await Task.sleep(nanoseconds: 3_500_000_000)
                        if self.toast?.id == toast.id {
                            withAnimation { self.toast = nil }
                        }
                    }
            }
        }
        .animation(.spring(duration: 0.3), value: toast)
    }
}

extension View {
    func toast(_ toast: Binding<Toast?>) -> some View {
        modifier(ToastModifier(toast: toast))
    }
}
