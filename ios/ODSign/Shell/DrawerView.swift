import ODSignCore
import SwiftUI

/// O menu lateral do web como gaveta, no estilo do app do Claude (docs/design-system.md › Apps do celular): o logotipo,
/// Enviar documento, Início e Envelopes (com as situações na própria lista), Recentes com os últimos 5 envelopes e, no
/// pé, Configurações e a conta. Nenhum plano, preço, Plano e cobrança ou Superadmin (regra das lojas).
struct DrawerView: View {
    @Environment(AppModel.self) private var app
    @State private var envelopesExpanded = false

    /// As situações na ordem do menu do web.
    static let situations: [EnvelopeFilter] = [.all, .action, .drafts, .waiting, .completed, .ended]

    var body: some View {
        VStack(alignment: .leading, spacing: 0) {
            ScrollView {
                VStack(alignment: .leading, spacing: 0) {
                    BrandLogo(height: 28)
                        .padding(.horizontal, 16)
                        .padding(.top, 20)
                        .padding(.bottom, 24)
                    if app.me?.user.canSend ?? false {
                        Button {
                            app.startNewEnvelope()
                        } label: {
                            ButtonLabel("Enviar documento", symbol: "paperplane.fill")
                        }
                        .pill(.filled, fullWidth: true)
                        .accessibilityIdentifier("nav-send")
                        .padding(.bottom, 16)
                    }
                    DrawerItem("Início", symbol: "house", selected: app.destination == .home, identifier: "nav-home") {
                        app.navigate(to: .home)
                    }
                    DrawerItem("Envelopes", symbol: "doc.text", selected: app.destination == .envelopes && !envelopesExpanded, chevron: envelopesExpanded ? "chevron.up" : "chevron.down", identifier: "nav-envelopes") {
                        withAnimation(.snappy(duration: 0.2)) {
                            envelopesExpanded.toggle()
                        }
                    }
                    .accessibilityValue(envelopesExpanded ? "Aberto" : "Fechado")
                    if envelopesExpanded {
                        VStack(spacing: 0) {
                            ForEach(Self.situations) { filter in
                                DrawerItem(filter.drawerLabel, count: count(filter), selected: app.destination == .envelopes && app.envelopesFilter == filter, indented: true, identifier: "nav-envelopes-\(filter.rawValue)") {
                                    app.showEnvelopes(filter)
                                }
                            }
                        }
                        .transition(.opacity)
                    }
                    recents
                }
                .padding(.horizontal, 12)
                .padding(.bottom, 16)
            }
            .scrollIndicators(.hidden)
            footer
        }
        .background {
            UnevenRoundedRectangle(bottomTrailingRadius: Theme.Radius.lg, topTrailingRadius: Theme.Radius.lg)
                .fill(Theme.card)
                .ignoresSafeArea()
        }
        .onAppear {
            envelopesExpanded = app.destination == .envelopes
        }
        .onChange(of: app.destination) { _, destination in
            envelopesExpanded = destination == .envelopes
        }
        .onChange(of: app.isDrawerOpen) { _, open in
            if open {
                Task { await app.loadHome() }
            }
        }
    }

    private func count(_ filter: EnvelopeFilter) -> Int? {
        guard let overview = app.home?.overview else { return nil }
        switch filter {
        case .action: return overview.action
        case .drafts: return overview.drafts
        default: return nil
        }
    }

    /// Como as conversas recentes do Claude: os últimos 5 envelopes, uma linha cada.
    @ViewBuilder
    private var recents: some View {
        if let recent = app.home?.recent, !recent.isEmpty {
            Text("Recentes")
                .font(.caption.weight(.medium))
                .foregroundStyle(Theme.onSurfaceVariant)
                .padding(.horizontal, 16)
                .padding(.top, 24)
                .padding(.bottom, 8)
                .accessibilityAddTraits(.isHeader)
            ForEach(recent.prefix(5)) { row in
                Button {
                    app.push(.envelope(row.id))
                } label: {
                    Text(row.subject)
                        .font(.subheadline)
                        .foregroundStyle(Theme.onSurface)
                        .lineLimit(1)
                        .frame(maxWidth: .infinity, alignment: .leading)
                        .padding(.horizontal, 16)
                        .frame(minHeight: 40)
                        .contentShape(Capsule())
                }
                .buttonStyle(DrawerItemStyle())
                .accessibilityHint("Abre o envelope")
            }
        }
    }

    /// Pé: Configurações e a conta (avatar, nome e a empresa ou o papel), acima de uma linha.
    private var footer: some View {
        VStack(alignment: .leading, spacing: 4) {
            RowDivider(leading: 0)
                .padding(.bottom, 8)
            DrawerItem("Configurações", symbol: "gearshape", selected: app.destination == .settings, identifier: "nav-settings") {
                app.openSettings()
            }
            if let me = app.me {
                Button {
                    app.openSettings()
                } label: {
                    HStack(spacing: 12) {
                        Avatar(me.user.name, colorIndex: 0, size: 32)
                        VStack(alignment: .leading, spacing: 0) {
                            Text(me.user.name)
                                .font(.subheadline.weight(.medium))
                                .foregroundStyle(Theme.onSurface)
                                .lineLimit(1)
                            Text(me.account.name ?? me.user.roleLabel)
                                .font(.caption)
                                .foregroundStyle(Theme.onSurfaceVariant)
                                .lineLimit(1)
                        }
                        .frame(maxWidth: .infinity, alignment: .leading)
                    }
                    .padding(.horizontal, 12)
                    .frame(minHeight: 52)
                    .contentShape(Capsule())
                }
                .buttonStyle(DrawerItemStyle())
                .accessibilityHint("Abre Configurações")
                .accessibilityIdentifier("nav-account")
            }
        }
        .padding(.horizontal, 12)
        .padding(.bottom, 8)
    }
}

/// Item da gaveta: pílula de 48, ícone de 24 a 12 do texto 14/20; o da página atual no contêiner do primary.
struct DrawerItem: View {
    let title: String
    var symbol: String?
    var count: Int?
    let selected: Bool
    var chevron: String?
    var indented = false
    var identifier: String
    let action: () -> Void

    init(_ title: String, symbol: String? = nil, count: Int? = nil, selected: Bool, chevron: String? = nil, indented: Bool = false, identifier: String, action: @escaping () -> Void) {
        self.title = title
        self.symbol = symbol
        self.count = count
        self.selected = selected
        self.chevron = chevron
        self.indented = indented
        self.identifier = identifier
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            HStack(spacing: 12) {
                if let symbol {
                    Image(systemName: symbol)
                        .font(.system(size: 20))
                        .foregroundStyle(selected ? Theme.onPrimaryContainer : Theme.onSurfaceVariant)
                        .frame(width: 24)
                        .accessibilityHidden(true)
                }
                Text(title)
                    .font(.subheadline.weight(selected ? .semibold : .regular))
                    .foregroundStyle(selected ? Theme.onPrimaryContainer : Theme.onSurface)
                    .lineLimit(1)
                    .frame(maxWidth: .infinity, alignment: .leading)
                if let count, count > 0 {
                    Text("\(count)")
                        .font(.caption.weight(.medium))
                        .monospacedDigit()
                        .foregroundStyle(selected ? Theme.onPrimaryContainer : Theme.onSurfaceVariant)
                }
                if let chevron {
                    Image(systemName: chevron)
                        .font(.system(size: 12, weight: .semibold))
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .accessibilityHidden(true)
                }
            }
            .padding(.leading, indented ? 52 : 16)
            .padding(.trailing, 16)
            .frame(minHeight: indented ? 40 : 48)
            .background(Capsule().fill(selected ? Theme.primaryContainer : Color.clear))
            .contentShape(Capsule())
        }
        .buttonStyle(DrawerItemStyle())
        .accessibilityLabel(count.map { $0 > 0 ? "\(title), \($0)" : title } ?? title)
        .accessibilityAddTraits(selected ? .isSelected : [])
        .accessibilityIdentifier(identifier)
    }
}

/// O toque dos itens da gaveta: a camada de estado em pílula.
struct DrawerItemStyle: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .background(Capsule().fill(Theme.onSurface.opacity(configuration.isPressed ? 0.08 : 0)))
            .animation(.easeOut(duration: 0.12), value: configuration.isPressed)
    }
}

extension EnvelopeFilter {
    /// O nome da situação na gaveta e no título da lista (o do web).
    var drawerLabel: String {
        switch self {
        case .all: return "Todos"
        case .action: return "Aguardando você"
        case .drafts: return "Rascunhos"
        case .waiting: return "Em curso"
        case .completed: return "Concluídos"
        case .ended: return "Encerrados"
        }
    }

    /// O título da página Envelopes com a situação escolhida.
    var pageTitle: String {
        self == .all ? "Envelopes" : drawerLabel
    }
}
