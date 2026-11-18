import ODSignCore
import SwiftUI
import UIKit

// MARK: - Botões (raio 8, rótulo sem caixa-alta)

struct PrimaryButtonStyle: ButtonStyle {
    var tone: Color = Theme.accent
    @Environment(\.isEnabled) var isEnabled

    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .font(Theme.strong(16, relativeTo: .headline))
            .foregroundStyle(.white)
            .frame(maxWidth: .infinity, minHeight: 50)
            .padding(.horizontal, 16)
            .background(RoundedRectangle(cornerRadius: Theme.radiusControl).fill(tone.opacity(isEnabled ? 1 : 0.45)))
            .opacity(configuration.isPressed ? 0.85 : 1)
            .contentShape(Rectangle())
    }
}

struct SecondaryButtonStyle: ButtonStyle {
    var tone: Color = Theme.ink900
    @Environment(\.isEnabled) var isEnabled

    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .font(Theme.strong(16, relativeTo: .headline))
            .foregroundStyle(tone.opacity(isEnabled ? 1 : 0.45))
            .frame(maxWidth: .infinity, minHeight: 50)
            .padding(.horizontal, 16)
            .background(RoundedRectangle(cornerRadius: Theme.radiusControl).fill(Color.white))
            .overlay(RoundedRectangle(cornerRadius: Theme.radiusControl).stroke(Theme.linha, lineWidth: 1))
            .opacity(configuration.isPressed ? 0.8 : 1)
            .contentShape(Rectangle())
    }
}

// MARK: - Situação em pílula (Concluído em selo, Rascunho/Anulado em rascunho, em curso em névoa)

struct StatusPill: View {
    let status: EnvelopeStatus
    var label: String?

    var body: some View {
        let colors = Self.colors(status)
        Text(label ?? status.label)
            .font(Theme.label(12, relativeTo: .caption))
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
                .font(Theme.label(12, relativeTo: .caption))
        }
        .foregroundStyle(colors.foreground)
        .padding(.horizontal, 8)
        .padding(.vertical, 3)
        .background(Capsule().fill(colors.background))
    }
}

// MARK: - Cartão, títulos, barra de progresso

struct CardModifier: ViewModifier {
    var padding: CGFloat = 16

    func body(content: Content) -> some View {
        content
            .padding(padding)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(RoundedRectangle(cornerRadius: Theme.radiusCard).fill(Color.white))
            .overlay(RoundedRectangle(cornerRadius: Theme.radiusCard).stroke(Theme.linha, lineWidth: 1))
    }
}

extension View {
    func card(padding: CGFloat = 16) -> some View {
        modifier(CardModifier(padding: padding))
    }
}

struct SectionTitle: View {
    let text: String
    var trailing: String?
    var action: (() -> Void)?

    var body: some View {
        HStack(alignment: .firstTextBaseline) {
            Text(text)
                .font(Theme.title(17, relativeTo: .headline))
                .foregroundStyle(Theme.ink900)
                .accessibilityAddTraits(.isHeader)
            Spacer()
            if let trailing, let action {
                Button(trailing, action: action)
                    .font(Theme.label(14))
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
                Capsule().fill(Theme.nevoa)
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
            .font(Theme.strong(size * 0.38))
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
            Icon(icon, size: 40)
                .foregroundStyle(Theme.ink500)
            Text(title)
                .font(Theme.subtitle(17))
                .foregroundStyle(Theme.ink900)
                .multilineTextAlignment(.center)
            if let message {
                Text(message)
                    .font(Theme.body(15))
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

/// Alerta com canto reto (identidade v2), nas cores de feedback.
struct NoticeBanner: View {
    let message: String
    var tone: Tone = .danger
    var actionTitle: String?
    var action: (() -> Void)?

    var body: some View {
        let colors = Theme.colors(tone)
        HStack(alignment: .top, spacing: 10) {
            Icon(tone == .danger ? "CircleAlert-cheio" : (tone == .warning ? "TriangleAlert-cheio" : "Info-cheio"), size: 20)
                .foregroundStyle(colors.foreground)
            VStack(alignment: .leading, spacing: 6) {
                Text(message)
                    .font(Theme.body(14))
                    .foregroundStyle(Theme.ink900)
                    .fixedSize(horizontal: false, vertical: true)
                if let actionTitle, let action {
                    Button(actionTitle, action: action)
                        .font(Theme.strong(14))
                        .foregroundStyle(colors.foreground)
                }
            }
            Spacer(minLength: 0)
        }
        .padding(12)
        .background(RoundedRectangle(cornerRadius: 2).fill(colors.background))
    }
}

struct LoadingView: View {
    var text = "Carregando…"

    var body: some View {
        VStack(spacing: 12) {
            ProgressView()
            Text(text)
                .font(Theme.label(14))
                .foregroundStyle(Theme.ink700)
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
    }
}

struct ToastView: View {
    let toast: Toast

    var body: some View {
        HStack(spacing: 10) {
            Icon(toast.isError ? "CircleAlert-cheio" : "CircleCheck-cheio", size: 20)
                .foregroundStyle(toast.isError ? Theme.danger600 : Theme.success600)
            Text(toast.message)
                .font(Theme.label(14))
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
