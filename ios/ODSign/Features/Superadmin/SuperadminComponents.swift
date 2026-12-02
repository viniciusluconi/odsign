import ODSignCore
import SwiftUI

// Peças compartilhadas das telas do painel Super Administrador.

/// Filtros em pílulas roláveis (Todas/Ativas/Suspensas, filas do Atendimento), com contador opcional.
struct PillPicker<Option: Hashable & Identifiable>: View {
    let options: [Option]
    @Binding var selection: Option
    let label: (Option) -> String
    var count: (Option) -> Int? = { _ in nil }

    var body: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 8) {
                ForEach(options) { option in
                    let selected = option == selection
                    Button {
                        selection = option
                    } label: {
                        HStack(spacing: 6) {
                            Text(label(option))
                                .font(.subheadline.weight(.medium))
                            if let value = count(option), value > 0 {
                                Text(Formatting.badge(value) ?? "")
                                    .font(.caption.weight(.semibold).monospacedDigit())
                                    .padding(.horizontal, 6)
                                    .padding(.vertical, 1)
                                    .background(Capsule().fill(selected ? Color.white.opacity(0.25) : Theme.muted))
                            }
                        }
                        .foregroundStyle(selected ? Color.white : Theme.ink900)
                        .padding(.horizontal, 14)
                        .frame(minHeight: 36)
                        .background(Capsule().fill(selected ? Theme.accent : Theme.card))
                        .overlay(Capsule().stroke(selected ? Theme.accent : Theme.linha, lineWidth: 1))
                        .contentShape(Capsule())
                    }
                    .buttonStyle(.plain)
                    .accessibilityAddTraits(selected ? .isSelected : [])
                    .accessibilityLabel(count(option).map { "\(label(option)), \($0)" } ?? label(option))
                }
            }
            .padding(.horizontal, 16)
            .padding(.vertical, 10)
        }
    }
}

/// Pílula com um rótulo num tom (situação da conta, do usuário, do que precisa de atenção).
struct TonePill: View {
    let text: String
    let tone: Tone

    var body: some View {
        let colors = Theme.colors(tone)
        Text(text)
            .font(.caption.weight(.medium))
            .foregroundStyle(colors.foreground)
            .padding(.horizontal, 10)
            .padding(.vertical, 4)
            .background(Capsule().fill(colors.background))
            .accessibilityLabel("Situação: \(text)")
    }
}

/// Linha de dado: rótulo em muted-foreground e o valor (com a cópia por toque longo).
struct InfoRow: View {
    let label: String
    let value: String

    var body: some View {
        HStack(alignment: .firstTextBaseline, spacing: 12) {
            Text(label)
                .font(.subheadline)
                .foregroundStyle(Theme.ink700)
            Spacer(minLength: 8)
            Text(value)
                .font(.subheadline.weight(.medium))
                .foregroundStyle(Theme.ink900)
                .multilineTextAlignment(.trailing)
                .textSelection(.enabled)
        }
        .accessibilityElement(children: .combine)
    }
}

/// Linha de ação do detalhe (ícone em muted-foreground ou no tom de perigo, texto e, se for o caso, carregando).
struct ActionRow: View {
    let title: String
    let icon: String
    var destructive = false
    var busy = false
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 12) {
                Icon(icon, size: 20)
                    .foregroundStyle(destructive ? Theme.danger600 : Theme.accent)
                Text(title)
                    .font(.body)
                    .foregroundStyle(destructive ? Theme.danger600 : Theme.ink900)
                Spacer(minLength: 8)
                if busy {
                    ProgressView()
                }
            }
            .frame(minHeight: Theme.controlHeight)
            .contentShape(Rectangle())
        }
        .disabled(busy)
    }
}

/// "Abrir no site": a página do mesmo registro no Superadmin do site, no navegador.
struct OpenOnWebRow: View {
    let url: URL?
    @Environment(\.openURL) private var openURL

    var body: some View {
        if let url {
            Button {
                openURL(url)
            } label: {
                HStack(spacing: 12) {
                    Icon("ExternalLink", size: 16)
                        .foregroundStyle(Theme.accent)
                        .frame(width: 20)
                    Text("Abrir no site")
                        .font(.body)
                        .foregroundStyle(Theme.ink900)
                    Spacer()
                }
                .frame(minHeight: Theme.controlHeight)
                .contentShape(Rectangle())
            }
        }
    }
}

extension Formatting {
    /// "13/11/2026 às 14:05" ou "Nunca".
    static func dateTimeOrNever(_ date: Date?) -> String {
        date == nil ? "Nunca" : Formatting.dateTime(date)
    }
}
