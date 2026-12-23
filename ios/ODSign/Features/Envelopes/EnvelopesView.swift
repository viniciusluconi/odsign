import ODSignCore
import SwiftUI

@Observable
@MainActor
final class EnvelopeListModel {
    /// A lista pedida: a situação ou a pasta e a busca.
    struct Query: Hashable, Sendable {
        let scope: EnvelopeScope
        let search: String
    }

    private(set) var list = PagedList<EnvelopeRow, Query>()
    var search = ""
    var error: String?

    var items: [EnvelopeRow] { list.items }
    /// Até a lista que a tela quer chegar: a resposta de outra não encerra a espera.
    var loading: Bool { !list.answered && error == nil }
    var loadingMore: Bool { list.loadingMore }

    /// Ao voltar de um envelope, as páginas que já estavam na lista vêm de novo, e a pessoa continua onde estava; puxar para
    /// atualizar recomeça do topo.
    func reload(_ app: AppModel, scope: EnvelopeScope, fromTheTop: Bool = false) async {
        let query = Query(scope: scope, search: search)
        list.want(query)
        if !list.answered && !fromTheTop {
            error = nil
        }
        do {
            let fetch = { (cursor: String?) in
                try await app.api.envelopes(scope: scope, search: query.search, page: cursor.flatMap(Int.init) ?? 1).slice
            }
            let fresh = fromTheTop ? nil : try await list.reloaded(query, fetch: fetch)
            let first = fromTheTop ? try await fetch(nil) : nil
            if Task.isCancelled {
                return
            }
            if let fresh {
                list.replace(with: fresh, stale: app.isStale)
            } else if let first {
                list.first(query, first)
            }
            if list.wanted == query {
                error = nil
            }
        } catch is CancellationError {
            // Nova busca começou antes desta terminar.
        } catch {
            let text = app.message(for: error)
            if list.fail(query) {
                self.error = text
            }
        }
    }

    /// A página seguinte da lista que está na tela (a que chega depois de trocar de situação ou de busca é descartada).
    func loadMore(_ app: AppModel) async {
        guard let query = list.wanted, let cursor = list.nextToAsk, let page = Int(cursor) else { return }
        list.ask(cursor)
        do {
            list.more(query, cursor, try await app.api.envelopes(scope: query.scope, search: query.search, page: page).slice)
        } catch {
            let text = app.message(for: error)
            if list.fail(query) {
                self.error = text
            }
        }
    }

    func clear() {
        list = PagedList()
        error = nil
    }
}

/// Envelopes: o título é a situação ou a pasta escolhida na gaveta; a busca em pílula (assunto, nome ou e-mail) e a lista num
/// cartão, com puxar para atualizar e as páginas sob demanda.
struct EnvelopesView: View {
    @Environment(AppModel.self) private var app
    @State private var model = EnvelopeListModel()

    var body: some View {
        @Bindable var model = model
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                PageHeader(app.envelopesScope.pageTitle) {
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
                        Task { await model.reload(app, scope: app.envelopesScope) }
                    }
                }
                if model.list.isEmpty {
                    ContentCard {
                        if model.search.isEmpty {
                            EmptyState(symbol: "tray", title: app.envelopesScope.emptyMessage)
                        } else {
                            EmptyState(symbol: "magnifyingglass", title: "Nada encontrado para “\(model.search)”", message: "Busque pelo assunto ou pelo nome ou e-mail de um destinatário.")
                        }
                    }
                } else if model.items.isEmpty {
                    if model.loading {
                        LoadingView()
                    }
                } else {
                    ContentCard(padded: false) {
                        EnvelopeList(rows: model.items) { row in
                            if row.id == model.items.last?.id {
                                Task { await model.loadMore(app) }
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
        .refreshable { await model.reload(app, scope: app.envelopesScope, fromTheTop: true) }
        .task(id: EnvelopeListModel.Query(scope: app.envelopesScope, search: model.search)) {
            if !model.search.isEmpty {
                try? await Task.sleep(nanoseconds: 350_000_000)
                if Task.isCancelled { return }
            }
            await model.reload(app, scope: app.envelopesScope)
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
