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

/// Envelopes: filtros (os mesmos números do Início), busca por assunto ou destinatário, páginas sob demanda.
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
                FilterBar(selection: $app.envelopesFilter)
                    .listRowInsets(EdgeInsets())
                    .listRowSeparator(.hidden)
                    .listRowBackground(Color.clear)
                if let error = model.error {
                    NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                        Task { await model.reload(app) }
                    }
                    .listRowSeparator(.hidden)
                    .listRowBackground(Color.clear)
                }
                ForEach(model.items) { row in
                    NavigationLink(value: EnvelopeRoute(id: row.id)) {
                        EnvelopeRowView(row: row)
                    }
                    .listRowSeparatorTint(Theme.linhaTabela)
                    .onAppear {
                        if row.id == model.items.last?.id {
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
                    EmptyStateView(
                        symbol: model.search.isEmpty ? "inbox" : "search",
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
                        Button {
                            app.startNewEnvelope()
                        } label: {
                            Icon("add", size: 24)
                        }
                        .accessibilityLabel("Enviar documento")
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

/// Filtros em pílulas roláveis.
struct FilterBar: View {
    @Binding var selection: EnvelopeFilter

    var body: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 8) {
                ForEach(EnvelopeFilter.allCases) { filter in
                    Button {
                        selection = filter
                    } label: {
                        Text(filter.label)
                            .font(Theme.label(14))
                            .foregroundStyle(selection == filter ? Color.white : Theme.ink900)
                            .padding(.horizontal, 14)
                            .padding(.vertical, 8)
                            .background(Capsule().fill(selection == filter ? Theme.accent : Color.white))
                            .overlay(Capsule().stroke(selection == filter ? Theme.accent : Theme.linha, lineWidth: 1))
                    }
                    .buttonStyle(.plain)
                    .accessibilityAddTraits(selection == filter ? .isSelected : [])
                }
            }
            .padding(.horizontal, 16)
            .padding(.vertical, 10)
        }
    }
}

/// Linha da lista: assunto, destinatários, situação, quem está com a vez e o prazo.
struct EnvelopeRowView: View {
    let row: EnvelopeRow

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            HStack(alignment: .firstTextBaseline, spacing: 8) {
                Text(row.subject)
                    .font(Theme.strong(16))
                    .foregroundStyle(Theme.ink900)
                    .lineLimit(2)
                Spacer(minLength: 8)
                Text(Formatting.relative(row.updatedAt))
                    .font(Theme.label(12, relativeTo: .caption))
                    .foregroundStyle(Theme.ink500)
            }
            Text(row.recipients)
                .font(Theme.body(14))
                .foregroundStyle(Theme.ink700)
                .lineLimit(1)
            HStack(spacing: 8) {
                StatusPill(status: row.envelopeStatus, label: row.statusLabel)
                if row.isWaitingForMe {
                    Text("Sua vez de assinar")
                        .font(Theme.strong(13, relativeTo: .footnote))
                        .foregroundStyle(Theme.accent)
                } else if let waiting = row.waitingFor {
                    Text("Aguardando \(waiting)")
                        .font(Theme.label(13, relativeTo: .footnote))
                        .foregroundStyle(Theme.ink700)
                        .lineLimit(1)
                }
                Spacer(minLength: 0)
                if row.envelopeStatus.isInProgress, Formatting.isExpiringSoon(row.expiresAt), let expiry = Formatting.expiry(row.expiresAt) {
                    Text(expiry)
                        .font(Theme.label(12, relativeTo: .caption))
                        .foregroundStyle(Theme.warning600)
                }
            }
            if row.envelopeStatus.isInProgress {
                ProgressBar(value: row.progress / 100)
                    .padding(.top, 2)
            }
        }
        .padding(.vertical, 6)
        .accessibilityElement(children: .combine)
    }
}
