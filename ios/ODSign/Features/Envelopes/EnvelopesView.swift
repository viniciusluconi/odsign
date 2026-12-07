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

/// Envelopes: os chips de filtro (no vidro; os mesmos números do Início), a busca por assunto ou destinatário e as
/// páginas sob demanda, no mesmo cartão dos Últimos envelopes do Início. O + da barra abre o envio.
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
                // Os filtros são a primeira linha (uma barra presa acima da lista ficava sob o efeito de borda do iOS 26).
                ChipBar(options: EnvelopeFilter.allCases, selection: $app.envelopesFilter, label: \.label)
                    .bareRow()
                if let error = model.error {
                    NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                        Task { await model.reload(app) }
                    }
                    .bareRow(top: 6, bottom: 6)
                }
                if !model.items.isEmpty {
                    Section {
                        ForEach(model.items) { row in
                            NavigationLink(value: EnvelopeRoute(id: row.id)) {
                                EnvelopeRowView(row: row)
                            }
                            .onAppear {
                                if row.id == model.items.last?.id {
                                    Task { await model.loadMore(app) }
                                }
                            }
                        }
                    }
                }
                if model.loadingMore {
                    ProgressView()
                        .frame(maxWidth: .infinity)
                        .bareRow()
                }
            }
            .cardList()
            .overlay {
                if model.loading && model.items.isEmpty {
                    LoadingView()
                } else if model.items.isEmpty && model.error == nil {
                    if model.search.isEmpty {
                        EmptyStateView(symbol: "tray", title: app.envelopesFilter.emptyMessage)
                    } else {
                        EmptyStateView(symbol: "magnifyingglass", title: "Nada encontrado para “\(model.search)”", message: "Busque pelo assunto ou pelo nome ou e-mail de um destinatário.")
                    }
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
                            Label("Enviar documento", systemImage: "plus")
                        }
                        .accessibilityIdentifier("envelopes-send")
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

/// Linha do envelope: assunto e quando, destinatários, a situação e de quem é a vez, o prazo perto do fim (numa linha
/// própria, para nada ser cortado) e o andamento.
struct EnvelopeRowView: View {
    let row: EnvelopeRow

    var body: some View {
        VStack(alignment: .leading, spacing: 5) {
            HStack(alignment: .firstTextBaseline, spacing: 8) {
                Text(row.subject)
                    .font(.headline)
                    .foregroundStyle(Color.primary)
                    .lineLimit(2)
                    .multilineTextAlignment(.leading)
                Spacer(minLength: 8)
                Text(Formatting.relative(row.updatedAt))
                    .font(.footnote)
                    .foregroundStyle(Color.secondary)
            }
            Text(row.recipients)
                .font(.subheadline)
                .foregroundStyle(Color.secondary)
                .lineLimit(1)
            HStack(spacing: 8) {
                StatusPill(status: row.envelopeStatus, label: row.statusLabel)
                if row.isWaitingForMe {
                    Text("Sua vez de assinar")
                        .font(.footnote.weight(.semibold))
                        .foregroundStyle(Theme.accent)
                        .lineLimit(1)
                } else if let waiting = row.waitingFor {
                    Text("Aguardando \(waiting)")
                        .font(.footnote)
                        .foregroundStyle(Color.secondary)
                        .lineLimit(1)
                }
            }
            .padding(.top, 2)
            if row.envelopeStatus.isInProgress, Formatting.isExpiringSoon(row.expiresAt), let expiry = Formatting.expiry(row.expiresAt) {
                InlineLabel(expiry, symbol: "alarm")
                    .font(.footnote.weight(.semibold))
                    .foregroundStyle(Theme.warning)
            }
            if row.envelopeStatus.isInProgress {
                ProgressBar(value: row.progress / 100)
                    .padding(.top, 4)
            }
        }
        .padding(.vertical, 4)
        .frame(maxWidth: .infinity, alignment: .leading)
        .alignmentGuide(.listRowSeparatorLeading) { $0[.leading] }
        .accessibilityElement(children: .combine)
    }
}
