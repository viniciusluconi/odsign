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

    func reload(_ app: AppModel, filter: EnvelopeFilter) async {
        let key = "\(filter.rawValue)|\(search)"
        loading = items.isEmpty || loadedKey != key
        defer { loading = false }
        do {
            let page = try await app.api.envelopes(filter: filter, search: search, page: 1)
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

    func loadMore(_ app: AppModel, filter: EnvelopeFilter) async {
        guard let meta, meta.hasMore, !loadingMore else { return }
        loadingMore = true
        defer { loadingMore = false }
        do {
            let page = try await app.api.envelopes(filter: filter, search: search, page: meta.page + 1)
            let known = Set(items.map(\.id))
            items.append(contentsOf: page.data.filter { !known.contains($0.id) })
            self.meta = page.meta
        } catch {
            self.error = app.message(for: error)
        }
    }
}

/// Envelopes: o título é a situação escolhida na gaveta; a busca em pílula (assunto, nome ou e-mail) e a lista num
/// cartão, com puxar para atualizar e as páginas sob demanda.
struct EnvelopesView: View {
    @Environment(AppModel.self) private var app
    @State private var model = EnvelopeListModel()

    private struct QueryKey: Equatable {
        let filter: EnvelopeFilter
        let search: String
    }

    var body: some View {
        @Bindable var model = model
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                PageHeader(app.envelopesFilter.pageTitle) {
                    if app.me?.user.canSend ?? false {
                        Button {
                            app.startNewEnvelope()
                        } label: {
                            ButtonLabel("Enviar", symbol: "paperplane.fill")
                        }
                        .pill(.filled, compact: true)
                        .accessibilityLabel("Enviar documento")
                        .accessibilityIdentifier("envelopes-send")
                    }
                }
                SearchPill(text: $model.search, prompt: "Assunto, nome ou e-mail", identifier: "envelopes-search")
                if let error = model.error {
                    Callout(error, actionTitle: "Tentar de novo") {
                        Task { await model.reload(app, filter: app.envelopesFilter) }
                    }
                }
                if model.loading && model.items.isEmpty {
                    LoadingView()
                } else if model.items.isEmpty {
                    if model.error == nil {
                        ContentCard {
                            if model.search.isEmpty {
                                EmptyState(symbol: "tray", title: app.envelopesFilter.emptyMessage)
                            } else {
                                EmptyState(symbol: "magnifyingglass", title: "Nada encontrado para “\(model.search)”", message: "Busque pelo assunto ou pelo nome ou e-mail de um destinatário.")
                            }
                        }
                    }
                } else {
                    ContentCard(padded: false) {
                        EnvelopeList(rows: model.items) { row in
                            if row.id == model.items.last?.id {
                                Task { await model.loadMore(app, filter: app.envelopesFilter) }
                            }
                        }
                    }
                    if model.loadingMore {
                        ProgressView()
                            .tint(Theme.accent)
                            .frame(maxWidth: .infinity)
                    }
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .scrollDismissesKeyboard(.interactively)
        .refreshable { await model.reload(app, filter: app.envelopesFilter) }
        .task(id: QueryKey(filter: app.envelopesFilter, search: model.search)) {
            if !model.search.isEmpty {
                try? await Task.sleep(nanoseconds: 350_000_000)
                if Task.isCancelled { return }
            }
            await model.reload(app, filter: app.envelopesFilter)
        }
        .workspacePage()
    }
}

/// As linhas dos envelopes num cartão: cada uma abre o envelope.
struct EnvelopeList: View {
    @Environment(AppModel.self) private var app
    let rows: [EnvelopeRow]
    var onAppear: ((EnvelopeRow) -> Void)?

    init(rows: [EnvelopeRow], onAppear: ((EnvelopeRow) -> Void)? = nil) {
        self.rows = rows
        self.onAppear = onAppear
    }

    var body: some View {
        LazyVStack(spacing: 0) {
            ForEach(Array(rows.enumerated()), id: \.element.id) { index, row in
                if index > 0 {
                    RowDivider()
                }
                Button {
                    app.push(.envelope(row.id))
                } label: {
                    EnvelopeRowView(row: row)
                }
                .buttonStyle(RowButtonStyle())
                .onAppear { onAppear?(row) }
            }
        }
    }
}

/// Linha do envelope: o assunto 14/20 500 e quando, os destinatários, o chip da situação, de quem é a vez, o prazo perto
/// do fim e o indicador de andamento (só em curso).
struct EnvelopeRowView: View {
    let row: EnvelopeRow

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            HStack(alignment: .firstTextBaseline, spacing: 8) {
                Text(row.subject)
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.onSurface)
                    .lineLimit(2)
                    .multilineTextAlignment(.leading)
                    .frame(maxWidth: .infinity, alignment: .leading)
                Text(Formatting.relative(row.updatedAt))
                    .font(.caption)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
            if !row.recipients.isEmpty {
                Text(row.recipients)
                    .font(.caption)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .lineLimit(1)
            }
            HStack(spacing: 8) {
                StatusChip(status: row.envelopeStatus, label: row.statusLabel)
                if row.isWaitingForMe {
                    Text("Sua vez de assinar")
                        .font(.caption.weight(.semibold))
                        .foregroundStyle(Theme.accent)
                        .lineLimit(1)
                } else if let waiting = row.waitingFor {
                    Text("Aguardando \(waiting)")
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .lineLimit(1)
                }
            }
            if row.envelopeStatus.isInProgress, Formatting.isExpiringSoon(row.expiresAt), let expiry = Formatting.expiry(row.expiresAt) {
                Label(expiry, systemImage: "alarm")
                    .font(.caption.weight(.medium))
                    .foregroundStyle(Theme.warning)
                    .labelStyle(.titleAndIcon)
            }
            if row.envelopeStatus.isInProgress {
                LinearMeter(value: row.progress / 100)
                    .padding(.top, 2)
            }
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }
}
