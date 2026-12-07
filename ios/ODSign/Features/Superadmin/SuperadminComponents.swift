import ODSignCore
import SwiftUI

// Peças compartilhadas das telas do painel Super Administrador, sobre a lista agrupada do sistema.

/// Selo com um rótulo num tom (situação da conta, do usuário, do que precisa de atenção).
struct TonePill: View {
    let text: String
    let tone: Tone

    var body: some View {
        ToneBadge(text: text, tone: tone)
    }
}

/// Linha de dado: o rótulo e o valor à direita (com a cópia pelo toque longo).
struct InfoRow: View {
    let label: String
    let value: String

    var body: some View {
        LabeledContent(label) {
            Text(value)
                .multilineTextAlignment(.trailing)
                .textSelection(.enabled)
        }
    }
}

/// Ação do detalhe: o símbolo e o texto na primária (ou no vermelho, se desfaz algo) e, enquanto roda, o indicador.
struct ActionRow: View {
    let title: String
    let symbol: String
    var destructive = false
    var busy = false
    let action: () -> Void

    var body: some View {
        Button(role: destructive ? .destructive : nil, action: action) {
            HStack {
                Label(title, systemImage: symbol)
                Spacer(minLength: 8)
                if busy {
                    ProgressView()
                }
            }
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
                HStack {
                    Label("Abrir no site", systemImage: "safari")
                    Spacer(minLength: 8)
                    Image(systemName: "arrow.up.forward")
                        .font(.footnote.weight(.semibold))
                        .foregroundStyle(.tertiary)
                }
            }
        }
    }
}

/// Seção das telas de detalhe na lista agrupada: o título acima, as linhas e o texto de apoio embaixo.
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
        Section {
            content
        } header: {
            if let title {
                SectionHeader(title)
            }
        } footer: {
            if let footer {
                Text(footer)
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
