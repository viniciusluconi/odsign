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
/// confirmação antes).
struct NotificationsView: View {
    @Environment(AppModel.self) private var app
    @State private var model = NotificationsModel()
    /// Aviso a excluir, esperando a confirmação.
    @State private var deleting: AppNotification?
    @State private var confirmDeleteRead = false

    var body: some View {
        @Bindable var app = app
        NavigationStack(path: $app.notificationsPath) {
            List {
                Picker("Mostrar", selection: $model.filter) {
                    ForEach(NotificationFilter.allCases) { filter in
                        Text(filter.label).tag(filter)
                    }
                }
                .pickerStyle(.segmented)
                .listRowSeparator(.hidden)
                .listRowBackground(Color.clear)
                if let error = model.error {
                    NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                        Task { await model.load(app) }
                    }
                    .listRowSeparator(.hidden)
                    .listRowBackground(Color.clear)
                }
                ForEach(model.items) { item in
                    Button {
                        open(item)
                    } label: {
                        NotificationRow(item: item)
                    }
                    .buttonStyle(.plain)
                    .listRowSeparatorTint(Theme.linhaTabela)
                    .swipeActions(edge: .leading) {
                        Button {
                            Task { await model.apply(item.read ? .unread : .read, ids: [item.id], app) }
                        } label: {
                            Label { Text(item.read ? "Não lida" : "Lida") } icon: { Icon.image("MailCheck") }
                        }
                        .tint(Theme.accent)
                    }
                    .swipeActions(edge: .trailing) {
                        // Sem o role .destructive: a linha só sai depois da confirmação.
                        Button {
                            deleting = item
                        } label: {
                            Label { Text("Excluir") } icon: { Icon.image("Trash2") }
                        }
                        .tint(Theme.danger600)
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
                            confirmDeleteRead = true
                        } label: {
                            Label { Text("Excluir lidas") } icon: { Icon.image("Trash2") }
                        }
                    } label: {
                        Icon("MoreHorizontal", size: 24)
                    }
                    .accessibilityLabel("Mais ações")
                }
            }
            .alert("Excluir a notificação?", isPresented: Binding(get: { deleting != nil }, set: { if !$0 { deleting = nil } }), presenting: deleting) { item in
                Button("Excluir", role: .destructive) {
                    Task { await model.apply(.delete, ids: [item.id], app) }
                }
                Button("Cancelar", role: .cancel) {}
            } message: { _ in
                Text("Ela sai da lista de vez.")
            }
            .alert("Excluir as notificações lidas?", isPresented: $confirmDeleteRead) {
                Button("Excluir", role: .destructive) {
                    Task { await model.apply(.delete, ids: nil, app) }
                }
                Button("Cancelar", role: .cancel) {}
            } message: {
                Text("Todas as lidas saem da lista de vez.")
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

    private func open(_ item: AppNotification) {
        if !item.read {
            Task { await model.apply(.read, ids: [item.id], app) }
        }
        if let id = item.envelopeId {
            app.notificationsPath.append(EnvelopeRoute(id: id))
        }
    }
}

struct NotificationRow: View {
    let item: AppNotification

    var body: some View {
        HStack(alignment: .top, spacing: 12) {
            let colors = Theme.colors(item.notificationTone)
            Icon(item.iconName, size: 20)
                .foregroundStyle(colors.foreground)
                .frame(width: 40, height: 40)
                .background(Circle().fill(colors.background))
            VStack(alignment: .leading, spacing: 4) {
                Text(item.title)
                    .font(.subheadline.weight(.bold))
                    .foregroundStyle(Theme.ink900)
                    .multilineTextAlignment(.leading)
                if let detail = item.body {
                    Text(detail)
                        .font(.subheadline)
                        .foregroundStyle(Theme.ink700)
                        .multilineTextAlignment(.leading)
                }
                Text(Formatting.relative(item.createdAt))
                    .font(.caption.weight(.medium))
                    .foregroundStyle(Theme.ink500)
            }
            Spacer(minLength: 0)
            if !item.read {
                Circle()
                    .fill(Theme.accent)
                    .frame(width: 8, height: 8)
                    .padding(.top, 6)
                    .accessibilityLabel("Não lida")
            }
        }
        .padding(.vertical, 6)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }
}
