import ODSignCore
import SwiftUI

@Observable
@MainActor
final class NotificationsModel {
    private(set) var list = PagedList<AppNotification, NotificationFilter>()
    var filter: NotificationFilter = .all
    var error: String?

    var items: [AppNotification] { list.items }
    /// Até a aba que está na tela chegar: a resposta da outra não encerra a espera.
    var loading: Bool { !list.answered && error == nil }
    var loadingMore: Bool { list.loadingMore }

    /// Ao voltar do envelope de um aviso, a pessoa continua onde estava; puxar para atualizar recomeça do topo.
    func load(_ app: AppModel, fromTheTop: Bool = false) async {
        let filter = filter
        list.want(filter)
        if !list.answered && !fromTheTop {
            error = nil
        }
        do {
            var summary = app.summary
            let fetch = { (cursor: String?) in
                let page = try await app.api.notifications(filter: filter, cursor: cursor)
                summary = page.summary
                return page.slice
            }
            if fromTheTop {
                list.first(filter, try await fetch(nil))
            } else {
                list.replace(with: try await list.reloaded(filter, fetch: fetch))
            }
            app.summary = summary
            if list.wanted == filter {
                error = nil
            }
        } catch is CancellationError {
            // Saiu da página antes da resposta: ao voltar, ela é pedida de novo.
        } catch {
            let text = app.message(for: error)
            if list.fail(filter) {
                self.error = text
            }
        }
    }

    /// A página seguinte da aba que está na tela (a que chega depois de trocar de aba é descartada).
    func loadMore(_ app: AppModel) async {
        guard let filter = list.wanted, let cursor = list.nextToAsk else { return }
        list.ask(cursor)
        do {
            list.more(filter, cursor, try await app.api.notifications(filter: filter, cursor: cursor).slice)
        } catch {
            let text = app.message(for: error)
            if list.fail(filter) {
                self.error = text
            }
        }
    }

    /// Abriu a página: o número do sino e do ícone do app zera (os avisos continuam não lidos).
    func markSeen(_ app: AppModel) async {
        guard app.summary.unseen > 0, let summary = try? await app.api.markNotificationsSeen() else { return }
        app.summary = summary
        await app.updateBadge()
    }

    func apply(_ action: NotificationAction, ids: [Int]?, _ app: AppModel) async {
        let shown = filter, before = items
        list.items = action.applied(to: items, ids: ids, filter: filter)
        do {
            let update = try await app.api.updateNotifications(action, ids: ids)
            app.summary = update.data
            await app.updateBadge()
        } catch {
            app.show(error)
            // O que não mudou no servidor volta ao lugar, também muito abaixo, onde a lista não vem de novo.
            if filter == shown {
                let known = Set(before.map(\.id))
                list.items = before + items.filter { !known.contains($0.id) }
            }
            await load(app)
        }
    }
}

/// Notificações (a página do sino): o título com o ⋮ (Marcar todas como lidas, Excluir lidas), as abas de página Todas e
/// Não lidas e os avisos em linhas, com o ícone no círculo cinza-claro, o título, o texto, o quando e o ponto de não
/// lida; lida, não lida e Excluir pelo gesto e pelo toque longo (Excluir sempre com a confirmação antes; é definitivo).
struct NotificationsView: View {
    @Environment(AppModel.self) private var app
    @State private var model = NotificationsModel()

    var body: some View {
        @Bindable var model = model
        List {
            PageHeader("Notificações") {
                moreMenu
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .plainRow()
            PageTabs(options: NotificationFilter.allCases, selection: $model.filter, label: \.label) { filter in
                filter == .unread ? app.summary.unread : nil
            }
            .plainRow()
            if let error = model.error {
                Callout(error, actionTitle: "Tentar de novo") {
                    Task { await model.load(app) }
                }
                .padding(.horizontal, Theme.pageMargin)
                .padding(.vertical, 8)
                .plainRow()
            }
            if model.items.isEmpty && model.loading {
                LoadingView()
                    .plainRow()
            } else if model.list.isEmpty {
                EmptyState(symbol: model.filter == .unread ? "checkmark.circle" : "bell", title: emptyTitle, message: "Os avisos de assinaturas, recusas e prazos dos seus envelopes aparecem aqui.")
                    .plainRow()
            }
            ForEach(model.items) { item in
                Button {
                    open(item)
                } label: {
                    NotificationRow(item: item)
                }
                .buttonStyle(RowButtonStyle())
                .listRowInsets(EdgeInsets())
                .listRowBackground(Theme.canvas)
                .listRowSeparatorTint(Theme.outlineVariant)
                .alignmentGuide(.listRowSeparatorLeading) { _ in 72 }
                .swipeActions(edge: .leading) {
                    Button {
                        Task { await model.apply(item.read ? .unread : .read, ids: [item.id], app) }
                    } label: {
                        OutlineLabel(item.read ? "Não lida" : "Lida", symbol: item.read ? "envelope.badge" : "envelope.open")
                    }
                    .tint(Theme.primary)
                }
                .swipeActions(edge: .trailing) {
                    // Sem o role .destructive: a linha só sai depois da confirmação.
                    Button {
                        confirmDelete(item)
                    } label: {
                        OutlineLabel("Excluir", symbol: "trash")
                    }
                    .tint(Theme.danger)
                }
                .contextMenu {
                    Button {
                        Task { await model.apply(item.read ? .unread : .read, ids: [item.id], app) }
                    } label: {
                        Label(item.read ? "Marcar como não lida" : "Marcar como lida", systemImage: item.read ? "envelope.badge" : "envelope.open")
                    }
                    Button(role: .destructive) {
                        confirmDelete(item)
                    } label: {
                        Label("Excluir", systemImage: "trash")
                    }
                }
                .onAppear {
                    if item.id == model.items.last?.id {
                        Task { await model.loadMore(app) }
                    }
                }
            }
            if model.loadingMore {
                ProgressView()
                    .tint(Theme.accent)
                    .frame(maxWidth: .infinity)
                    .padding(.vertical, 12)
                    .plainRow()
            }
        }
        .listStyle(.plain)
        .scrollContentBackground(.hidden)
        .environment(\.defaultMinListRowHeight, 1)
        .animation(.default, value: model.items)
        .refreshable { await model.load(app, fromTheTop: true) }
        .task {
            await model.load(app)
            await model.markSeen(app)
        }
        .onChange(of: model.filter) { _, _ in
            Task { await model.load(app) }
        }
        .workspacePage()
    }

    private var moreMenu: some View {
        Menu {
            Button {
                Task { await model.apply(.read, ids: nil, app) }
            } label: {
                Label("Marcar todas como lidas", systemImage: "checkmark.circle")
            }
            .disabled(app.summary.unread == 0)
            Button(role: .destructive) {
                app.dialog = DialogRequest(title: "Excluir as notificações lidas?", message: "Todas as lidas saem da lista de vez.", confirmTitle: "Excluir", destructive: true) {
                    Task { await model.apply(.delete, ids: nil, app) }
                }
            } label: {
                Label("Excluir lidas", systemImage: "trash")
            }
        } label: {
            Image(systemName: "ellipsis")
                .font(.system(size: 18, weight: .medium))
                .foregroundStyle(Theme.onSurfaceVariant)
                .frame(width: 40, height: 40)
                .contentShape(Circle())
        }
        .accessibilityLabel("Mais ações")
        .accessibilityIdentifier("notifications-more")
    }

    private var emptyTitle: String {
        switch model.filter {
        case .all: return "Nenhuma notificação"
        case .unread: return "Tudo lido por aqui"
        }
    }

    private func confirmDelete(_ item: AppNotification) {
        app.dialog = DialogRequest(title: "Excluir a notificação?", message: "Ela sai da lista de vez.", confirmTitle: "Excluir", destructive: true) {
            Task { await model.apply(.delete, ids: [item.id], app) }
        }
    }

    private func open(_ item: AppNotification) {
        if !item.read {
            Task { await model.apply(.read, ids: [item.id], app) }
        }
        if let id = item.envelopeId {
            app.push(.envelope(id))
        }
    }
}

/// Linha do aviso: o ícone no círculo cinza-claro, o título (mais forte se não lida), o texto, o quando e o ponto de não
/// lida no primary.
struct NotificationRow: View {
    let item: AppNotification

    var body: some View {
        HStack(alignment: .top, spacing: 16) {
            IconCircle(item.symbol)
            VStack(alignment: .leading, spacing: 4) {
                Text(item.title)
                    .font(.subheadline.weight(item.read ? .regular : .semibold))
                    .foregroundStyle(Theme.onSurface)
                    .multilineTextAlignment(.leading)
                    .fixedSize(horizontal: false, vertical: true)
                if let detail = item.body {
                    Text(detail)
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .lineLimit(3)
                        .multilineTextAlignment(.leading)
                }
                Text(Formatting.relative(item.createdAt))
                    .font(.caption)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            Circle()
                .fill(Theme.primary)
                .frame(width: 8, height: 8)
                .opacity(item.read ? 0 : 1)
                .padding(.top, 6)
                .accessibilityHidden(true)
        }
        .padding(.horizontal, Theme.pageMargin)
        .padding(.vertical, 14)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
        .accessibilityValue(item.read ? "" : "Não lida")
    }
}

/// Rótulo das ações de deslizar, onde o sistema troca sozinho o símbolo pela versão preenchida: aqui ele fica em
/// contorno, como no resto do app.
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

extension View {
    /// Linha da lista sem fundo próprio, sem linha e sem margens (cabeçalho, abas, avisos e estados da página).
    func plainRow() -> some View {
        listRowInsets(EdgeInsets())
            .listRowBackground(Color.clear)
            .listRowSeparator(.hidden)
    }
}
