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

/// Notificações: os avisos dos envelopes (os mesmos do sino do site), com lida, não lida e excluir (de vez, com a
/// confirmação na janela do M3 antes).
struct NotificationsView: View {
    @Environment(AppModel.self) private var app
    @State private var model = NotificationsModel()

    var body: some View {
        @Bindable var app = app
        NavigationStack(path: $app.notificationsPath) {
            List {
                SegmentedButtons(options: NotificationFilter.allCases, selection: $model.filter) { $0.label }
                    .padding(.horizontal, Theme.margin)
                    .listRowInsets(EdgeInsets())
                    .listRowSeparator(.hidden)
                    .listRowBackground(Theme.surface)
                if let error = model.error {
                    NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                        Task { await model.load(app) }
                    }
                    .listRowInsets(EdgeInsets(top: 8, leading: Theme.margin, bottom: 8, trailing: Theme.margin))
                    .listRowSeparator(.hidden)
                    .listRowBackground(Theme.surface)
                }
                ForEach(model.items) { item in
                    Button {
                        open(item)
                    } label: {
                        NotificationRow(item: item)
                    }
                    .buttonStyle(.listRow)
                    .listRowInsets(EdgeInsets())
                    .listRowBackground(item.read ? Theme.surface : Theme.surfaceContainerLowest)
                    .listRowSeparatorTint(Theme.outlineVariant)
                    .swipeActions(edge: .leading) {
                        Button {
                            Task { await model.apply(item.read ? .unread : .read, ids: [item.id], app) }
                        } label: {
                            Label { Text(item.read ? "Não lida" : "Lida") } icon: { Icon.image("MailCheck") }
                        }
                        .tint(Theme.primary)
                    }
                    .swipeActions(edge: .trailing) {
                        // Sem o role .destructive: a linha só sai depois da confirmação.
                        Button {
                            confirmDelete(item)
                        } label: {
                            Label { Text("Excluir") } icon: { Icon.image("Trash2") }
                        }
                        .tint(Theme.error)
                    }
                    .onAppear {
                        if item.id == model.items.last?.id {
                            Task { await model.loadMore(app) }
                        }
                    }
                }
                if model.loadingMore {
                    CircularProgress(size: 32)
                        .frame(maxWidth: .infinity)
                        .listRowSeparator(.hidden)
                        .listRowBackground(Theme.surface)
                }
            }
            .listStyle(.plain)
            .scrollContentBackground(.hidden)
            .background(Theme.surface)
            .overlay {
                if model.loading && model.items.isEmpty {
                    LoadingView()
                } else if model.items.isEmpty && model.error == nil {
                    EmptyStateView(icon: "Bell", title: emptyTitle, message: "Os avisos de assinaturas, recusas e prazos dos seus envelopes aparecem aqui.")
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
                            Label { Text("Marcar todas como lidas") } icon: { Icon.image("CheckCheck") }
                        }
                        Button(role: .destructive) {
                            app.dialog = DialogRequest(title: "Excluir as notificações lidas?", message: "Todas as lidas saem da lista de vez.", icon: "Trash2", confirmTitle: "Excluir", destructive: true) {
                                Task { await model.apply(.delete, ids: nil, app) }
                            }
                        } label: {
                            Label { Text("Excluir lidas") } icon: { Icon.image("Trash2") }
                        }
                    } label: {
                        Icon("MoreHorizontal", size: 24)
                            .foregroundStyle(Theme.onSurfaceVariant)
                            .frame(width: 40, height: 40)
                            .contentShape(Circle())
                    }
                    .accessibilityLabel("Mais ações")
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
        app.dialog = DialogRequest(title: "Excluir a notificação?", message: "Ela sai da lista de vez.", icon: "Trash2", confirmTitle: "Excluir", destructive: true) {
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

/// Item de lista do aviso: ícone no círculo da cor do tom, título, texto, quando e o ponto de não lida.
struct NotificationRow: View {
    let item: AppNotification

    var body: some View {
        HStack(alignment: .top, spacing: 16) {
            let colors = Theme.colors(item.notificationTone)
            Icon(item.iconName, size: 24)
                .foregroundStyle(colors.foreground)
                .frame(width: 40, height: 40)
                .background(Circle().fill(colors.background))
            VStack(alignment: .leading, spacing: 2) {
                Text(item.title)
                    .textStyle(item.read ? .bodyLarge : .titleMedium)
                    .foregroundStyle(Theme.onSurface)
                    .multilineTextAlignment(.leading)
                if let detail = item.body {
                    Text(detail)
                        .textStyle(.bodyMedium)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .multilineTextAlignment(.leading)
                }
                Text(Formatting.relative(item.createdAt))
                    .textStyle(.labelSmall)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .padding(.top, 2)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            if !item.read {
                Circle()
                    .fill(Theme.primary)
                    .frame(width: 8, height: 8)
                    .padding(.top, 8)
                    .accessibilityLabel("Não lida")
            }
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }
}
