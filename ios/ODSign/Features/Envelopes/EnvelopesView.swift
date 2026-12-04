import ODSignCore
import SwiftUI

@Observable
@MainActor
final class EnvelopeListModel {
    var items: [EnvelopeRow] = []
    var meta: PageMeta?
    var search = ""
    var error: String?
    var loading = false
    var loadingMore = false
    private var loadedKey: String?

    func reload(_ app: AppModel) async {
        let key = "\(app.envelopesFilter.rawValue)|\(search)"
        loading = items.isEmpty || loadedKey != key
        defer { loading = false }
        do {
            let page = try await app.api.envelopes(filter: app.envelopesFilter, search: search, page: 1)
            if Task.isCancelled {
                return
            }
            items = page.data
            meta = page.meta
            loadedKey = key
            error = nil
        } catch is CancellationError {
            // Nova busca começou antes desta terminar.
        } catch {
            self.error = app.message(for: error)
        }
    }

    func loadMore(_ app: AppModel) async {
        guard let meta, meta.hasMore, !loadingMore else { return }
        loadingMore = true
        defer { loadingMore = false }
        do {
            let page = try await app.api.envelopes(filter: app.envelopesFilter, search: search, page: meta.page + 1)
            let known = Set(items.map(\.id))
            items.append(contentsOf: page.data.filter { !known.contains($0.id) })
            self.meta = page.meta
        } catch {
            self.error = app.message(for: error)
        }
    }
}

/// Envelopes: chips de filtro (os mesmos números do Início), busca por assunto ou destinatário, páginas sob demanda, em
/// itens de lista do M3.
struct EnvelopesView: View {
    @Environment(AppModel.self) private var app
    @State private var model = EnvelopeListModel()

    private struct QueryKey: Equatable {
        let filter: EnvelopeFilter
        let search: String
    }

    var body: some View {
        @Bindable var app = app
        NavigationStack(path: $app.envelopesPath) {
            List {
                // Filtros como primeira linha (uma barra presa acima da lista ficava coberta pelo efeito de borda do iOS 26).
                ChipPicker(options: EnvelopeFilter.allCases, selection: $app.envelopesFilter, label: \.label)
                    .padding(.vertical, 4)
                    .listRowInsets(EdgeInsets())
                    .listRowSeparator(.hidden)
                    .listRowBackground(Theme.surface)
                if let error = model.error {
                    NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                        Task { await model.reload(app) }
                    }
                    .listRowInsets(EdgeInsets(top: 8, leading: Theme.margin, bottom: 8, trailing: Theme.margin))
                    .listRowSeparator(.hidden)
                    .listRowBackground(Theme.surface)
                }
                ForEach(model.items) { row in
                    Button {
                        app.envelopesPath.append(EnvelopeRoute(id: row.id))
                    } label: {
                        EnvelopeRowView(row: row)
                            .padding(.horizontal, 16)
                            .padding(.vertical, 12)
                    }
                    .buttonStyle(.listRow)
                    .listRowInsets(EdgeInsets())
                    .listRowBackground(Theme.surface)
                    .listRowSeparatorTint(Theme.outlineVariant)
                    .onAppear {
                        if row.id == model.items.last?.id {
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
                    EmptyStateView(
                        icon: model.search.isEmpty ? "Inbox" : "Search",
                        title: model.search.isEmpty ? app.envelopesFilter.emptyMessage : "Nada encontrado para “\(model.search)”.",
                        message: model.search.isEmpty ? nil : "Busque pelo assunto ou pelo nome ou e-mail de um destinatário."
                    )
                    .padding(.top, 60)
                }
            }
            .searchable(text: $model.search, prompt: "Assunto, nome ou e-mail")
            .refreshable { await model.reload(app) }
            .task(id: QueryKey(filter: app.envelopesFilter, search: model.search)) {
                if !model.search.isEmpty {
                    try? await Task.sleep(nanoseconds: 350_000_000)
                    if Task.isCancelled { return }
                }
                await model.reload(app)
            }
            .navigationTitle("Envelopes")
            .toolbar {
                if app.me?.user.canSend ?? false {
                    ToolbarItem(placement: .topBarTrailing) {
                        IconButton("Plus", label: "Enviar documento", target: 40) {
                            app.startNewEnvelope()
                        }
                    }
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
}

/// Item de lista do envelope (três linhas do M3): assunto e a data, destinatários, situação, quem está com a vez, o
/// prazo e o andamento.
struct EnvelopeRowView: View {
    let row: EnvelopeRow

    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            HStack(alignment: .firstTextBaseline, spacing: 8) {
                Text(row.subject)
                    .textStyle(.bodyLarge)
                    .foregroundStyle(Theme.onSurface)
                    .lineLimit(2)
                    .multilineTextAlignment(.leading)
                Spacer(minLength: 8)
                Text(Formatting.relative(row.updatedAt))
                    .textStyle(.labelSmall)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
            Text(row.recipients)
                .textStyle(.bodyMedium)
                .foregroundStyle(Theme.onSurfaceVariant)
                .lineLimit(1)
            HStack(spacing: 8) {
                StatusPill(status: row.envelopeStatus, label: row.statusLabel)
                if row.isWaitingForMe {
                    Text("Sua vez de assinar")
                        .textStyle(.labelMedium)
                        .foregroundStyle(Theme.primary)
                } else if let waiting = row.waitingFor {
                    Text("Aguardando \(waiting)")
                        .textStyle(.bodySmall)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .lineLimit(1)
                }
                Spacer(minLength: 0)
                if row.envelopeStatus.isInProgress, Formatting.isExpiringSoon(row.expiresAt), let expiry = Formatting.expiry(row.expiresAt) {
                    Text(expiry)
                        .textStyle(.labelMedium)
                        .foregroundStyle(Theme.warning)
                }
            }
            .padding(.top, 4)
            if row.envelopeStatus.isInProgress {
                LinearProgress(value: row.progress / 100)
                    .padding(.top, 8)
            }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }
}
