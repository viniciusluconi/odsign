import ODSignCore
import SwiftUI

@Observable
@MainActor
final class NotificationsModel {
    var items: [AppNotification] = []
    var next: String?
    var filter: NotificationFilter = .all
    var error: String?
    var loading = false
    var loadingMore = false

    func load(_ app: AppModel) async {
        loading = items.isEmpty
        defer { loading = false }
        do {
            let page = try await app.api.notifications(filter: filter)
            items = page.data
            next = page.next
            app.summary = page.summary
            error = nil
        } catch {
            self.error = app.message(for: error)
        }
    }

    func loadMore(_ app: AppModel) async {
        guard let cursor = next, !loadingMore else { return }
        loadingMore = true
        defer { loadingMore = false }
        do {
            let page = try await app.api.notifications(filter: filter, cursor: cursor)
            let known = Set(items.map(\.id))
            items.append(contentsOf: page.data.filter { !known.contains($0.id) })
            next = page.next
        } catch {
            self.error = app.message(for: error)
        }
    }

    /// Abriu a aba: o número da aba e do ícone do app zera (os avisos continuam não lidos).
    func markSeen(_ app: AppModel) async {
        guard app.summary.unseen > 0, let summary = try? await app.api.markNotificationsSeen() else { return }
        app.summary = summary
        await app.updateBadge()
    }

    func apply(_ action: NotificationAction, ids: [Int]?, _ app: AppModel) async {
        items = action.applied(to: items, ids: ids, filter: filter)
        do {
            let update = try await app.api.updateNotifications(action, ids: ids)
            app.summary = update.data
            await app.updateBadge()
        } catch {
            app.show(error)
            await load(app)
        }
    }
}

/// Notificações: os avisos dos envelopes (os mesmos do sino do site), na lista simples como a do Mail: o ponto de não
/// lida à esquerda, deslizar para marcar como lida ou excluir (de vez, com a confirmação antes) e o menu da barra para
/// todas de uma vez.
struct NotificationsView: View {
    @Environment(AppModel.self) private var app
    @State private var model = NotificationsModel()

    var body: some View {
        @Bindable var app = app
        NavigationStack(path: $app.notificationsPath) {
            List {
                ChipBar(options: NotificationFilter.allCases, selection: $model.filter, label: \.label) { filter in
                    filter == .unread ? app.summary.unread : nil
                }
                .bareRow()
                if let error = model.error {
                    NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                        Task { await model.load(app) }
                    }
                    .bareRow(top: 6, bottom: 6, horizontal: Theme.margin)
                }
                ForEach(model.items) { item in
                    Button {
                        open(item)
                    } label: {
                        NotificationRow(item: item)
                    }
                    .listRowInsets(EdgeInsets(top: 10, leading: 8, bottom: 10, trailing: Theme.margin))
                    .swipeActions(edge: .leading) {
                        Button {
                            Task { await model.apply(item.read ? .unread : .read, ids: [item.id], app) }
                        } label: {
                            Label(item.read ? "Não lida" : "Lida", systemImage: item.read ? "envelope.badge" : "envelope.open")
                        }
                        .tint(Theme.accent)
                    }
                    .swipeActions(edge: .trailing) {
                        // Sem o role .destructive: a linha só sai depois da confirmação.
                        Button {
                            confirmDelete(item)
                        } label: {
                            Label("Excluir", systemImage: "trash")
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
                        .frame(maxWidth: .infinity)
                        .listRowSeparator(.hidden)
                }
            }
            .listStyle(.plain)
            .animation(.default, value: model.items)
            .overlay {
                if model.loading && model.items.isEmpty {
                    LoadingView()
                } else if model.items.isEmpty && model.error == nil {
                    EmptyStateView(symbol: model.filter == .unread ? "checkmark.circle" : "bell", title: emptyTitle, message: "Os avisos de assinaturas, recusas e prazos dos seus envelopes aparecem aqui.")
                }
            }
            .refreshable { await model.load(app) }
            .task {
                await model.load(app)
                await model.markSeen(app)
            }
            .onChange(of: model.filter) { _, _ in
                Task { await model.load(app) }
            }
            .navigationTitle("Notificações")
            .toolbar {
                ToolbarItem(placement: .topBarTrailing) {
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
                        Label("Mais ações", systemImage: ToolbarSymbol.more)
                    }
                    .accessibilityIdentifier("notifications-more")
                }
            }
            .navigationDestination(for: EnvelopeRoute.self) { route in
                EnvelopeDetailView(id: route.id)
            }
            .navigationDestination(for: AuditRoute.self) { route in
                AuditView(id: route.id)
            }
        }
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
            app.notificationsPath.append(EnvelopeRoute(id: id))
        }
    }
}

/// Linha do aviso: o ponto de não lida (como no Mail), o símbolo no círculo da cor do tom, o título (em negrito se não
/// lida), o texto e quando.
struct NotificationRow: View {
    let item: AppNotification

    var body: some View {
        HStack(alignment: .top, spacing: 10) {
            Circle()
                .fill(Theme.accent)
                .frame(width: 9, height: 9)
                .padding(.top, 15)
                .opacity(item.read ? 0 : 1)
                .accessibilityLabel("Não lida")
                .accessibilityHidden(item.read)
            TonalIcon(symbol: item.symbol, tone: item.notificationTone, size: 38)
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .firstTextBaseline, spacing: 8) {
                    Text(item.title)
                        .font(.subheadline.weight(item.read ? .regular : .semibold))
                        .foregroundStyle(Color.primary)
                        .multilineTextAlignment(.leading)
                        .frame(maxWidth: .infinity, alignment: .leading)
                    Text(Formatting.relative(item.createdAt))
                        .font(.footnote)
                        .foregroundStyle(Color.secondary)
                }
                if let detail = item.body {
                    Text(detail)
                        .font(.subheadline)
                        .foregroundStyle(Color.secondary)
                        .lineLimit(3)
                        .multilineTextAlignment(.leading)
                }
            }
        }
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }
}
