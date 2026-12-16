import ODSignCore
import SwiftUI

/// O menu lateral do web como gaveta, no estilo do app do Claude (docs/modulos/app-menu-e-configuracoes.md): o logotipo,
/// Enviar documento, Início, Envelopes (com as situações e as pastas na própria lista), Aceite via WhatsApp, Plano e
/// cobrança (só o administrador, na página do site), Modelos, Contatos e Relatórios (fora do plano, com o cadeado e o
/// nome do plano) e, no pé, Configurações e a conta. Cada escolha fecha a gaveta primeiro e só depois troca a página.
struct DrawerView: View {
    @Environment(AppModel.self) private var app
    @State private var envelopesExpanded = false

    /// As situações na ordem do menu do web (Aguardando você e Encerrados seguem pelo Início e pela busca).
    static let situations: [EnvelopeFilter] = [.all, .drafts, .waiting, .completed]

    var body: some View {
        VStack(alignment: .leading, spacing: 0) {
            ScrollView {
                VStack(alignment: .leading, spacing: 2) {
                    BrandLogo(height: 28)
                        .padding(.horizontal, 16)
                        .padding(.top, 20)
                        .padding(.bottom, 24)
                    if canSend {
                        Button {
                            app.fromDrawer { app.startNewEnvelope() }
                        } label: {
                            ButtonLabel("Enviar documento", symbol: "paperplane.fill")
                        }
                        .pill(.filled, fullWidth: true)
                        .accessibilityIdentifier("nav-send")
                        .padding(.bottom, 14)
                    }
                    DrawerItem("Início", symbol: "house", selected: app.destination == .home, identifier: "nav-home") {
                        app.fromDrawer { app.navigate(to: .home) }
                    }
                    DrawerItem("Envelopes", symbol: "doc.text", selected: app.destination == .envelopes && !envelopesExpanded, chevron: envelopesExpanded ? "chevron.up" : "chevron.down", identifier: "nav-envelopes") {
                        withAnimation(.snappy(duration: 0.2)) {
                            envelopesExpanded.toggle()
                        }
                    }
                    .accessibilityValue(envelopesExpanded ? "Aberto" : "Fechado")
                    if envelopesExpanded {
                        envelopeList
                            .transition(.opacity)
                    }
                    if let me = app.me, me.showsWhatsAppSigning, let item = me.features?.whatsappSigning {
                        DrawerItem("Aceite via WhatsApp", symbol: "brand-whatsapp", selected: app.destination == .whatsapp, locked: item.available ? nil : item.locked, identifier: "nav-whatsapp") {
                            if let plan = item.locked, !item.available {
                                app.explainLocked("O aceite via WhatsApp faz parte do plano \(plan).")
                            } else {
                                app.fromDrawer { app.navigate(to: .whatsapp) }
                            }
                        }
                    }
                    if app.me?.links.plan != nil {
                        DrawerItem("Plano e cobrança", symbol: "creditcard", selected: false, external: true, identifier: "nav-plan") {
                            app.fromDrawer { app.openPlan() }
                        }
                    }
                    feature("Modelos", symbol: "doc.on.doc", state: app.me?.features?.templates, destination: .templates, explanation: "Os modelos fazem", identifier: "nav-templates")
                    feature("Contatos", symbol: "person.2", state: app.me?.features?.contacts, destination: .contacts, explanation: "Os contatos fazem", identifier: "nav-contacts")
                    feature("Relatórios", symbol: "chart.bar", state: app.me?.features?.reports, destination: .reports, explanation: "Os relatórios fazem", identifier: "nav-reports")
                }
                .padding(.horizontal, 12)
                .padding(.bottom, 16)
            }
            .scrollIndicators(.hidden)
            footer
        }
        .onAppear {
            envelopesExpanded = app.destination == .envelopes
        }
        .onChange(of: app.destination) { _, destination in
            envelopesExpanded = destination == .envelopes
        }
        .onChange(of: app.isDrawerOpen) { _, open in
            if open {
                Task {
                    await app.loadHome()
                    await app.loadFolders()
                }
            }
        }
    }

    private var canSend: Bool { app.me?.user.canSend ?? false }

    /// Todos, Rascunhos com o número, Em curso, Concluídos e as pastas da pessoa.
    private var envelopeList: some View {
        VStack(spacing: 2) {
            ForEach(Self.situations) { filter in
                DrawerItem(filter.drawerLabel, count: filter == .drafts ? app.home?.overview.drafts : nil, selected: app.destination == .envelopes && app.envelopesScope == .situation(filter), indented: true, identifier: "nav-envelopes-\(filter.rawValue)") {
                    app.fromDrawer { app.showEnvelopes(filter) }
                }
            }
            ForEach(app.folders) { folder in
                DrawerItem(folder.name, symbol: "folder", count: folder.count, selected: app.destination == .envelopes && app.envelopesScope.folderId == folder.id, indented: true, identifier: "nav-folder-\(folder.id)") {
                    app.fromDrawer { app.showFolder(folder) }
                }
            }
        }
    }

    /// Modelos, Contatos e Relatórios: disponível abre a página; fora do plano, o cadeado com o nome do plano e o toque
    /// explica; sem a funcionalidade, o item não aparece.
    @ViewBuilder
    private func feature(_ title: String, symbol: String, state: FeatureState?, destination: AppDestination, explanation: String, identifier: String) -> some View {
        if let state, state.isListed {
            DrawerItem(title, symbol: symbol, selected: app.destination == destination, locked: state.available ? nil : state.locked, identifier: identifier) {
                if let plan = state.locked, !state.available {
                    app.explainLocked("\(explanation) parte do plano \(plan).")
                } else {
                    app.fromDrawer { app.navigate(to: destination) }
                }
            }
        }
    }

    /// Pé: Configurações e a conta (avatar, nome e a empresa ou o papel), acima de uma linha.
    private var footer: some View {
        VStack(alignment: .leading, spacing: 4) {
            RowDivider(leading: 0)
                .padding(.bottom, 8)
            DrawerItem("Configurações", symbol: "gearshape", selected: app.destination == .settings, identifier: "nav-settings") {
                app.fromDrawer { app.openSettings() }
            }
            if let me = app.me {
                Button {
                    app.fromDrawer { app.openSettings() }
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

/// Item da gaveta: pílula de 48, ícone de 24 a 12 do texto 14/20; o da página atual no contêiner do primary. Fora do
/// plano, o cadeado e o nome do plano à direita; o que abre fora do app, o ↗.
struct DrawerItem: View {
    let title: String
    var symbol: String?
    var count: Int?
    let selected: Bool
    var chevron: String?
    var indented = false
    var locked: String?
    var external = false
    var identifier: String
    let action: () -> Void

    init(_ title: String, symbol: String? = nil, count: Int? = nil, selected: Bool, chevron: String? = nil, indented: Bool = false, locked: String? = nil, external: Bool = false, identifier: String, action: @escaping () -> Void) {
        self.title = title
        self.symbol = symbol
        self.count = count
        self.selected = selected
        self.chevron = chevron
        self.indented = indented
        self.locked = locked
        self.external = external
        self.identifier = identifier
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            HStack(spacing: 12) {
                if let symbol {
                    SymbolImage(symbol)
                        .font(.system(size: indented ? 17 : 20))
                        .foregroundStyle(selected ? Theme.onPrimaryContainer : Theme.onSurfaceVariant)
                        .frame(width: 24)
                }
                Text(title)
                    .font(.subheadline.weight(selected ? .semibold : .regular))
                    .foregroundStyle(selected ? Theme.onPrimaryContainer : Theme.onSurface)
                    .lineLimit(1)
                    .frame(maxWidth: .infinity, alignment: .leading)
                if let locked {
                    HStack(spacing: 4) {
                        Image(systemName: "lock")
                            .font(.system(size: 12, weight: .medium))
                        Text(locked)
                            .lineLimit(1)
                    }
                    .font(.caption.weight(.medium))
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .accessibilityHidden(true)
                } else if let count, count > 0 {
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
                } else if external {
                    Image(systemName: "arrow.up.forward")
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
        .accessibilityLabel(accessibilityText)
        .accessibilityHint(external ? "Abre a página do site" : "")
        .accessibilityAddTraits(selected ? .isSelected : [])
        .accessibilityIdentifier(identifier)
    }

    private var accessibilityText: String {
        if let locked {
            return "\(title), disponível no plano \(locked)"
        }
        if let count, count > 0 {
            return "\(title), \(count)"
        }
        return title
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

extension EnvelopeScope {
    /// O título da lista: a situação ou o nome da pasta.
    var pageTitle: String {
        switch self {
        case .situation(let filter): return filter.pageTitle
        case .folder(_, let name): return name
        }
    }

    var emptyMessage: String {
        switch self {
        case .situation(let filter): return filter.emptyMessage
        case .folder: return "Nenhum envelope nesta pasta."
        }
    }
}
