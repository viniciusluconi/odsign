import ODSignCore
import SwiftUI

// Peças compartilhadas das telas do painel Super Administrador (M3).

/// Selo com um rótulo num tom (situação da conta, do usuário, do que precisa de atenção).
struct TonePill: View {
    let text: String
    let tone: Tone

    var body: some View {
        ToneBadge(text: text, tone: tone)
    }
}

/// Linha de dado: rótulo em on-surface-variant e o valor (com a cópia por toque longo), num item de lista de 56.
struct InfoRow: View {
    let label: String
    let value: String

    var body: some View {
        HStack(alignment: .firstTextBaseline, spacing: 16) {
            Text(label)
                .textStyle(.bodyMedium)
                .foregroundStyle(Theme.onSurfaceVariant)
            Spacer(minLength: 8)
            Text(value)
                .textStyle(.bodyLarge)
                .foregroundStyle(Theme.onSurface)
                .multilineTextAlignment(.trailing)
                .textSelection(.enabled)
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 8)
        .frame(minHeight: 56)
        .accessibilityElement(children: .combine)
    }
}

/// Item de ação do detalhe (ícone na primária ou no vermelho, texto e, se for o caso, o indicador).
struct ActionRow: View {
    let title: String
    let icon: String
    var destructive = false
    var busy = false
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            ListItem(title, icon: icon, iconTint: destructive ? Theme.error : Theme.primary, headlineColor: destructive ? Theme.error : Theme.onSurface) {
                if busy {
                    CircularProgress(size: 24, lineWidth: 3)
                }
            }
        }
        .buttonStyle(.listRow)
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
                ListItem("Abrir no site", icon: "ExternalLink", iconTint: Theme.primary)
            }
            .buttonStyle(.listRow)
        }
    }
}

/// Linha de lista que abre outra tela sem a seta do sistema (o item do M3 já desenha o que precisa).
struct LinkRow<Destination: View, Label: View>: View {
    let destination: () -> Destination
    let label: () -> Label

    init(@ViewBuilder destination: @escaping () -> Destination, @ViewBuilder label: @escaping () -> Label) {
        self.destination = destination
        self.label = label
    }

    var body: some View {
        ZStack {
            NavigationLink(destination: destination()) {
                EmptyView()
            }
            .opacity(0)
            label()
        }
    }
}

/// Cartão de seção das telas de detalhe: rótulo acima, os itens dentro e o texto de apoio embaixo.
struct DetailSection<Content: View>: View {
    var title: String?
    var footer: String?
    let content: Content

    init(_ title: String? = nil, footer: String? = nil, @ViewBuilder content: () -> Content) {
        self.title = title
        self.footer = footer
        self.content = content()
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            if let title {
                SectionHeader(title)
            }
            VStack(spacing: 0) {
                content
            }
            .m3Card(padding: 0)
            .clipShape(RoundedRectangle(cornerRadius: Theme.Shape.medium))
            if let footer {
                Text(footer)
                    .textStyle(.bodySmall)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .padding(.horizontal, 16)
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
